<?php

namespace Tests\Feature;

use App\Models\Section;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Topics are only pinned in sections where members start topics (Section::allowsPinnedTopics()).
 * Elsewhere moderators set the order, and a sticky topic is neither listed first nor shown as pinned.
 */
class PinnedTopicTest extends TestCase
{
    use RefreshDatabase;

    private User $moderator;

    private Section $home;

    protected function setUp(): void
    {
        parent::setUp();

        $this->moderator = User::factory()->create();
        $this->home = Section::factory()->for($this->moderator, 'moderator')->home()->create();
    }

    private function section(bool $allowUserTopics): Section
    {
        return Section::factory()
            ->for($this->moderator, 'moderator')
            ->for($this->home, 'parent')
            ->create(['allow_user_topics' => $allowUserTopics]);
    }

    #[Test]
    public function a_sticky_topic_is_pinned_only_where_members_start_topics(): void
    {
        $open = Topic::factory()->for($this->section(true))->create(['sticky' => true]);
        $ordered = Topic::factory()->for($this->section(false))->create(['sticky' => true]);
        $plain = Topic::factory()->for($this->section(true))->create(['sticky' => false]);

        $this->assertTrue($open->isPinned());
        $this->assertFalse($ordered->isPinned());
        $this->assertFalse($plain->isPinned());
    }

    #[Test]
    public function the_pinned_icon_shows_only_where_topics_can_be_pinned(): void
    {
        $open = $this->section(true);
        Topic::factory()->for($open)->create(['sticky' => true]);
        $ordered = $this->section(false);
        Topic::factory()->for($ordered)->create(['sticky' => true]);

        $this->actingAs($this->moderator)
            ->get(route('section.show', $open))
            ->assertSee('data-test="pinned-icon"', false);

        $this->actingAs($this->moderator)
            ->get(route('section.show', $ordered))
            ->assertDontSee('data-test="pinned-icon"', false);
    }

    #[Test]
    public function the_edit_form_offers_sticky_only_where_topics_can_be_pinned(): void
    {
        $open = $this->section(true);
        $pinnable = Topic::factory()->for($open)->create();
        $ordered = $this->section(false);
        $unpinnable = Topic::factory()->for($ordered)->create();

        $this->actingAs($this->moderator)
            ->get(route('section.show', $open))
            ->assertSee('id="topicUpdate'.$pinnable->id.'-sticky"', false);

        $this->actingAs($this->moderator)
            ->get(route('section.show', $ordered))
            ->assertSee('id="topicUpdate'.$unpinnable->id.'-readonly"', false)
            ->assertDontSee('id="topicUpdate'.$unpinnable->id.'-sticky"', false);
    }

    #[Test]
    public function listed_topics_already_know_their_section(): void
    {
        $section = $this->section(true);
        Topic::factory()->for($section)->count(3)->create(['sticky' => true]);

        $section->topics()->get()->each(
            fn (Topic $topic) => $this->assertTrue($topic->relationLoaded('section'))
        );
    }
}
