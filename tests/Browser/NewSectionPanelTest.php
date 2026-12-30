<?php

/**
 * Adding a section (#708): "Add new section", between the topics and the sections and shown with the Edit
 * switch on, opens the section editor's fields for a new section. Every input and state of the form.
 */

use App\Models\Section;
use App\Models\User;

use function Pest\Laravel\actingAs;

beforeEach(function () {
    $this->moderator = User::factory()->create(['administrator' => false, 'username' => 'sysop']);
    $this->home = Section::factory()->for($this->moderator, 'moderator')->home()->create(['title' => 'Welcome']);
    $this->bar = Section::factory()->for($this->moderator, 'moderator')->for($this->home, 'parent')
        ->create(['title' => 'The Bar', 'weight' => 0]);
    $this->garden = Section::factory()->for($this->moderator, 'moderator')->for($this->bar, 'parent')
        ->create(['title' => 'Beer garden', 'weight' => 20]);

    actingAs($this->moderator);
});

const NEW_SECTION_BUTTON = '[data-test="new-section-button"]';

const NEW_SECTION_SETTINGS = '[data-bs-target="#new-section-settings"]';

/**
 * Switches Edit on in The Bar and opens the New section panel, and its folded settings if asked.
 */
function openNewSectionPanel(Section $section, bool $phone = false, bool $settings = false): mixed
{
    $page = visit('/section/'.$section->id);

    if ($phone) {
        $page = $page->on()->mobile();
    }

    $page = $page->click('#cog-menu-toggle')
        ->click(NEW_SECTION_BUTTON)
        ->assertVisible('[data-test="new-section-form"]')
        ->wait(0.5);

    return $settings ? openSettings($page, 'new-section-settings') : $page;
}

test('add a section here only shows with the edit switch on', function () {
    visit('/section/'.$this->bar->id)
        ->assertMissing(NEW_SECTION_BUTTON)
        ->click('#cog-menu-toggle')
        ->assertVisible(NEW_SECTION_BUTTON)
        ->assertSeeIn(NEW_SECTION_BUTTON, 'Add new section')
        ->click('#cog-menu-toggle')
        ->assertMissing(NEW_SECTION_BUTTON)
        ->assertNoJavaScriptErrors();
});

test('the button opens the panel in its place with the title focused and the fields filled in', function () {
    $page = openNewSectionPanel($this->bar)
        ->assertMissing(NEW_SECTION_BUTTON)
        ->assertSee('New section in The Bar')
        ->assertFocused('#new-section-title');

    openSettings($page, 'new-section-settings')
        ->assertValue('#new-section-title', '')
        ->assertNotChecked('#new-section-allow_user_topics')
        ->assertValue('#new-section-moderator', 'sysop')
        ->assertValue('#new-section-weight', '30')
        ->assertNoJavaScriptErrors();
});

test('every field is saved and the new section opens', function () {
    $lou = User::factory()->create(['username' => 'lou']);

    openNewSectionPanel($this->bar, settings: true)
        ->fill('#new-section-title', 'The cellar')
        ->fill('#new-section-intro', 'Home **brewing**')
        ->click('label[for="new-section-allow_user_topics"]')
        ->fill('#new-section-moderator', 'lou')
        ->clear('#new-section-weight')
        ->type('#new-section-weight', '5')
        ->click('[data-test="new-section-form"] button[type=submit]')
        ->assertSee('The cellar')
        ->assertSee('brewing');

    $cellar = Section::where('title', 'The cellar')->sole();
    expect($cellar->parent_id)->toBe($this->bar->id)
        ->and($cellar->intro)->toBe('Home **brewing**')
        ->and($cellar->allow_user_topics)->toBeTrue()
        ->and($cellar->user_id)->toBe($lou->id)
        ->and($cellar->weight)->toBe(5);
});

test('the introduction can be previewed', function () {
    openNewSectionPanel($this->bar)
        ->fill('#new-section-intro', 'A **bold** plan')
        ->click('#new-section-intro-preview-tab')
        ->assertSeeIn('#new-section-intro-preview strong', 'bold')
        ->click('#new-section-intro-write-tab')
        ->assertValue('#new-section-intro', 'A **bold** plan');
});

test('an unknown moderator reopens the panel with the error and what was typed', function () {
    openNewSectionPanel($this->bar, settings: true)
        ->fill('#new-section-title', 'The cellar')
        ->fill('#new-section-moderator', 'nobody')
        ->click('[data-test="new-section-form"] button[type=submit]')
        ->assertVisible('#new-section-moderator-error')
        ->assertSeeIn('#new-section-moderator-error', 'Choose an existing member with a verified email address.')
        ->assertValue('#new-section-moderator', 'nobody')
        ->assertValue('#new-section-title', 'The cellar')
        ->assertVisible('#new-section-settings')
        ->assertAttribute(NEW_SECTION_SETTINGS, 'aria-expanded', 'true')
        ->assertMissing(NEW_SECTION_BUTTON);

    expect(Section::where('title', 'The cellar')->exists())->toBeFalse();
});

test('an empty title reopens the panel with the error', function () {
    openNewSectionPanel($this->bar)
        ->click('[data-test="new-section-form"] button[type=submit]')
        ->assertVisible('#new-section-title-error')
        ->assertSeeIn('#new-section-title-error', 'Give the section a title.')
        ->assertMissing('#new-section-settings');
});

test('the settings start folded and the toggle opens them with the chevron turned', function () {
    $page = openNewSectionPanel($this->bar)
        ->assertSeeIn(NEW_SECTION_SETTINGS, 'Section settings')
        ->assertMissing('#new-section-settings')
        ->assertAttribute(NEW_SECTION_SETTINGS, 'aria-expanded', 'false');

    openSettings($page, 'new-section-settings')
        ->assertAttribute(NEW_SECTION_SETTINGS, 'aria-expanded', 'true')
        ->assertAttributeContains(NEW_SECTION_SETTINGS.' svg', 'class', 'rotate-90')
        ->assertNoJavaScriptErrors();
});

test('a section created with the settings folded gets their defaults', function () {
    openNewSectionPanel($this->bar)
        ->fill('#new-section-title', 'The cellar')
        ->click('[data-test="new-section-form"] button[type=submit]')
        ->assertSee('The cellar');

    $cellar = Section::where('title', 'The cellar')->sole();
    expect($cellar->allow_user_topics)->toBeFalse()
        ->and($cellar->user_id)->toBe($this->moderator->id)
        ->and($cellar->weight)->toBe(30);
});

test('cancel closes the panel, clears it and brings the button back', function () {
    openNewSectionPanel($this->bar)
        ->fill('#new-section-title', 'Not wanted')
        ->fill('#new-section-intro', 'Not wanted either')
        ->click('#new-section button:has-text("Cancel")')
        ->wait(0.5)
        ->assertMissing('[data-test="new-section-form"]')
        ->assertVisible(NEW_SECTION_BUTTON)
        ->click(NEW_SECTION_BUTTON)
        ->wait(0.5)
        ->assertValue('#new-section-title', '')
        ->assertValue('#new-section-intro', '')
        ->assertMissing('#new-section-settings');
});

test('cancel folds the settings and puts them back', function () {
    openNewSectionPanel($this->bar, settings: true)
        ->click('label[for="new-section-allow_user_topics"]')
        ->click('#new-section button:has-text("Cancel")')
        ->wait(0.5)
        ->click(NEW_SECTION_BUTTON)
        ->wait(0.5)
        ->assertMissing('#new-section-settings')
        ->assertAttribute(NEW_SECTION_SETTINGS, 'aria-expanded', 'false')
        ->assertNotChecked('#new-section-allow_user_topics');
});

test('the close button closes the panel', function () {
    openNewSectionPanel($this->bar)
        ->click('#new-section .btn-close')
        ->wait(0.5)
        ->assertMissing('[data-test="new-section-form"]')
        ->assertVisible(NEW_SECTION_BUTTON);
});

test('on a phone every part of the panel is reachable', function () {
    openNewSectionPanel($this->bar, phone: true, settings: true)
        ->assertVisible('#new-section-title')
        ->assertVisible('#new-section-intro')
        ->assertVisible(NEW_SECTION_SETTINGS)
        ->assertVisible('label[for="new-section-allow_user_topics"]')
        ->assertVisible('#new-section-moderator')
        ->assertVisible('#new-section-weight')
        ->assertVisible('[data-test="new-section-form"] button[type=submit]')
        ->assertNoJavaScriptErrors();
});
