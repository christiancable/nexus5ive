<?php

namespace Tests\Feature;

use App\Helpers\ChatHelper;
use App\Models\Chat;
use App\Models\ChatMessage;
use App\Models\Mode;
use App\Models\Section;
use App\Models\Theme;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

/**
 * Multi-step state changes either complete or leave nothing behind.
 * Each failure test makes the last step throw and checks the earlier steps were rolled back.
 */
class AtomicStateChangesTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function a_chat_message_that_fails_for_the_partner_is_not_kept_for_the_sender(): void
    {
        $sender = User::factory()->create();
        $partner = User::factory()->create();

        $created = 0;
        ChatMessage::creating(function () use (&$created): void {
            if (++$created === 2) {
                throw new RuntimeException('partner copy failed');
            }
        });

        try {
            ChatHelper::sendMessage($sender->id, $partner->id, 'Hello');
            $this->fail('Expected the partner copy to fail');
        } catch (RuntimeException) {
            // expected
        }

        $this->assertSame(0, ChatMessage::count());
        $this->assertSame(0, Chat::count());
    }

    #[Test]
    public function activating_a_mode_leaves_exactly_one_active(): void
    {
        $theme = Theme::factory()->create();
        $current = Mode::factory()->create(['active' => true, 'theme_id' => $theme->id]);
        $next = Mode::factory()->create(['active' => false, 'theme_id' => $theme->id]);

        $next->activate();

        $this->assertFalse($current->fresh()->active);
        $this->assertTrue($next->fresh()->active);
        $this->assertSame(1, Mode::where('active', true)->count());
    }

    #[Test]
    public function a_failed_mode_switch_keeps_the_current_mode_active(): void
    {
        $theme = Theme::factory()->create();
        $current = Mode::factory()->create(['active' => true, 'theme_id' => $theme->id]);
        $next = Mode::factory()->create(['active' => false, 'theme_id' => $theme->id]);

        Mode::saving(function (Mode $mode) use ($next): void {
            if ($mode->is($next)) {
                throw new RuntimeException('activation failed');
            }
        });

        try {
            $next->activate();
            $this->fail('Expected the activation to fail');
        } catch (RuntimeException) {
            // expected
        }

        $this->assertTrue($current->fresh()->active);
        $this->assertFalse($next->fresh()->active);
    }

    /**
     * @return array{User, Topic, Topic}
     */
    private function sectionWithStickyTopic(): array
    {
        $moderator = User::factory()->create();
        $section = Section::factory()->for($moderator, 'moderator')->create(['parent_id' => null]);
        $sticky = Topic::factory()->create(['section_id' => $section->id, 'sticky' => true]);
        $other = Topic::factory()->create(['section_id' => $section->id, 'sticky' => false]);

        return [$moderator, $sticky, $other];
    }

    private function makeSticky(User $moderator, Topic $topic): TestResponse
    {
        return $this->actingAs($moderator)->put(route('topic.update', $topic), [
            'id' => $topic->id,
            "topicUpdate{$topic->id}" => [
                'id' => $topic->id,
                'title' => $topic->title,
                'intro' => $topic->intro,
                'section_id' => $topic->section_id,
                'weight' => $topic->weight ?? 0,
                'readonly' => 0,
                'secret' => 0,
                'sticky' => 1,
            ],
        ]);
    }

    #[Test]
    public function making_a_topic_sticky_unsticks_the_other_topics_in_its_section(): void
    {
        [$moderator, $sticky, $other] = $this->sectionWithStickyTopic();

        $this->makeSticky($moderator, $other)->assertRedirect();

        $this->assertTrue($other->fresh()->sticky);
        $this->assertFalse($sticky->fresh()->sticky);
    }

    #[Test]
    public function a_section_moderator_who_is_not_an_admin_can_update_a_topic(): void
    {
        [$moderator, , $other] = $this->sectionWithStickyTopic();
        $this->assertFalse((bool) $moderator->administrator);

        $this->makeSticky($moderator, $other)->assertRedirect(route('section.show', ['section' => $other->section_id]));
    }

    #[Test]
    public function only_the_sections_moderator_can_update_its_topics(): void
    {
        [, , $other] = $this->sectionWithStickyTopic();

        $this->makeSticky(User::factory()->create(), $other)->assertForbidden();
        $this->assertFalse($other->fresh()->sticky);
    }

    #[Test]
    public function a_failed_sticky_change_leaves_the_section_as_it_was(): void
    {
        [$moderator, $sticky, $other] = $this->sectionWithStickyTopic();

        // the topic saves, then the next step fails
        Topic::updated(function (Topic $topic) use ($other): void {
            if ($topic->is($other)) {
                throw new RuntimeException('update failed');
            }
        });

        $this->makeSticky($moderator, $other)->assertServerError();

        $this->assertFalse($other->fresh()->sticky);
        $this->assertTrue($sticky->fresh()->sticky);
    }
}
