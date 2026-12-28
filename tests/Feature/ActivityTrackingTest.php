<?php

namespace Tests\Feature;

use App\Helpers\ActivityHelper;
use App\Models\Activity;
use App\Models\Section;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ActivityTrackingTest extends TestCase
{
    use RefreshDatabase;

    protected User $reader;

    protected User $onlooker;

    protected Section $section;

    protected function setUp(): void
    {
        parent::setUp();

        $this->reader = User::factory()->create();
        $this->onlooker = User::factory()->create();
        $this->section = Section::factory()->for($this->reader, 'moderator')->create(['parent_id' => null, 'title' => 'Main Menu']);
    }

    #[Test]
    public function a_topic_title_cannot_inject_html_into_who_is_online(): void
    {
        $topic = Topic::factory()->create([
            'section_id' => $this->section->id,
            'title' => '<script>alert("xss")</script>',
        ]);

        $this->actingAs($this->reader)->get(route('topic.show', ['topic' => $topic->id]))->assertOk();

        $this->actingAs($this->onlooker)
            ->get(route('here.index'))
            ->assertOk()
            ->assertDontSee('<script>alert("xss")</script>', false)
            ->assertSee('Reading <em>&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;</em>', false);
    }

    #[Test]
    public function a_username_cannot_inject_html_into_who_is_online(): void
    {
        $sneaky = User::factory()->create(['username' => '<img src=x onerror=alert(1)>']);

        $this->actingAs($this->reader)->get(route('users.show', ['user' => $sneaky->username]))->assertOk();

        $this->actingAs($this->onlooker)
            ->get(route('here.index'))
            ->assertDontSee('<img src=x onerror=alert(1)>', false)
            ->assertSee('Examining <em>&lt;img src=x onerror=alert(1)&gt;</em>', false);
    }

    #[Test]
    public function each_page_records_the_same_text_as_before(): void
    {
        $topic = Topic::factory()->create(['section_id' => $this->section->id, 'title' => 'Favourite albums']);

        $pages = [
            [route('topic.show', ['topic' => $topic->id]), 'Reading <em>Favourite albums</em>', route('topic.show', ['topic' => $topic->id])],
            [route('section.show', ['section' => $this->section->id]), 'Browsing <em>Main Menu</em>', route('section.show', ['section' => $this->section->id])],
            [route('latest'), 'Viewing <em>Latest posts</em>', route('latest')],
            [route('users.index'), 'Viewing list of Users', route('users.index')],
            [route('users.show', ['user' => $this->onlooker->username]), 'Examining <em>'.e($this->onlooker->username).'</em>', route('users.show', ['user' => $this->onlooker->username])],
            [route('here.index'), 'Checking out <em>who else is online</em>', route('here.index')],
            [route('search.index'), 'Searching', route('search.index')],
        ];

        foreach ($pages as [$url, $text, $activityRoute]) {
            $this->actingAs($this->reader)->get($url)->assertOk();

            $activity = Activity::where('user_id', $this->reader->id)->sole();
            $this->assertSame($text, $activity->text, "activity text after visiting {$url}");
            $this->assertSame($activityRoute, $activity->route, "activity route after visiting {$url}");
        }
    }

    #[Test]
    public function the_action_is_escaped_too(): void
    {
        ActivityHelper::recordActivity($this->reader, 'Fish & chips');

        $this->assertSame('Fish &amp; chips', Activity::where('user_id', $this->reader->id)->sole()->text);
    }
}
