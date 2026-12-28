<?php

namespace Tests\Feature;

use App\Helpers\ViewHelper;
use App\Models\Post;
use App\Models\Section;
use App\Models\Topic;
use App\Models\User;
use App\Models\View;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
        $this->home = Section::factory()->for($this->user, 'moderator')->create(['parent_id' => null]);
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
}
