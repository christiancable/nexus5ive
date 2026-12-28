<?php

namespace Tests\Intergration\Helpers;

use App\Enums\TopicReadStatus;
use App\Helpers\ViewHelper;
use App\Models\Post;
use App\Models\Section;
use App\Models\Topic;
use App\Models\User;
use App\Models\View;
use Faker\Factory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ViewHelperTest extends TestCase
{
    use RefreshDatabase;

    public $faker;

    public $sysop;

    public $home;

    protected function setUp(): void
    {
        parent::setUp();
        $this->faker = Factory::create();
        $this->sysop = User::factory()->create();
        $this->home = Section::factory()->for($this->sysop, 'moderator')->create(['parent_id' => null]);
    }

    #[Test]
    public function get_read_progress_returns_time_of_most_recently_read_post(): void
    {
        // GIVEN we have a topic with posts
        $topic = Topic::factory()->for($this->home, 'section')->create();
        Post::factory()->count(20)
            ->for($this->sysop, 'author')
            ->for($topic, 'topic')
            ->create(
                ['time' => $this->faker->dateTimeThisMonth('-2 days')]
            );

        // AND the most recent post being from yesterday
        $newPost = Post::factory()
            ->for($topic, 'topic')
            ->for($this->sysop, 'author')
            ->create(
                ['time' => $this->faker->dateTimeThisMonth('-1 days')]
            );

        // WHEN the user reads the topic
        $user = User::factory()->create();
        ViewHelper::updateReadProgress($user, $topic);

        // THEN the date of the most recent post in the topic matches
        // the one most recently read by the user
        $this->assertEquals(
            $topic->most_recent_post_time,
            ViewHelper::getReadProgress($user, $topic)
        );

        // WHEN a new post is added now
        $anotherPost = Post::factory()
            ->for($topic, 'topic')
            ->for($this->sysop, 'author')
            ->create(
                ['time' => new \DateTime('now')]
            );

        // THEN the date of the most recent post in the topic does not matches
        // the one most recently read by the user
        $this->assertNotEquals(
            $topic->most_recent_post_time,
            ViewHelper::getReadProgress($user, $topic)
        );
    }

    #[Test]
    public function get_topic_status_indicates_new_posts_for_topic_with_new_posts(): void
    {
        // GIVEN we have a topic with some posts
        $topic = Topic::factory()->for($this->home, 'section')->create();
        Post::factory()->count(20)
            ->for($this->sysop, 'author')
            ->for($topic, 'topic')
            ->create(
                ['time' => $this->faker->dateTimeThisMonth('-2 days')]
            );

        // AND the user has read the topic
        $user = User::factory()->create();
        ViewHelper::updateReadProgress($user, $topic);

        // WHEN a new post is added
        $anotherPost = Post::factory()
            ->for($topic, 'topic')
            ->for($this->sysop, 'author')
            ->create(
                ['time' => new \DateTime('now')]
            );

        // THEN the topic appears to have new posts to the user
        $topicStatus = ViewHelper::topicStatus($user, $topic);

        $this->assertSame(TopicReadStatus::NewPosts, $topicStatus);
    }

    #[Test]
    public function get_topic_status_indicates_no_new_posts_for_topic_with_no_new_posts(): void
    {

        // GIVEN a topic with some posts
        $topic = Topic::factory()->for($this->home, 'section')->create();
        Post::factory()
            ->count(20)
            ->for($topic, 'topic')
            ->for($this->sysop, 'author')
            ->create(
                ['time' => $this->faker->dateTimeThisMonth('-2 days')]
            );

        // AND the user has read the topic
        $user = User::factory()->create();
        ViewHelper::updateReadProgress($user, $topic);

        // THEN the topic appears to have no new posts to the user
        $topicStatus = ViewHelper::topicStatus($user, $topic);

        $this->assertSame(TopicReadStatus::Read, $topicStatus);
    }

    #[Test]
    public function get_topic_status_indicates_never_read_for_a_never_viewed_topic(): void
    {
        // GIVEN we have a user
        $user = User::factory()->create();

        // WHEN we add a topic
        $topic = Topic::factory()
            ->for($this->home, 'section')
            ->create();
        // THEN the topic appears to have new to the user
        $topicStatus = ViewHelper::topicStatus($user, $topic);

        $this->assertSame(TopicReadStatus::NeverRead, $topicStatus);
    }

    #[Test]
    public function get_topic_status_does_not_indicate_never_read_for_viewed_topic(): void
    {
        // GIVEN we have a user
        $user = User::factory()->create();

        // AND we add a topic
        $topic = Topic::factory()->for($this->home, 'section')->create();

        // WHEN the user has read the topic
        ViewHelper::updateReadProgress($user, $topic);

        // THEN the topic does not appear new to the user
        $topicStatus = ViewHelper::topicStatus($user, $topic);

        $this->assertNotSame(TopicReadStatus::NeverRead, $topicStatus);
    }

    #[Test]
    public function get_topic_status_returns_unsubscribed_when_user_unsubscribes(): void
    {
        // GIVEN we have a user
        $user = User::factory()->create();

        // AND we add a topic
        $topic = Topic::factory()->for($this->home, 'section')->create();

        // WHEN the user is unsubscribed from the topic
        ViewHelper::unsubscribeFromTopic($user, $topic);

        // THEN the topic does not appear new to the user
        $topicStatus = ViewHelper::topicStatus($user, $topic);

        $this->assertSame(TopicReadStatus::Unsubscribed, $topicStatus);
    }

    #[Test]
    public function get_topic_status_returns_subscribed_when_user_resubscribes(): void
    {
        // GIVEN we have a user
        $user = User::factory()->create();

        // AND we add a topic
        $topic = Topic::factory()->for($this->home, 'section')->create();

        // WHEN the user is unsubscribed from the topic
        ViewHelper::unsubscribeFromTopic($user, $topic);

        // THEN the topic does not appear new to the user
        $topicStatus = ViewHelper::topicStatus($user, $topic);

        $this->assertSame(TopicReadStatus::Unsubscribed, $topicStatus);

        // WHEN the user is unsubscribed from the topic
        ViewHelper::subscribeToTopic($user, $topic);

        // THEN the topic does not appear new to the user
        $topicStatus = ViewHelper::topicStatus($user, $topic);

        $this->assertTrue($topicStatus->isSubscribed());
    }

    #[Test]
    public function update_read_progress_does_not_rewrite_an_unchanged_view_record(): void
    {
        // GIVEN a user who has read a topic
        $topic = Topic::factory()->for($this->home, 'section')->create();
        Post::factory()->for($this->sysop, 'author')->for($topic, 'topic')->create(['time' => now()->subDay()]);
        $user = User::factory()->create();
        ViewHelper::updateReadProgress($user, $topic);
        $view = View::where('user_id', $user->id)->where('topic_id', $topic->id)->firstOrFail();

        // WHEN they read it again later with no new posts
        $this->travel(1)->hours();
        ViewHelper::updateReadProgress($user, $topic);

        // THEN the view record is not written again
        $this->assertEquals($view->updated_at, $view->fresh()->updated_at);
    }

    #[Test]
    public function update_read_progress_records_a_newer_post(): void
    {
        // GIVEN a user who has read a topic
        $topic = Topic::factory()->for($this->home, 'section')->create();
        Post::factory()->for($this->sysop, 'author')->for($topic, 'topic')->create(['time' => now()->subDay()]);
        $user = User::factory()->create();
        ViewHelper::updateReadProgress($user, $topic);

        // WHEN a new post arrives and they read the topic again
        $newPost = Post::factory()->for($this->sysop, 'author')->for($topic, 'topic')->create(['time' => now()]);
        ViewHelper::updateReadProgress($user, $topic);

        // THEN their read progress moves to the new post
        $this->assertEquals($newPost->time->timestamp, ViewHelper::getReadProgress($user, $topic)->timestamp);
        $this->assertSame(TopicReadStatus::Read, ViewHelper::topicStatus($user, $topic));
    }
}
