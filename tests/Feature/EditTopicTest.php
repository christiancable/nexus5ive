<?php

namespace Tests\Feature;

use App\Models\Section;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The edit topic panel (#704): Save changes saves the words and settings, Move is its own action,
 * and Anonymous is fixed when the topic starts.
 */
class EditTopicTest extends TestCase
{
    use RefreshDatabase;

    private User $moderator;

    private Section $home;

    private Section $section;

    private Section $elsewhere;

    protected function setUp(): void
    {
        parent::setUp();

        $this->moderator = User::factory()->create(['administrator' => false]);
        $this->home = Section::factory()->for($this->moderator, 'moderator')->home()->create();
        $this->section = Section::factory()->for($this->moderator, 'moderator')->for($this->home, 'parent')->create(['title' => 'The Bar']);
        $this->elsewhere = Section::factory()->for($this->moderator, 'moderator')->for($this->home, 'parent')->create(['title' => 'Beer garden']);
    }

    /**
     * Submits the topic's edit form as the page fills it in, with any changes.
     *
     * @param  array<string, mixed>  $changes
     */
    private function saveTopic(Topic $topic, array $changes = []): TestResponse
    {
        return $this->actingAs($this->moderator)->patch(route('topic.update', $topic), [
            'id' => $topic->id,
            "topicUpdate{$topic->id}" => array_merge([
                'id' => $topic->id,
                'title' => $topic->title,
                'intro' => $topic->intro,
                'weight' => $topic->weight ?? 0,
                'readonly' => 0,
                'sticky' => 0,
            ], $changes),
        ]);
    }

    private function moveTopic(Topic $topic, mixed $sectionId, ?User $user = null): TestResponse
    {
        return $this->actingAs($user ?? $this->moderator)
            ->from(route('section.show', $topic->section_id))
            ->patch(route('topic.move', $topic), [
                "topicMove{$topic->id}" => ['section_id' => $sectionId],
            ]);
    }

    #[Test]
    public function the_panel_shows_the_topic_with_labelled_fields(): void
    {
        $topic = Topic::factory()->for($this->section)->create(['title' => 'Friday night', 'intro' => 'Who is out?', 'weight' => 7]);

        $this->actingAs($this->moderator)
            ->get(route('section.show', $this->section))
            ->assertSee('Editing topic: Friday night')
            ->assertSee('<label class="form-label fw-semibold" for="topicUpdate'.$topic->id.'-title">Title</label>', false)
            ->assertSee('value="Friday night"', false)
            ->assertSee('name="topicUpdate'.$topic->id.'[intro]"', false)
            ->assertSee('Who is out?')
            ->assertSee('id="topicUpdate'.$topic->id.'-readonly"', false)
            ->assertSee('id="topicUpdate'.$topic->id.'-weight" min="0" step="1" inputmode="numeric" value="7"', false)
            ->assertSee('Save changes')
            ->assertSee('Archive &ldquo;Friday night&rdquo;?', false)
            ->assertSee(route('archive.index'));
    }

    #[Test]
    public function anonymous_is_shown_but_not_offered(): void
    {
        $anonymous = Topic::factory()->for($this->section)->create(['secret' => true]);
        $named = Topic::factory()->for($this->elsewhere)->create(['secret' => false]);

        $this->actingAs($this->moderator)
            ->get(route('section.show', $this->section))
            ->assertSee('<strong>Anonymous.</strong>', false)
            ->assertDontSee('name="topicUpdate'.$anonymous->id.'[secret]"', false);

        $this->actingAs($this->moderator)
            ->get(route('section.show', $this->elsewhere))
            ->assertSee('<strong>Not anonymous.</strong>', false)
            ->assertDontSee('name="topicUpdate'.$named->id.'[secret]"', false);
    }

    #[Test]
    public function saving_changes_the_words_and_settings(): void
    {
        $topic = Topic::factory()->for($this->section)->create(['title' => 'Before', 'readonly' => false]);

        $this->saveTopic($topic, ['title' => 'After', 'intro' => 'New intro', 'readonly' => 1, 'weight' => 12])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('section.show', $this->section));

        $topic->refresh();
        $this->assertSame('After', $topic->title);
        $this->assertSame('New intro', $topic->intro);
        $this->assertSame(1, $topic->readonly);
        $this->assertSame(12, $topic->weight);
    }

    #[Test]
    public function saving_never_changes_anonymous(): void
    {
        $named = Topic::factory()->for($this->section)->create(['secret' => false]);
        $anonymous = Topic::factory()->for($this->section)->create(['secret' => true]);

        $this->saveTopic($named, ['secret' => 1])->assertSessionHasNoErrors();
        $this->saveTopic($anonymous, ['secret' => 0])->assertSessionHasNoErrors();

        $this->assertSame(0, $named->fresh()->secret);
        $this->assertSame(1, $anonymous->fresh()->secret);
    }

    #[Test]
    public function saving_never_moves_the_topic(): void
    {
        $topic = Topic::factory()->for($this->section)->create();

        $this->saveTopic($topic, ['section_id' => $this->elsewhere->id])->assertSessionHasNoErrors();

        $this->assertSame($this->section->id, $topic->fresh()->section_id);
    }

    #[Test]
    public function a_rejected_save_keeps_what_was_typed_and_marks_the_field(): void
    {
        $topic = Topic::factory()->for($this->section)->create(['title' => 'Friday night']);

        $this->from(route('section.show', $this->section));
        $this->saveTopic($topic, ['title' => '', 'intro' => 'Typed but not saved', 'weight' => 33])
            ->assertSessionHasErrorsIn("topicUpdate{$topic->id}", ["topicUpdate{$topic->id}.title"]);

        $this->actingAs($this->moderator)
            ->get(route('section.show', $this->section))
            ->assertSee('id="topicUpdate'.$topic->id.'-title-error"', false)
            ->assertSee('Title is required.')
            ->assertSee('Typed but not saved')
            ->assertSee('id="topicUpdate'.$topic->id.'-weight" min="0" step="1" inputmode="numeric" value="33"', false);
    }

    #[Test]
    public function an_empty_order_is_explained(): void
    {
        $topic = Topic::factory()->for($this->section)->create();

        $this->saveTopic($topic, ['weight' => ''])
            ->assertSessionHasErrorsIn("topicUpdate{$topic->id}", ["topicUpdate{$topic->id}.weight" => 'Give the topic an order: 0 or more.']);
    }

    #[Test]
    public function moving_puts_the_topic_in_the_other_section_and_says_so(): void
    {
        $topic = Topic::factory()->for($this->section)->create(['title' => 'Friday night']);

        $this->moveTopic($topic, $this->elsewhere->id)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('section.show', $this->elsewhere));

        $this->assertSame($this->elsewhere->id, $topic->fresh()->section_id);

        $this->actingAs($this->moderator)
            ->get(route('section.show', $this->elsewhere))
            ->assertSee('Moved <strong>Friday night</strong> here from <strong>The Bar</strong>.', false);
    }

    #[Test]
    public function the_move_form_offers_only_the_other_sections_the_moderator_can_move_into(): void
    {
        $topic = Topic::factory()->for($this->section)->create();
        $notTheirs = Section::factory()->for(User::factory(), 'moderator')->for($this->home, 'parent')->create(['title' => 'Somebody else\'s']);

        $response = $this->actingAs($this->moderator)->get(route('section.show', $this->section));

        $response->assertSee('id="topicMove'.$topic->id.'-section"', false)
            ->assertSee('<option value="'.$this->elsewhere->id.'"', false)
            ->assertDontSee('<option value="'.$this->section->id.'"', false)
            ->assertDontSee('<option value="'.$notTheirs->id.'"', false);
    }

    #[Test]
    public function there_is_no_move_form_when_there_is_nowhere_to_move_to(): void
    {
        $moderator = User::factory()->create(['administrator' => false]);
        $onlySection = Section::factory()->for($moderator, 'moderator')->for($this->home, 'parent')->create();
        Topic::factory()->for($onlySection)->create();

        $this->actingAs($moderator)
            ->get(route('section.show', $onlySection))
            ->assertSee('data-test="topic-edit-panel"', false)
            ->assertDontSee('data-test="topic-move-form"', false);
    }

    #[Test]
    public function a_moderator_cannot_move_a_topic_into_a_section_they_do_not_moderate(): void
    {
        $topic = Topic::factory()->for($this->section)->create();
        $notTheirs = Section::factory()->for(User::factory(), 'moderator')->for($this->home, 'parent')->create();

        $this->moveTopic($topic, $notTheirs->id)->assertForbidden();

        $this->assertSame($this->section->id, $topic->fresh()->section_id);
    }

    #[Test]
    public function only_a_moderator_of_the_topic_can_move_it(): void
    {
        $topic = Topic::factory()->for($this->section)->create();

        $this->moveTopic($topic, $this->elsewhere->id, User::factory()->create(['administrator' => false]))->assertForbidden();

        $this->assertSame($this->section->id, $topic->fresh()->section_id);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function badDestinations(): array
    {
        return [
            'the same section' => ['same'],
            'no section' => ['none'],
            'a section that does not exist' => ['missing'],
        ];
    }

    #[Test]
    #[DataProvider('badDestinations')]
    public function a_move_to_a_bad_destination_is_rejected_beside_the_move_field(string $destination): void
    {
        $topic = Topic::factory()->for($this->section)->create();
        $sectionId = ['same' => $this->section->id, 'none' => '', 'missing' => 999999][$destination];

        $this->moveTopic($topic, $sectionId)
            ->assertSessionHasErrorsIn("topicUpdate{$topic->id}", ["topicMove{$topic->id}.section_id"]);

        $this->assertSame($this->section->id, $topic->fresh()->section_id);

        $this->actingAs($this->moderator)
            ->get(route('section.show', $this->section))
            ->assertSee('id="topicMove'.$topic->id.'-section-error"', false);
    }

    #[Test]
    public function a_topic_can_move_into_a_section_that_shares_its_id(): void
    {
        // the move rule once compared the topic's id with the destination section's id
        $destination = Section::factory()->for($this->moderator, 'moderator')->for($this->home, 'parent')->create();
        $topic = Topic::factory()->for($this->section)->create(['id' => $destination->id]);

        $this->moveTopic($topic, $destination->id)->assertSessionHasNoErrors();

        $this->assertSame($destination->id, $topic->fresh()->section_id);
    }

    #[Test]
    public function the_new_topic_form_says_anonymous_cannot_change_later(): void
    {
        $this->actingAs($this->moderator)
            ->get(route('section.show', $this->section))
            ->assertSee('This can&#039;t be changed once the topic starts.', false);
    }
}
