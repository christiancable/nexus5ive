<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\Section;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
            ->create(['parent_id' => null]);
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
}
