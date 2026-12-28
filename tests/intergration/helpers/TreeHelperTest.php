<?php

namespace Tests\Intergration\Helpers;

use App\Helpers\TreeHelper;
use App\Livewire\SearchMenu;
use App\Models\Post;
use App\Models\Section;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TreeHelperTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected Section $home;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->home = Section::factory()->for($this->user, 'moderator')->home()->create(['title' => 'Main Menu']);
    }

    private function topicWithPostAt(?\DateTimeInterface $time, array $attributes = []): Topic
    {
        $topic = Topic::factory()->create(array_merge(['section_id' => $this->home->id], $attributes));
        if ($time !== null) {
            Post::factory()->create(['topic_id' => $topic->id, 'user_id' => $this->user->id, 'time' => $time]);
        }

        return $topic;
    }

    /**
     * @return array<string, mixed>
     */
    private function entryFor(Topic $topic): array
    {
        return collect(TreeHelper::tree())->first(fn ($entry) => ! $entry['is_section'] && $entry['id'] === $topic->id);
    }

    #[Test]
    public function a_topic_with_a_post_in_the_last_year_is_recent(): void
    {
        $this->assertTrue($this->entryFor($this->topicWithPostAt(now()->subMonth()))['is_recent']);
    }

    #[Test]
    public function a_topic_whose_latest_post_is_over_a_year_old_is_not_recent(): void
    {
        $topic = $this->topicWithPostAt(now()->subYears(2));
        Post::factory()->create(['topic_id' => $topic->id, 'user_id' => $this->user->id, 'time' => now()->subYears(3)]);

        $this->assertFalse($this->entryFor($topic)['is_recent']);
    }

    #[Test]
    public function a_deleted_post_does_not_make_a_topic_recent(): void
    {
        $topic = $this->topicWithPostAt(now()->subYears(2));
        $recent = Post::factory()->create(['topic_id' => $topic->id, 'user_id' => $this->user->id, 'time' => now()]);
        $recent->delete();

        $this->assertFalse($this->entryFor($topic)['is_recent']);
    }

    #[Test]
    public function a_new_topic_with_no_posts_yet_counts_as_recent(): void
    {
        $topic = $this->topicWithPostAt(null);

        $this->assertTrue($this->entryFor($topic)['is_recent']);
    }

    #[Test]
    public function a_topic_with_only_undated_posts_is_not_recent(): void
    {
        $topic = $this->topicWithPostAt(null);
        Post::factory()->create(['topic_id' => $topic->id, 'user_id' => $this->user->id, 'time' => null]);

        $this->assertFalse($this->entryFor($topic)['is_recent']);
    }

    #[Test]
    public function the_tree_lists_sections_then_their_topics(): void
    {
        $topic = $this->topicWithPostAt(now(), ['title' => 'Albums', 'intro' => 'What are you listening to?']);

        $this->assertSame([
            ['key' => 1, 'id' => $this->home->id, 'title' => 'Main Menu', 'intro' => $this->home->intro, 'is_section' => true, 'is_recent' => true],
            ['key' => 2, 'id' => $topic->id, 'title' => 'Albums', 'intro' => 'What are you listening to?', 'is_section' => false, 'is_recent' => true],
        ], TreeHelper::tree());
    }

    #[Test]
    public function building_the_tree_takes_the_same_number_of_queries_however_many_topics_there_are(): void
    {
        $countQueries = function (): int {
            Cache::flush();
            DB::flushQueryLog();
            DB::enableQueryLog();
            TreeHelper::tree();
            $count = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $count;
        };

        $this->topicWithPostAt(now());
        $withOneTopic = $countQueries();

        foreach (range(1, 10) as $i) {
            $this->topicWithPostAt(now()->subDays($i));
        }
        $withElevenTopics = $countQueries();

        $this->assertSame($withOneTopic, $withElevenTopics);
    }

    #[Test]
    public function the_search_menu_and_rebuild_share_one_cached_tree(): void
    {
        $topic = $this->topicWithPostAt(now(), ['title' => 'Cached topic']);
        Cache::flush();

        TreeHelper::rebuild();
        $this->assertSame(TreeHelper::tree(), Cache::get(TreeHelper::CACHE_KEY));

        Livewire::actingAs($this->user)->test(SearchMenu::class)
            ->assertSet('locations', fn ($locations) => collect($locations)->contains('id', $topic->id));
    }
}
