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
 * Adding a section (#708): the section editor's fields, behind a full-width "Add new section" button between the
 * topics and the sections, for whoever moderates the section it goes in. "Start new topic" above the topics looks the same.
 */
class NewSectionPanelTest extends TestCase
{
    use RefreshDatabase;

    private User $sysop;

    private User $barKeeper;

    private User $member;

    private Section $home;

    private Section $bar;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sysop = User::factory()->create(['administrator' => false, 'username' => 'sysop']);
        $this->barKeeper = User::factory()->create(['administrator' => false, 'username' => 'barkeeper']);
        $this->member = User::factory()->create(['administrator' => false, 'username' => 'member']);
        $this->home = Section::factory()->for($this->sysop, 'moderator')->home()->create(['title' => 'Welcome']);
        $this->bar = Section::factory()->for($this->barKeeper, 'moderator')->for($this->home, 'parent')
            ->create(['title' => 'The Bar', 'weight' => 0]);
    }

    /**
     * Submits the New section panel as the page fills it in, with any changes.
     *
     * @param  array<string, mixed>  $changes
     */
    private function createSection(User $user, array $changes = []): TestResponse
    {
        return $this->actingAs($user)->post(route('section.store'), array_merge([
            'parent_id' => $this->bar->id,
            'title' => 'The cellar',
            'intro' => 'Home brewing and **barrels**',
            'allow_user_topics' => 0,
            'moderator' => $user->username,
            'weight' => 0,
        ], $changes));
    }

    #[Test]
    public function the_moderator_sees_the_add_button_and_the_panel_with_every_field(): void
    {
        $this->actingAs($this->barKeeper)->get(route('section.show', $this->bar))
            ->assertOk()
            ->assertSee('data-test="new-section-button"', false)
            ->assertSee('Add new section')
            ->assertSeeInOrder([
                'New section in The Bar',
                'id="new-section-title"',
                'id="new-section-intro"',
                'Section settings',
                'id="new-section-allow_user_topics"',
                'id="new-section-moderator"',
                'id="new-section-weight"',
                'Create section',
                'Cancel',
            ], false)
            ->assertDontSee('Add New Section');
    }

    #[Test]
    public function the_add_button_only_shows_with_the_edit_switch_on(): void
    {
        // hidden by the page until the Edit switch shows the cog menus
        $this->actingAs($this->barKeeper)->get(route('section.show', $this->bar))
            ->assertSee('<div class="cog-menu d-none" data-test="new-section">', false);
    }

    #[Test]
    public function the_add_button_sits_after_the_topics_and_before_the_sections(): void
    {
        Topic::factory()->for($this->bar)->create(['title' => 'Friday night']);
        Section::factory()->for($this->barKeeper, 'moderator')->for($this->bar, 'parent')->create(['title' => 'Beer garden']);

        $this->actingAs($this->barKeeper)->get(route('section.show', $this->bar))
            ->assertSeeInOrder(['Friday night', 'data-test="new-section-button"', 'Beer garden'], false);
    }

    #[Test]
    public function members_see_no_way_to_add_a_section(): void
    {
        $this->actingAs($this->member)->get(route('section.show', $this->bar))
            ->assertOk()
            ->assertDontSee('data-test="new-section"', false)
            ->assertDontSee('action="'.route('section.store').'"', false);
    }

    #[Test]
    public function the_moderator_starts_as_you_and_only_verified_members_are_suggested(): void
    {
        User::factory()->unverified()->create(['username' => 'ghost']);

        $this->actingAs($this->barKeeper)->get(route('section.show', $this->bar))
            ->assertSee('id="new-section-moderator" list="new-section-moderators" autocomplete="off" required'."\n", false)
            ->assertSee('value="barkeeper"', false)
            ->assertSee('<option value="member"></option>', false)
            ->assertDontSee('<option value="ghost"></option>', false);
    }

    #[Test]
    public function order_starts_after_the_last_section(): void
    {
        $page = fn () => $this->actingAs($this->barKeeper)->get(route('section.show', $this->bar));

        // nothing inside yet: 0
        $page()->assertSee('name="weight" id="new-section-weight" min="0" step="1" inputmode="numeric" value="0"', false);

        Section::factory()->for($this->barKeeper, 'moderator')->for($this->bar, 'parent')->create(['weight' => 20]);
        Section::factory()->for($this->barKeeper, 'moderator')->for($this->bar, 'parent')->create(['weight' => 5]);

        $page()->assertSee('name="weight" id="new-section-weight" min="0" step="1" inputmode="numeric" value="30"', false);
    }

    #[Test]
    public function creating_saves_every_field_and_opens_the_new_section(): void
    {
        $response = $this->createSection($this->barKeeper, ['allow_user_topics' => 1, 'moderator' => 'member', 'weight' => 7]);

        $created = Section::where('title', 'The cellar')->sole();
        $response->assertSessionHasNoErrors()->assertRedirect(route('section.show', $created));
        $this->assertSame($this->bar->id, $created->parent_id);
        $this->assertSame('Home brewing and **barrels**', $created->intro);
        $this->assertTrue((bool) $created->allow_user_topics);
        $this->assertSame($this->member->id, $created->user_id);
        $this->assertSame(7, $created->weight);
    }

    #[Test]
    public function members_can_start_topics_is_off_unless_switched_on(): void
    {
        $this->createSection($this->barKeeper, ['allow_user_topics' => 0])->assertSessionHasNoErrors();

        $this->assertFalse((bool) Section::where('title', 'The cellar')->sole()->allow_user_topics);
    }

    #[Test]
    public function the_intro_is_optional(): void
    {
        $this->createSection($this->barKeeper, ['intro' => null])->assertSessionHasNoErrors();

        $this->assertNull(Section::where('title', 'The cellar')->sole()->intro);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string, 2: string}>
     */
    public static function badFields(): array
    {
        return [
            'no title' => [['title' => ''], 'title', 'Give the section a title.'],
            'a title too long' => [['title' => str_repeat('a', 256)], 'title', 'Keep the title to 255 characters or fewer.'],
            'no moderator' => [['moderator' => ''], 'moderator', 'Choose who moderates this section.'],
            'nobody by that name' => [['moderator' => 'nobody'], 'moderator', 'Choose an existing member with a verified email address.'],
            'an unverified member' => [['moderator' => 'ghost'], 'moderator', 'Choose an existing member with a verified email address.'],
            'no order' => [['weight' => ''], 'weight', 'Give the section an order: 0 or more.'],
            'a fraction' => [['weight' => '1.5'], 'weight', 'Order must be a whole number.'],
            'below 0' => [['weight' => -1], 'weight', 'Order can\'t be below 0.'],
        ];
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    #[Test]
    #[DataProvider('badFields')]
    public function a_bad_field_is_refused_with_its_reason(array $changes, string $field, string $message): void
    {
        User::factory()->unverified()->create(['username' => 'ghost']);

        $this->from(route('section.show', $this->bar))->createSection($this->barKeeper, $changes)
            ->assertRedirect(route('section.show', $this->bar))
            ->assertSessionHasErrorsIn('sectionCreate', [$field => $message]);

        $this->assertDatabaseMissing('sections', ['parent_id' => $this->bar->id]);
    }

    #[Test]
    public function a_rejected_save_reopens_the_panel_with_what_was_typed(): void
    {
        $this->from(route('section.show', $this->bar))
            ->createSection($this->barKeeper, ['title' => 'The cellar', 'moderator' => 'nobody', 'weight' => 4, 'allow_user_topics' => 1]);

        $this->actingAs($this->barKeeper)->get(route('section.show', $this->bar))
            ->assertSee('<div class="cog-menu" data-test="new-section">', false)
            ->assertSee('<div class="collapse show" id="new-section">', false)
            ->assertSee('value="The cellar"', false)
            ->assertSee('value="nobody"', false)
            ->assertSee('value="4"', false)
            ->assertSee('id="new-section-moderator-error" class="invalid-feedback">Choose an existing member with a verified email address.', false);
    }

    #[Test]
    public function a_missing_parent_is_refused(): void
    {
        $this->createSection($this->barKeeper, ['parent_id' => 99999])
            ->assertSessionHasErrorsIn('sectionCreate', ['parent_id' => 'That section no longer exists.']);
    }

    #[Test]
    public function only_the_parents_moderator_can_create_a_section_in_it(): void
    {
        $this->createSection($this->member)->assertForbidden();
        $this->createSection($this->sysop, ['parent_id' => $this->home->id])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('sections', ['parent_id' => $this->home->id, 'title' => 'The cellar']);
    }

    #[Test]
    public function start_a_new_topic_is_a_full_width_button_above_the_topics(): void
    {
        $this->bar->update(['allow_user_topics' => true]);

        $this->actingAs($this->member)->get(route('section.show', $this->bar))
            ->assertSeeInOrder(['The Bar', 'data-test="new-topic-button"', 'Start new topic', 'data-test="new-topic-form"'], false)
            ->assertSee('class="btn btn-outline-primary btn-add-bar w-100 py-3 mb-4" data-confirm-toggle', false);
    }
}
