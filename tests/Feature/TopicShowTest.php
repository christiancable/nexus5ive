<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\Section;
use App\Models\Topic;
use App\Models\User;
use App\Models\View;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TopicShowTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected Section $section;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();

        $this->section = Section::factory()
            ->for($this->user, 'moderator')
            ->home()->create();
    }

    #[Test]
    public function topic_with_null_intro_can_be_viewed(): void
    {
        $topic = Topic::factory()->create([
            'section_id' => $this->section->id,
            'intro' => null,
        ]);
        Post::factory()->create(['topic_id' => $topic->id, 'user_id' => $this->user->id]);

        $this->actingAs($this->user)
            ->get(route('topic.show', ['topic' => $topic->id]))
            ->assertOk()
            ->assertSee($topic->title)
            ->assertDontSee('<span class="fs-6">', false);
    }

    #[Test]
    public function the_edited_by_line_escapes_the_editors_username(): void
    {
        // GIVEN a user registered with markup in their username, and edited a post
        $username = '<img src=x onerror=alert(document.cookie)>';
        $editor = User::factory()->create(['username' => $username]);
        $topic = Topic::factory()->create(['section_id' => $this->section->id]);
        Post::factory()->create(['topic_id' => $topic->id, 'user_id' => $editor->id, 'update_user_id' => $editor->id]);

        // WHEN someone views the topic
        $response = $this->actingAs($this->user)->get(route('topic.show', ['topic' => $topic->id]));

        // THEN the username is shown as text, not run as markup
        $response->assertOk()
            ->assertSee('Edited by <strong>'.e($username).'</strong>', false)
            ->assertDontSee($username, false);
    }

    #[Test]
    public function topic_with_intro_shows_intro_as_lead(): void
    {
        $topic = Topic::factory()->create([
            'section_id' => $this->section->id,
            'intro' => 'Welcome to the topic',
        ]);

        $this->actingAs($this->user)
            ->get(route('topic.show', ['topic' => $topic->id]))
            ->assertOk()
            ->assertSee('<span class="fs-6">', false)
            ->assertSee('Welcome to the topic');
    }

    #[Test]
    public function showing_a_topic_works_out_its_latest_post_time_once(): void
    {
        $topic = Topic::factory()->create(['section_id' => $this->section->id]);
        Post::factory()->count(3)->create(['topic_id' => $topic->id, 'user_id' => $this->user->id]);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($this->user)->get(route('topic.show', ['topic' => $topic->id]))->assertOk();
        $queries = collect(DB::getQueryLog())->pluck('query');
        DB::disableQueryLog();

        $latestPostTimeQueries = $queries->filter(fn (string $sql) => str_contains($sql, 'order by `time` desc limit 1'));
        $this->assertCount(1, $latestPostTimeQueries, $latestPostTimeQueries->implode("\n"));
    }

    #[Test]
    public function the_view_record_gets_the_latest_post_time(): void
    {
        $topic = Topic::factory()->create(['section_id' => $this->section->id]);
        Post::factory()->create(['topic_id' => $topic->id, 'user_id' => $this->user->id, 'time' => now()->subDay()]);
        $latest = Post::factory()->create(['topic_id' => $topic->id, 'user_id' => $this->user->id, 'time' => now()->startOfSecond()]);

        $this->actingAs($this->user)->get(route('topic.show', ['topic' => $topic->id]))->assertOk();

        $this->assertEquals($latest->time, View::where('user_id', $this->user->id)->where('topic_id', $topic->id)->sole()->latest_view_date);
    }
}
