<?php

namespace App\Models;

use App\Helpers\SoftDeleteCascade;
use App\Helpers\TreeHelper;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Section> $sections
 * @property-read Section|null $parent
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Topic> $trashedTopics
 * @property-read User $moderator
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Topic> $topics
 */
class Section extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $casts = [
        'deleted_at' => 'datetime',
        'allow_user_topics' => 'boolean',
    ];

    protected $fillable = ['id', 'title', 'intro', 'user_id', 'parent_id', 'weight', 'allow_user_topics'];

    public static function boot(): void
    {
        parent::boot();

        // soft deletes don't cascade in the database, so delete the section's child sections
        // and topics (and their posts) at the section's own deletion time,
        // which lets a restore bring back only those
        Section::deleted(function (Section $section) {
            if (! $section->isForceDeleting()) {
                Log::notice("Deleting Section $section->title - $section->id");
                SoftDeleteCascade::deleteSectionChildren($section, $section->deleted_at);
            }

            TreeHelper::rebuild();
        });
        Section::updated(function () {
            TreeHelper::rebuild();
        });
        Section::created(function () {
            TreeHelper::rebuild();
        });
    }

    // users

    public function moderator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    // sections

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Section::class, 'parent_id', 'id');
    }

    public function sections(): HasMany
    {
        return $this->hasMany(Section::class, 'parent_id', 'id')->orderBy('weight', 'asc');
    }

    /**
     * The order a new section inside this one starts with: a step after the last, so it goes at the end.
     */
    public function weightForNewSection(): int
    {
        $last = $this->sections->max('weight');

        return $last === null ? 0 : (int) $last + 10;
    }

    /**
     * @return Collection - all descendant sections
     */
    public function allChildSections(): Collection
    {
        $allChildSections = new Collection;
        foreach ($this->sections as $child) {
            $allChildSections->prepend($child);
            $allChildSections = self::listChildren($child, $allChildSections);
        }

        return $allChildSections;
    }

    private static function listChildren(Section $section, Collection $children): Collection
    {
        foreach ($section->sections as $child) {
            $children->prepend($child);
            $children = self::listChildren($child, $children);
        }

        return $children;
    }

    /**
     * The home section: the top of the section tree, where the BBS starts.
     */
    public static function home(): ?Section
    {
        return Section::whereNull('parent_id')->orderBy('id')->first();
    }

    public function getIsHomeAttribute(): bool
    {
        return $this->parent_id === null;
    }

    /**
     * Whether topics here can be pinned to the top. Only sections where members start topics allow it:
     * they list topics by latest post, with pinned ones first. Elsewhere moderators set the order, and nothing is pinned.
     */
    public function allowsPinnedTopics(): bool
    {
        return (bool) $this->allow_user_topics;
    }

    // topics
    /**
     * Each topic comes back already knowing its section (chaperone), so per-topic rules such as
     * Topic::isPinned() don't query the section again.
     *
     * @return HasMany<Topic, $this>
     */
    public function topics(): HasMany
    {
        $query = $this->hasMany(Topic::class)->chaperone('section');

        if ($this->allowsPinnedTopics()) {
            // Sticky topics appear first, then order by most recent post time
            // Use COALESCE to fall back to topic created_at when no posts exist
            $query->orderByDesc('sticky');
            $query->orderByRaw(
                'COALESCE((SELECT time FROM posts WHERE topic_id = topics.id ORDER BY time DESC LIMIT 1), topics.created_at) DESC'
            );
        } else {
            // Moderator-controlled sections: order by weight only, sticky has no effect
            $query->orderBy('weight', 'asc');
        }

        return $query;
    }

    /**
     * @return HasMany<Topic, $this>
     */
    public function trashedTopics(): HasMany
    {
        return $this->topics()->onlyTrashed();
    }

    // posts

    public function getMostRecentPostAttribute(): ?Post
    {
        $cacheKey = 'mostRecentPost'.$this->id;

        return Cache::rememberForever(
            $cacheKey,
            function () {
                return $this->recalculateMostRecentPost();
            }
        );
    }

    public static function forgetMostRecentPostAttribute(?int $section_id = null): void
    {
        $cacheKey = 'mostRecentPost'.$section_id;
        Cache::forget($cacheKey);
    }

    /**
     * recalculateMostRecentPost
     *
     * @todo rewrite this logic to be more like the topic scope
     *
     * @return Post|null - the most recent post for the section or null
     */
    private function recalculateMostRecentPost(): ?Post
    {
        if ($this->topics->isEmpty()) {
            return null;
        }

        // Directly find the latest post within the section's topics
        $latestPost = Post::whereHas('topic', function ($query) {
            $query->where('section_id', $this->id);
        })
            ->orderBy('id', 'desc')
            ->first();

        return $latestPost;
    }

    public function slug(): string
    {
        return Str::slug($this->title, '-');
    }
}
