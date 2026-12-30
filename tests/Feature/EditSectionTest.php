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
 * The section editor (#709): one panel wherever it opens. Whoever moderates the parent decides the
 * moderator and the order; Move and Archive are their own actions; the home section can't be moved,
 * reordered or archived.
 */
class EditSectionTest extends TestCase
{
    use RefreshDatabase;

    private User $sysop;

    private User $barKeeper;

    private Section $home;

    private Section $bar;

    private Section $garden;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sysop = User::factory()->create(['administrator' => false, 'username' => 'sysop']);
        $this->barKeeper = User::factory()->create(['administrator' => false, 'username' => 'barkeeper']);
        $this->home = Section::factory()->for($this->sysop, 'moderator')->home()->create(['title' => 'Welcome']);
        $this->bar = Section::factory()->for($this->barKeeper, 'moderator')->for($this->home, 'parent')
            ->create(['title' => 'The Bar', 'weight' => 3]);
        $this->garden = Section::factory()->for($this->sysop, 'moderator')->for($this->home, 'parent')->create(['title' => 'Beer garden']);
    }

    /**
     * Submits the section editor as the page fills it in, with any changes.
     *
     * @param  array<string, mixed>  $changes
     */
    private function saveSection(Section $section, User $user, array $changes = []): TestResponse
    {
        return $this->actingAs($user)->patch(route('section.update', $section), [
            'id' => $section->id,
            'form' => [
                "section{$section->id}" => array_merge([
                    'title' => $section->title,
                    'intro' => $section->intro,
                    'allow_user_topics' => 0,
                    'moderator' => $section->moderator->username,
                    'weight' => $section->weight ?? 0,
                ], $changes),
            ],
        ]);
    }

    private function moveSection(Section $section, mixed $parentId, ?User $user = null): TestResponse
    {
        return $this->actingAs($user ?? $this->sysop)
            ->patch(route('section.move', $section), ["sectionMove{$section->id}" => ['parent_id' => $parentId]]);
    }

    #[Test]
    public function the_heading_and_the_row_open_the_same_panel(): void
    {
        $fields = ['data-test="section-edit-panel"', 'Editing section: The Bar', 'id="section'.$this->bar->id.'-title"',
            'id="section'.$this->bar->id.'-intro"', 'id="section'.$this->bar->id.'-allow_user_topics"',
            'id="section'.$this->bar->id.'-moderator"', 'id="section'.$this->bar->id.'-weight"', 'data-test="section-move-form"', 'Archive section'];

        // the row in Welcome, as its moderator
        $this->actingAs($this->sysop)->get(route('section.show', $this->home))->assertOk()->assertSeeInOrder($fields, false);

        // the section's own heading, as an admin (who moderates everything, the parent included)
        $admin = User::factory()->create(['administrator' => true]);
        $this->actingAs($admin)->get(route('section.show', $this->bar))->assertOk()->assertSeeInOrder($fields, false);
    }

    #[Test]
    public function the_moderator_box_suggests_verified_members_only(): void
    {
        User::factory()->unverified()->create(['username' => 'notyet']);

        $this->actingAs($this->sysop)->get(route('section.show', $this->home))
            ->assertSee('value="barkeeper"', false)
            ->assertSee('<option value="sysop"></option>', false)
            ->assertDontSee('<option value="notyet"></option>', false);
    }

    #[Test]
    public function the_parent_moderator_saves_every_setting(): void
    {
        $newKeeper = User::factory()->create(['username' => 'lou']);

        $this->saveSection($this->bar, $this->sysop, [
            'title' => 'The Snug', 'intro' => 'Quieter now', 'allow_user_topics' => 1, 'moderator' => 'lou', 'weight' => 7,
        ])->assertSessionHasNoErrors()->assertRedirect(route('section.show', $this->bar));

        $this->bar->refresh();
        $this->assertSame('The Snug', $this->bar->title);
        $this->assertSame('Quieter now', $this->bar->intro);
        $this->assertTrue($this->bar->allow_user_topics);
        $this->assertSame($newKeeper->id, $this->bar->user_id);
        $this->assertSame(7, $this->bar->weight);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function badModerators(): array
    {
        return [
            'nobody by that name' => ['nobody', 'Choose an existing member with a verified email address.'],
            'unverified email' => ['notyet', 'Choose an existing member with a verified email address.'],
            'left empty' => ['', 'Choose who moderates this section.'],
        ];
    }

    #[Test]
    #[DataProvider('badModerators')]
    public function the_moderator_must_be_an_existing_verified_member(string $moderator, string $message): void
    {
        User::factory()->unverified()->create(['username' => 'notyet']);

        $this->saveSection($this->bar, $this->sysop, ['title' => 'Typed title', 'moderator' => $moderator])
            ->assertSessionHasErrorsIn("sectionUpdate{$this->bar->id}", ["form.section{$this->bar->id}.moderator" => $message]);

        $this->assertSame($this->barKeeper->id, $this->bar->fresh()->user_id);
        $this->assertSame('The Bar', $this->bar->fresh()->title);
    }

    #[Test]
    public function a_rejected_save_reopens_the_panel_with_what_was_typed(): void
    {
        $this->from(route('section.show', $this->home))
            ->saveSection($this->bar, $this->sysop, ['title' => 'Typed title', 'moderator' => 'nobody']);

        $this->actingAs($this->sysop)->get(route('section.show', $this->home))
            ->assertSee('class="tab-pane fade show active" id="section-'.$this->bar->id.'-edit"', false)
            ->assertSee('value="Typed title"', false)
            ->assertSee('value="nobody"', false)
            ->assertSee('Choose an existing member with a verified email address.');
    }

    #[Test]
    public function the_sections_own_moderator_edits_the_words_but_not_who_moderates_or_the_order(): void
    {
        $this->actingAs($this->barKeeper)->get(route('section.show', $this->bar))
            ->assertSee('data-test="section-edit-panel"', false)
            ->assertSee('id="section'.$this->bar->id.'-allow_user_topics"', false)
            ->assertDontSee('id="section'.$this->bar->id.'-moderator"', false)
            ->assertDontSee('id="section'.$this->bar->id.'-weight"', false)
            ->assertDontSee('data-test="section-move-form"', false)
            ->assertDontSee('Archive section');

        // sent anyway, they're ignored
        $this->saveSection($this->bar, $this->barKeeper, ['title' => 'Renamed', 'moderator' => 'barkeeper', 'weight' => 0])
            ->assertSessionHasNoErrors();
        $this->saveSection($this->bar, $this->barKeeper, ['title' => 'Renamed', 'moderator' => 'sysop', 'weight' => 99])->assertSessionHasNoErrors();

        $this->bar->refresh();
        $this->assertSame('Renamed', $this->bar->title);
        $this->assertSame($this->barKeeper->id, $this->bar->user_id);
        $this->assertSame(3, $this->bar->weight);
    }

    #[Test]
    public function the_home_section_has_no_order_move_or_archive(): void
    {
        $this->actingAs($this->sysop)->get(route('section.show', $this->home))
            ->assertSee('id="section'.$this->home->id.'-title"', false)
            ->assertDontSee('id="section'.$this->home->id.'-weight"', false)
            ->assertDontSee('id="sectionMove'.$this->home->id.'-parent"', false)
            ->assertDontSee('id="section-heading-'.$this->home->id.'-archive"', false)
            // its own moderator isn't an admin, so can't hand it over
            ->assertDontSee('id="section'.$this->home->id.'-moderator"', false);

        $this->saveSection($this->home, $this->sysop, ['title' => 'Main Menu', 'weight' => 5])->assertSessionHasNoErrors();
        $this->assertSame('Main Menu', $this->home->fresh()->title);
        $this->assertNull($this->home->fresh()->parent_id);
    }

    #[Test]
    public function an_admin_can_change_who_moderates_the_home_section(): void
    {
        $admin = User::factory()->create(['administrator' => true]);

        $this->actingAs($admin)->get(route('section.show', $this->home))
            ->assertSee('id="section'.$this->home->id.'-moderator"', false)
            ->assertDontSee('id="section'.$this->home->id.'-weight"', false);

        $this->saveSection($this->home, $admin, ['moderator' => 'barkeeper'])->assertSessionHasNoErrors();
        $this->assertSame($this->barKeeper->id, $this->home->fresh()->user_id);
    }

    #[Test]
    public function a_section_moves_with_its_own_button(): void
    {
        $this->moveSection($this->bar, $this->garden->id)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('section.show', $this->garden));

        $this->assertSame($this->garden->id, $this->bar->fresh()->parent_id);
        $this->get(route('section.show', $this->garden))->assertSee('Moved', false)->assertSee('The Bar');
    }

    #[Test]
    public function saving_never_moves_a_section(): void
    {
        $this->saveSection($this->bar, $this->sysop, ['parent_id' => $this->garden->id])->assertSessionHasNoErrors();

        $this->assertSame($this->home->id, $this->bar->fresh()->parent_id);
    }

    #[Test]
    public function the_move_list_leaves_out_the_section_what_is_inside_it_and_where_it_is(): void
    {
        $snug = Section::factory()->for($this->barKeeper, 'moderator')->for($this->bar, 'parent')->create(['title' => 'Snug']);

        $this->actingAs($this->sysop)->get(route('section.show', $this->home))
            ->assertSee('<option value="'.$this->garden->id.'" >Beer garden</option>', false)
            ->assertDontSee('<option value="'.$snug->id.'"', false);

        $options = $this->sysop->sectionsToMoveSectionInto($this->bar)->modelKeys();
        $this->assertSame([$this->garden->id], $options);
    }

    #[Test]
    public function there_is_no_move_form_when_there_is_nowhere_to_go(): void
    {
        $this->garden->delete();

        $this->actingAs($this->sysop)->get(route('section.show', $this->home))
            ->assertDontSee('data-test="section-move-form"', false)
            ->assertSee('Archive section');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function badDestinations(): array
    {
        return [
            'where it already is' => ['home'],
            'itself' => ['bar'],
            'inside itself' => ['snug'],
            'a section that does not exist' => ['missing'],
            'nothing chosen' => ['empty'],
        ];
    }

    #[Test]
    #[DataProvider('badDestinations')]
    public function a_section_cannot_move_somewhere_it_cannot_go(string $destination): void
    {
        $snug = Section::factory()->for($this->barKeeper, 'moderator')->for($this->bar, 'parent')->create();
        $parentId = match ($destination) {
            'home' => $this->home->id,
            'bar' => $this->bar->id,
            'snug' => $snug->id,
            'missing' => 999999,
            'empty' => '',
        };

        $this->moveSection($this->bar, $parentId)
            ->assertSessionHasErrorsIn("sectionUpdate{$this->bar->id}", ["sectionMove{$this->bar->id}.parent_id"]);

        $this->assertSame($this->home->id, $this->bar->fresh()->parent_id);
    }

    #[Test]
    public function moving_needs_the_parent_and_the_destination(): void
    {
        // the section's own moderator doesn't moderate Welcome
        $this->moveSection($this->bar, $this->garden->id, $this->barKeeper)->assertForbidden();

        // the parent's moderator doesn't moderate somewhere else
        $elsewhere = Section::factory()->for($this->barKeeper, 'moderator')->for($this->home, 'parent')->create();
        $this->moveSection($this->bar, $elsewhere->id)->assertForbidden();

        $this->assertSame($this->home->id, $this->bar->fresh()->parent_id);
    }

    #[Test]
    public function archive_asks_first_and_says_what_goes_with_it(): void
    {
        Topic::factory()->count(2)->for($this->bar)->create();
        Section::factory()->for($this->barKeeper, 'moderator')->for($this->bar, 'parent')->create();

        $this->actingAs($this->sysop)->get(route('section.show', $this->home))
            ->assertSee('data-confirm-toggle', false)
            ->assertSee('Archive &ldquo;The Bar&rdquo;?', false)
            ->assertSee('It disappears from Welcome with 2 topics and 1 section inside it, and everything in those.', false);

        $this->actingAs($this->sysop)->delete(route('section.destroy', $this->bar))->assertRedirect(route('section.show', $this->home));
        $this->assertSoftDeleted($this->bar);
    }

    #[Test]
    public function an_empty_section_says_only_where_it_disappears_from(): void
    {
        $this->actingAs($this->sysop)->get(route('section.show', $this->home))
            ->assertSee('It disappears from Welcome.', false);
    }
}
