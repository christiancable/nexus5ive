<?php

namespace Tests\Feature;

use App\Helpers\ViewHelper;
use App\Models\Post;
use App\Models\Section;
use App\Models\Topic;
use App\Models\User;
use App\Models\View;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class LeapTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected Section $home;

    protected Topic $topic;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->home = Section::factory()->for($this->user, 'moderator')->home()->create();
        $this->topic = Topic::factory()->create(['section_id' => $this->home->id]);
    }

    #[Test]
    public function leap_finds_a_dated_post_in_a_topic_subscribed_while_it_had_only_undated_posts(): void
    {
        // GIVEN the user subscribed while the topic had only undated posts, so there is no read date
        Post::factory()->create(['topic_id' => $this->topic->id, 'user_id' => $this->user->id, 'time' => null]);
        ViewHelper::subscribeToTopic($this->user, $this->topic);
        $this->assertNull(View::where('user_id', $this->user->id)->value('latest_view_date'));

        // WHEN a dated post arrives
        Post::factory()->create(['topic_id' => $this->topic->id, 'user_id' => $this->user->id, 'time' => now()]);

        // THEN leap takes the user to it instead of crashing
        $this->actingAs($this->user)
            ->get(route('leap'))
            ->assertRedirect(route('section.show', ['section' => $this->home->id]))
            ->assertSessionHas('headerAlert', fn (array $alert) => str_contains($alert['body'], 'New posts found in'));
    }

    #[Test]
    public function leap_does_not_count_a_deleted_latest_post_as_new(): void
    {
        // GIVEN the user has read up to the latest post
        Post::factory()->create(['topic_id' => $this->topic->id, 'user_id' => $this->user->id, 'time' => now()->subDay()]);
        $latest = Post::factory()->create(['topic_id' => $this->topic->id, 'user_id' => $this->user->id, 'time' => now()]);
        ViewHelper::subscribeToTopic($this->user, $this->topic);

        // WHEN that latest post is deleted
        $latest->delete();

        // THEN there is nothing new to leap to
        $this->actingAs($this->user)
            ->get(route('leap'))
            ->assertSessionHas('headerAlert', fn (array $alert) => str_contains($alert['body'], 'No updated topics found'));
    }

    #[Test]
    public function leap_does_not_count_a_topic_with_only_undated_posts_as_new(): void
    {
        // GIVEN the user subscribed while the topic had only undated posts, so there is no read date
        Post::factory()->create(['topic_id' => $this->topic->id, 'user_id' => $this->user->id, 'time' => null]);
        ViewHelper::subscribeToTopic($this->user, $this->topic);

        // THEN there is nothing new to leap to
        $this->actingAs($this->user)
            ->get(route('leap'))
            ->assertSessionHas('headerAlert', fn (array $alert) => str_contains($alert['body'], 'No updated topics found'));
    }

    #[Test]
    public function leap_takes_the_same_number_of_queries_however_many_topics_are_subscribed(): void
    {
        $countQueries = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($this->user)->get(route('leap'))->assertRedirect();
            $count = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $count;
        };

        $subscribeToReadTopic = function (): void {
            $topic = Topic::factory()->create(['section_id' => $this->home->id]);
            Post::factory()->create(['topic_id' => $topic->id, 'user_id' => $this->user->id, 'time' => now()->subDay()]);
            ViewHelper::subscribeToTopic($this->user, $topic);
        };

        $subscribeToReadTopic();
        $withOne = $countQueries();

        foreach (range(1, 10) as $i) {
            $subscribeToReadTopic();
        }
        $withEleven = $countQueries();

        $this->assertSame($withOne, $withEleven);
    }

    #[Test]
    public function leap_goes_to_the_section_of_the_updated_topic(): void
    {
        $other = Section::factory()->for($this->user, 'moderator')->create(['parent_id' => $this->home->id]);
        $read = Topic::factory()->create(['section_id' => $this->home->id]);
        Post::factory()->create(['topic_id' => $read->id, 'user_id' => $this->user->id, 'time' => now()->subDay()]);
        ViewHelper::subscribeToTopic($this->user, $read);

        $updated = Topic::factory()->create(['section_id' => $other->id, 'title' => 'Updated topic']);
        Post::factory()->create(['topic_id' => $updated->id, 'user_id' => $this->user->id, 'time' => now()->subDay()]);
        ViewHelper::subscribeToTopic($this->user, $updated);
        Post::factory()->create(['topic_id' => $updated->id, 'user_id' => $this->user->id, 'time' => now()]);

        $this->actingAs($this->user)
            ->get(route('leap'))
            ->assertRedirect(route('section.show', ['section' => $other->id]))
            ->assertSessionHas('headerAlert', fn (array $alert) => str_contains($alert['body'], 'Updated topic'));
    }
}
