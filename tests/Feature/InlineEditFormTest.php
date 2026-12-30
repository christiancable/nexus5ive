<?php

namespace Tests\Feature;

use App\Models\Section;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The section and topic edit forms: each record's fields live under their own path
 * and validation errors go to that record's own error bag.
 */
class InlineEditFormTest extends TestCase
{
    use RefreshDatabase;

    protected User $moderator;

    protected Section $home;

    protected Section $section;

    protected Section $subSection;

    protected function setUp(): void
    {
        parent::setUp();

        $this->moderator = User::factory()->create(['administrator' => false]);
        $this->home = Section::factory()->for($this->moderator, 'moderator')->home()->create();
        $this->section = Section::factory()->for($this->moderator, 'moderator')->for($this->home, 'parent')->create();
        $this->subSection = Section::factory()->for($this->moderator, 'moderator')->for($this->section, 'parent')->create();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function updateSection(Section $section, array $overrides = [], ?int $bodyId = null): TestResponse
    {
        $bodyId ??= $section->id;

        return $this->actingAs($this->moderator)->patch(route('section.update', $section), [
            'id' => $bodyId,
            'form' => [
                "section{$bodyId}" => array_merge([
                    'title' => $section->title,
                    'intro' => $section->intro,
                    'moderator' => $section->moderator->username,
                    'weight' => 0,
                ], $overrides),
            ],
        ]);
    }

    #[Test]
    public function a_moderator_can_update_a_section(): void
    {
        $this->updateSection($this->section, ['title' => 'New title', 'intro' => 'New intro', 'allow_user_topics' => 1])
            ->assertRedirect(route('section.show', ['section' => $this->section->id]));

        $this->section->refresh();
        $this->assertSame('New title', $this->section->title);
        $this->assertSame('New intro', $this->section->intro);
        $this->assertTrue((bool) $this->section->allow_user_topics);
    }

    #[Test]
    public function a_section_validation_error_goes_to_that_sections_error_bag(): void
    {
        $this->updateSection($this->section, ['title' => ''])
            ->assertSessionHasErrorsIn("sectionUpdate{$this->section->id}", ["form.section{$this->section->id}.title"]);
    }

    #[Test]
    public function a_section_cannot_be_moved_inside_its_own_sub_section(): void
    {
        $this->actingAs($this->moderator)
            ->patch(route('section.move', $this->section), ["sectionMove{$this->section->id}" => ['parent_id' => $this->subSection->id]])
            ->assertSessionHasErrorsIn("sectionUpdate{$this->section->id}", ["sectionMove{$this->section->id}.parent_id"]);

        $this->assertSame($this->home->id, $this->section->fresh()->parent_id);
    }

    #[Test]
    public function the_home_section_keeps_no_parent(): void
    {
        $this->updateSection($this->home, ['title' => 'Main Menu', 'parent_id' => $this->section->id])
            ->assertRedirect();

        $this->home->refresh();
        $this->assertSame('Main Menu', $this->home->title);
        $this->assertNull($this->home->parent_id);
    }

    #[Test]
    public function the_section_in_the_url_decides_which_form_is_validated(): void
    {
        // a request for one section whose body carries another section's form is not a valid edit of the first
        $this->updateSection($this->section, ['title' => 'Sneaky'], bodyId: $this->subSection->id)
            ->assertSessionHasErrorsIn("sectionUpdate{$this->section->id}", ["form.section{$this->section->id}.title"]);

        $this->assertNotSame('Sneaky', $this->subSection->fresh()->title);
        $this->assertNotSame('Sneaky', $this->section->fresh()->title);
    }

    #[Test]
    public function a_topic_validation_error_goes_to_that_topics_error_bag(): void
    {
        $topic = Topic::factory()->create(['section_id' => $this->section->id, 'weight' => 0]);

        $this->actingAs($this->moderator)->patch(route('topic.update', $topic), [
            'id' => $topic->id,
            "topicUpdate{$topic->id}" => [
                'id' => $topic->id,
                'title' => '',
                'intro' => $topic->intro,
                'section_id' => $topic->section_id,
                'weight' => 0,
                'readonly' => 0,
                'secret' => 0,
            ],
        ])->assertSessionHasErrorsIn("topicUpdate{$topic->id}", ["topicUpdate{$topic->id}.title"]);
    }
}
