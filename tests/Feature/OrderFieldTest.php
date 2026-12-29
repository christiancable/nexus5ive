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
 * The Order field on the topic and section edit forms (#706). It used to be a 0 to 10 list, so a record
 * ordered above 10 showed as 0 and saving any other change reset it. It's now a number box from 0.
 */
class OrderFieldTest extends TestCase
{
    use RefreshDatabase;

    private User $moderator;

    private Section $home;

    private Section $section;

    protected function setUp(): void
    {
        parent::setUp();

        $this->moderator = User::factory()->create();
        $this->home = Section::factory()->for($this->moderator, 'moderator')->home()->create();
        $this->section = Section::factory()->for($this->moderator, 'moderator')->for($this->home, 'parent')->create();
    }

    /**
     * Submits the topic's edit form as the page fills it in, with any changes.
     *
     * @param  array<string, mixed>  $changes
     */
    private function updateTopic(Topic $topic, array $changes = []): TestResponse
    {
        return $this->actingAs($this->moderator)->patch(route('topic.update', $topic), [
            'id' => $topic->id,
            "topicUpdate{$topic->id}" => array_merge([
                'id' => $topic->id,
                'title' => $topic->title,
                'intro' => $topic->intro,
                'section_id' => $topic->section_id,
                'weight' => $topic->weight,
                'readonly' => 0,
                'secret' => 0,
            ], $changes),
        ]);
    }

    /**
     * Submits the sub section's edit form as the page fills it in, with any changes.
     *
     * @param  array<string, mixed>  $changes
     */
    private function updateSection(Section $section, array $changes = []): TestResponse
    {
        return $this->actingAs($this->moderator)->patch(route('section.update', $section), [
            'id' => $section->id,
            'form' => [
                "section{$section->id}" => array_merge([
                    'title' => $section->title,
                    'intro' => $section->intro,
                    'user_id' => $section->user_id,
                    'parent_id' => $section->parent_id,
                    'weight' => $section->weight,
                ], $changes),
            ],
        ]);
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidOrders(): array
    {
        return [
            'negative' => [-1],
            'fraction' => [1.5],
            'text' => ['first'],
        ];
    }

    #[Test]
    public function the_topic_edit_form_shows_an_order_above_ten_as_it_is(): void
    {
        $topic = Topic::factory()->for($this->section)->create(['weight' => 49]);

        $this->actingAs($this->moderator)
            ->get(route('section.show', $this->section))
            ->assertSee('id="topicUpdate'.$topic->id.'-weight" min="0" step="1" inputmode="numeric" value="49"', false)
            ->assertDontSee('<option value="10"', false);
    }

    #[Test]
    public function saving_another_change_keeps_a_topic_order_above_ten(): void
    {
        $topic = Topic::factory()->for($this->section)->create(['weight' => 49, 'title' => 'Before']);

        $this->updateTopic($topic, ['title' => 'After'])->assertSessionHasNoErrors();

        $topic->refresh();
        $this->assertSame('After', $topic->title);
        $this->assertSame(49, $topic->weight);
    }

    #[Test]
    public function a_topic_can_be_given_any_order_from_zero(): void
    {
        $topic = Topic::factory()->for($this->section)->create(['weight' => 3]);

        $this->updateTopic($topic, ['weight' => 100])->assertSessionHasNoErrors();
        $this->assertSame(100, $topic->fresh()->weight);

        $this->updateTopic($topic->fresh(), ['weight' => 0])->assertSessionHasNoErrors();
        $this->assertSame(0, $topic->fresh()->weight);
    }

    #[Test]
    #[DataProvider('invalidOrders')]
    public function a_topic_order_that_is_not_a_whole_number_from_zero_is_rejected(mixed $weight): void
    {
        $topic = Topic::factory()->for($this->section)->create(['weight' => 5]);

        $this->updateTopic($topic, ['weight' => $weight])
            ->assertSessionHasErrorsIn("topicUpdate{$topic->id}", ["topicUpdate{$topic->id}.weight"]);

        $this->assertSame(5, $topic->fresh()->weight);
    }

    #[Test]
    public function a_rejected_topic_order_is_marked_beside_the_field(): void
    {
        $topic = Topic::factory()->for($this->section)->create(['weight' => 5]);

        $this->from(route('section.show', $this->section));
        $this->updateTopic($topic, ['weight' => -1]);

        $this->actingAs($this->moderator)
            ->get(route('section.show', $this->section))
            ->assertSee('id="topicUpdate'.$topic->id.'-weight-error"', false)
            ->assertSee('Order can&#039;t be below 0.', false);
    }

    #[Test]
    public function the_section_edit_form_shows_and_keeps_its_order(): void
    {
        $subSection = Section::factory()->for($this->moderator, 'moderator')->for($this->section, 'parent')->create(['weight' => 15]);

        $this->actingAs($this->moderator)
            ->get(route('section.show', $this->section))
            ->assertSee('id="section'.$subSection->id.'-weight" min="0" step="1" inputmode="numeric" value="15"', false);

        $this->updateSection($subSection, ['title' => 'Renamed'])->assertSessionHasNoErrors();

        $subSection->refresh();
        $this->assertSame('Renamed', $subSection->title);
        $this->assertSame(15, $subSection->weight);
    }

    #[Test]
    #[DataProvider('invalidOrders')]
    public function a_section_order_that_is_not_a_whole_number_from_zero_is_rejected(mixed $weight): void
    {
        $subSection = Section::factory()->for($this->moderator, 'moderator')->for($this->section, 'parent')->create(['weight' => 2]);

        $this->updateSection($subSection, ['weight' => $weight])
            ->assertSessionHasErrorsIn("sectionUpdate{$subSection->id}", ["form.section{$subSection->id}.weight"]);

        $this->assertSame(2, $subSection->fresh()->weight);
    }
}
