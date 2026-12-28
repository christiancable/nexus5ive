<?php

namespace App\Models;

use App\Events\MostRecentPostForSectionBecameDirty;
use App\Events\TreeCacheBecameDirty;
use App\Helpers\SoftDeleteCascade;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * @property-read Section $section
 * @property-read Post|null $most_recent_post
 */
class Topic extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $casts = [
        'deleted_at' => 'datetime',
        'sticky' => 'boolean',
    ];

    protected $fillable = [
        'title',
        'intro',
        'secret',
        'readonly',
        'weight',
        'section_id',
        'sticky',
    ];

    public static function boot(): void
    {
        parent::boot();

        // soft deletes don't cascade in the database, so delete the topic's posts and views
        // at the topic's own deletion time, which lets a restore bring back only those
        Topic::deleted(function (Topic $topic) {
            if (! $topic->isForceDeleting()) {
                Log::notice("Deleting Topic $topic->title - $topic->id");
                SoftDeleteCascade::deleteTopicChildren($topic, $topic->deleted_at);
            }

            // forget the tree cache when a topic changes, is created or destroyed
            event(new TreeCacheBecameDirty);
        });
        Topic::updated(function ($topic) {
            $original_section_id = $topic->getOriginal('section_id');
            event(new MostRecentPostForSectionBecameDirty($original_section_id));
            event(new TreeCacheBecameDirty);
        });
        Topic::created(function () {
            event(new TreeCacheBecameDirty);
        });

        // add scope for most recent post
        static::addGlobalScope('with_most_recent_post', function ($query) {
            $query->addSelect(['most_recent_post_id' => Post::select('id')
                ->whereColumn('topic_id', 'topics.id')
                ->latest()
                ->take(1),
            ]);
        });
    }

    /**
     * Only one topic per section can be sticky: un-sticks every other topic in this topic's section.
     */
    public function unstickOtherTopicsInSection(): void
    {
        Topic::where('section_id', $this->section_id)
            ->whereKeyNot($this->getKey())
            ->where('sticky', true)
            ->update(['sticky' => false]);
    }

    /**
     * Adds latest_post_time, the time of each topic's newest post, to a topics query, so
     * most_recent_post_time needs no query of its own for each topic.
     */
    public function scopeWithLatestPostTime(Builder $query): void
    {
        if ($query->getQuery()->columns === null) {
            $query->select('topics.*');
        }

        $query->addSelect(['latest_post_time' => Post::select('time')
            ->whereColumn('topic_id', 'topics.id')
            ->orderByDesc('time')
            ->limit(1),
        ]);
    }

    /**
     * returns the time of the most recent post
     * if the topic has no posts then return the created time of the topic
     */
    public function getMostRecentPostTimeAttribute(): ?Carbon
    {
        // loaded already by withLatestPostTime()
        if (array_key_exists('latest_post_time', $this->attributes)) {
            $result = $this->attributes['latest_post_time'] !== null
                ? $this->asDateTime($this->attributes['latest_post_time'])
                : $this->created_at;

            return $result instanceof Carbon ? $result : null;
        }

        $latestPost = Post::select('time')
            ->where('topic_id', $this->id)
            ->orderBy('time', 'desc')
            ->first();

        if ($latestPost) {
            $result = $latestPost->time;
        } else {
            $result = $this->created_at;
        }

        return $result instanceof Carbon ? $result : null;
    }

    // phpcs:disable PSR1.Methods.CamelCapsMethodName
    /** @return BelongsTo<Post, $this> */
    public function most_recent_post(): BelongsTo
    {
        // phpcs:enable
        return $this->belongsTo(Post::class);
    }

    /**
     * @return BelongsTo<Section, $this>
     */
    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    /**
     * @return HasMany<Post, $this>
     */
    public function posts(): HasMany
    {
        return $this->hasMany(Post::class)->orderBy('id', 'asc');
    }

    /**
     * posts but in reverse order
     *
     * @return HasMany<Post, $this>
     */
    public function reversedPosts(): HasMany
    {
        return $this->hasMany(Post::class)->orderBy('id', 'desc');
    }

    /**
     * @return HasMany<View, $this>
     */
    public function views(): HasMany
    {
        return $this->hasMany(View::class)->orderBy('latest_view_date', 'desc');
    }
}
