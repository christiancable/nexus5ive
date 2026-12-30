<?php

/**
 * The section editor (#709): one panel, the same from a section's own heading and from its row in the
 * parent section. Every input and state of the form.
 */

use App\Models\Section;
use App\Models\User;

use function Pest\Laravel\actingAs;

beforeEach(function () {
    $this->moderator = User::factory()->create(['administrator' => false, 'username' => 'sysop']);
    $this->home = Section::factory()->for($this->moderator, 'moderator')->home()->create(['title' => 'Welcome']);
    $this->bar = Section::factory()->for($this->moderator, 'moderator')->for($this->home, 'parent')
        ->create(['title' => 'The Bar', 'intro' => 'Drinks and nights out', 'weight' => 2, 'allow_user_topics' => false]);
    $this->garden = Section::factory()->for($this->moderator, 'moderator')->for($this->home, 'parent')
        ->create(['title' => 'Beer garden', 'weight' => 5]);
    $this->form = "section{$this->bar->id}";

    actingAs($this->moderator);
});

/**
 * Opens a section's editor from its row in the parent section, or from its own heading, and its folded settings if asked.
 */
function openSectionPanel(Section $section, bool $fromHeading = false, bool $phone = false, bool $settings = false): mixed
{
    $tabs = $fromHeading ? "section-heading-{$section->id}" : "section-{$section->id}";
    $page = visit('/section/'.($fromHeading ? $section->id : $section->parent_id));

    if ($phone) {
        $page = $page->on()->mobile();
    }

    $page = $page->click('#cog-menu-toggle')
        ->click("#{$tabs}-tab-edit")
        ->assertVisible("#{$tabs}-edit [data-test=\"section-edit-panel\"]")
        ->wait(0.3);

    return $settings ? openSettings($page, "{$tabs}-settings") : $page;
}

test('the row opens the panel with the section as it is', function () {
    openSectionPanel($this->bar, settings: true)
        ->assertSee('Editing section: The Bar')
        ->assertValue("#{$this->form}-title", 'The Bar')
        ->assertValue("#{$this->form}-intro", 'Drinks and nights out')
        ->assertNotChecked("#{$this->form}-allow_user_topics")
        ->assertValue("#{$this->form}-moderator", 'sysop')
        ->assertValue("#{$this->form}-weight", '2')
        ->assertVisible('#section-'.$this->bar->id.'-edit [data-test="section-move-form"]')
        ->assertNoJavaScriptErrors();
});

test('the heading opens the same panel', function () {
    openSectionPanel($this->bar, fromHeading: true, settings: true)
        ->assertSee('Editing section: The Bar')
        ->assertValue("#{$this->form}-title", 'The Bar')
        ->assertPresent("#{$this->form}-allow_user_topics")
        ->assertValue("#{$this->form}-moderator", 'sysop')
        ->assertValue("#{$this->form}-weight", '2')
        ->assertVisible('[data-test="section-move-form"]')
        ->assertNoJavaScriptErrors();
});

test('every setting is saved together', function () {
    $lou = User::factory()->create(['username' => 'lou']);

    openSectionPanel($this->bar, settings: true)
        ->fill("#{$this->form}-title", 'The Snug')
        ->fill("#{$this->form}-intro", 'Quieter **now**')
        ->click("label[for=\"{$this->form}-allow_user_topics\"]")
        ->fill("#{$this->form}-moderator", 'lou')
        ->clear("#{$this->form}-weight")
        ->type("#{$this->form}-weight", '9')
        ->click("#section-{$this->bar->id}-edit-form button[type=submit]")
        ->assertPathIs('/section/'.$this->bar->id)
        ->assertSee('The Snug');

    $this->bar->refresh();
    expect($this->bar->title)->toBe('The Snug')
        ->and($this->bar->intro)->toBe('Quieter **now**')
        ->and($this->bar->allow_user_topics)->toBeTrue()
        ->and($this->bar->user_id)->toBe($lou->id)
        ->and($this->bar->weight)->toBe(9)
        ->and($this->bar->parent_id)->toBe($this->home->id);
});

test('members can start topics can be turned off again', function () {
    $this->bar->update(['allow_user_topics' => true]);

    openSectionPanel($this->bar, fromHeading: true, settings: true)
        ->assertChecked("#{$this->form}-allow_user_topics")
        ->click("label[for=\"{$this->form}-allow_user_topics\"]")
        ->click("#section-heading-{$this->bar->id}-edit-form button[type=submit]")
        ->assertPathIs('/section/'.$this->bar->id);

    expect($this->bar->fresh()->allow_user_topics)->toBeFalse();
});

test('the introduction can be previewed before saving', function () {
    openSectionPanel($this->bar)
        ->fill("#{$this->form}-intro", 'A **bold** plan')
        ->click("#{$this->form}-intro-preview-tab")
        ->assertSeeIn("#{$this->form}-intro-preview strong", 'bold')
        ->click("#{$this->form}-intro-write-tab")
        ->assertValue("#{$this->form}-intro", 'A **bold** plan');
});

test('an unknown moderator reopens the panel with the error and what was typed', function () {
    openSectionPanel($this->bar, settings: true)
        ->fill("#{$this->form}-title", 'Typed title')
        ->fill("#{$this->form}-moderator", 'nobody')
        ->click("#section-{$this->bar->id}-edit-form button[type=submit]")
        ->assertVisible("#{$this->form}-moderator-error")
        ->assertSeeIn("#{$this->form}-moderator-error", 'Choose an existing member with a verified email address.')
        ->assertValue("#{$this->form}-moderator", 'nobody')
        ->assertValue("#{$this->form}-title", 'Typed title')
        ->assertAttributeContains("#{$this->form}-moderator", 'class', 'is-invalid')
        ->assertVisible("#section-{$this->bar->id}-settings")
        ->assertAttribute("[data-bs-target=\"#section-{$this->bar->id}-settings\"]", 'aria-expanded', 'true');

    expect($this->bar->fresh()->title)->toBe('The Bar')
        ->and($this->bar->fresh()->user_id)->toBe($this->moderator->id);
});

test('an empty title reopens the panel with the error', function () {
    openSectionPanel($this->bar)
        ->clear("#{$this->form}-title")
        ->click("#section-{$this->bar->id}-edit-form button[type=submit]")
        ->assertVisible("#{$this->form}-title-error")
        ->assertSeeIn("#{$this->form}-title-error", 'Give the section a title.')
        ->assertMissing("#section-{$this->bar->id}-settings");
});

test('the settings start folded, even when they are on, and the toggle opens them with the chevron turned', function () {
    $this->bar->update(['allow_user_topics' => true]);
    $toggle = "[data-bs-target=\"#section-{$this->bar->id}-settings\"]";

    $page = openSectionPanel($this->bar)
        ->assertSeeIn($toggle, 'Section settings')
        ->assertMissing("#section-{$this->bar->id}-settings")
        ->assertAttribute($toggle, 'aria-expanded', 'false');

    openSettings($page, "section-{$this->bar->id}-settings")
        ->assertAttribute($toggle, 'aria-expanded', 'true')
        ->assertAttributeContains("{$toggle} svg", 'class', 'rotate-90')
        ->assertChecked("#{$this->form}-allow_user_topics")
        ->assertNoJavaScriptErrors();
});

test('the browser opens folded settings to say a moderator is needed', function () {
    openSectionPanel($this->bar, settings: true)
        ->clear("#{$this->form}-moderator")
        ->click("[data-bs-target=\"#section-{$this->bar->id}-settings\"]")
        ->wait(0.4)
        ->assertMissing("#section-{$this->bar->id}-settings")
        ->click("#section-{$this->bar->id}-edit-form button[type=submit]")
        ->assertVisible("#section-{$this->bar->id}-settings")
        ->assertScript("document.getElementById('{$this->form}-moderator').validity.valueMissing", true);

    expect($this->bar->fresh()->user_id)->toBe($this->moderator->id);
});

test('cancel closes the panel and puts back what was there', function () {
    $page = openSectionPanel($this->bar, settings: true)
        ->fill("#{$this->form}-title", 'Not wanted')
        ->fill("#{$this->form}-intro", 'Not wanted either')
        ->click("label[for=\"{$this->form}-allow_user_topics\"]")
        ->click("#section-{$this->bar->id}-edit-form [data-edit-cancel]")
        ->wait(0.3)
        ->assertVisible("#section-{$this->bar->id}-view")
        ->assertMissing("#section-{$this->bar->id}-edit");

    $page->click("#section-{$this->bar->id}-tab-edit")
        ->wait(0.5)
        ->assertValue("#{$this->form}-title", 'The Bar')
        ->assertValue("#{$this->form}-intro", 'Drinks and nights out')
        ->assertNotChecked("#{$this->form}-allow_user_topics")
        ->assertMissing("#section-{$this->bar->id}-settings");

    expect($this->bar->fresh()->title)->toBe('The Bar');
});

test('move puts the section inside the chosen one and says so', function () {
    openSectionPanel($this->bar)
        ->select("#sectionMove{$this->bar->id}-parent", (string) $this->garden->id)
        ->click("#section-{$this->bar->id}-edit [data-test=\"section-move-form\"] button[type=submit]")
        ->assertPathIs('/section/'.$this->garden->id)
        ->assertSee('Moved The Bar here from Welcome.');

    expect($this->bar->fresh()->parent_id)->toBe($this->garden->id);
});

test('archive asks first, keep it backs out, and archive section archives it', function () {
    $id = $this->bar->id;
    $toggle = "[data-bs-target=\"#section-{$id}-archive\"][aria-controls]";

    $page = openSectionPanel($this->bar)
        ->assertMissing("#section-{$id}-archive")
        ->click($toggle)
        ->wait(0.5)
        ->assertVisible("#section-{$id}-archive")
        ->assertSeeIn("#section-{$id}-archive", 'Archive “The Bar”?')
        ->assertSeeIn("#section-{$id}-archive", 'It disappears from Welcome.')
        ->assertMissing($toggle)
        ->click("#section-{$id}-archive button.btn-link")
        ->wait(0.5)
        ->assertMissing("#section-{$id}-archive")
        ->assertVisible($toggle);

    expect(Section::find($id))->not->toBeNull();

    $page->click($toggle)
        ->wait(0.5)
        ->click("#section-{$id}-archive button[type=submit]")
        ->assertPathIs('/section/'.$this->home->id);

    expect(Section::find($id))->toBeNull()
        ->and(Section::withTrashed()->find($id)->trashed())->toBeTrue();
});

test('the home section panel has no order, move or archive', function () {
    $form = "section{$this->home->id}";

    openSectionPanel($this->home, fromHeading: true, settings: true)
        ->assertValue("#{$form}-title", 'Welcome')
        ->assertVisible("label[for=\"{$form}-allow_user_topics\"]")
        ->assertMissing("#{$form}-weight")
        ->assertMissing("#{$form}-moderator")
        ->assertMissing("#sectionMove{$this->home->id}-parent")
        ->assertMissing("#section-heading-{$this->home->id}-archive")
        ->assertNoJavaScriptErrors();
});

test('a section\'s own moderator gets only the switch, folded away like the rest', function () {
    $own = User::factory()->create(['administrator' => false, 'username' => 'lou']);
    $this->bar->update(['user_id' => $own->id]);
    actingAs($own);

    $page = openSectionPanel($this->bar, fromHeading: true)
        ->assertMissing("#section-heading-{$this->bar->id}-settings");

    openSettings($page, "section-heading-{$this->bar->id}-settings")
        ->assertVisible("label[for=\"{$this->form}-allow_user_topics\"]")
        ->assertMissing("#{$this->form}-moderator")
        ->assertMissing("#{$this->form}-weight")
        ->click("label[for=\"{$this->form}-allow_user_topics\"]")
        ->click("#section-heading-{$this->bar->id}-edit-form button[type=submit]")
        ->assertPathIs('/section/'.$this->bar->id);

    expect($this->bar->fresh()->allow_user_topics)->toBeTrue();
});

test('on a phone every part of the panel is reachable', function () {
    openSectionPanel($this->bar, phone: true, settings: true)
        ->assertVisible("#{$this->form}-title")
        ->assertVisible("#{$this->form}-intro")
        ->assertVisible("[data-bs-target=\"#section-{$this->bar->id}-settings\"]")
        ->assertVisible("label[for=\"{$this->form}-allow_user_topics\"]")
        ->assertVisible("#{$this->form}-moderator")
        ->assertVisible("#{$this->form}-weight")
        ->assertVisible("#section-{$this->bar->id}-edit-form button[type=submit]")
        ->assertVisible("#section-{$this->bar->id}-edit [data-test=\"section-move-form\"] button[type=submit]")
        ->assertVisible("[data-bs-target=\"#section-{$this->bar->id}-archive\"][aria-controls]")
        ->assertNoJavaScriptErrors();
});
