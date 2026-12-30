<?php

/**
 * The New topic panel on a section page (#707): every input and state of the form.
 * Who may see the form and its settings is covered by UserTopicCreationTest.
 */

use App\Http\Controllers\Nexus\SectionController;
use App\Models\Section;
use App\Models\Topic;
use App\Models\User;

use function Pest\Laravel\actingAs;

beforeEach(function () {
    $this->moderator = User::factory()->create();

    $this->home = Section::factory()->for($this->moderator, 'moderator')->home()->create();

    // a section where moderators set the order: nothing is pinned here
    $this->ordered = Section::factory()
        ->for($this->moderator, 'moderator')
        ->for($this->home, 'parent')
        ->create(['allow_user_topics' => false]);

    // a section where members start topics: topics can be pinned
    $this->open = Section::factory()
        ->for($this->moderator, 'moderator')
        ->for($this->home, 'parent')
        ->create(['allow_user_topics' => true]);

    actingAs($this->moderator);
});

/**
 * Visits the section page with the New topic panel open. It waits out Bootstrap's opening animation,
 * because a collapse ignores clicks (such as Close or Cancel) while it is still moving.
 */
function openNewTopicPanel(Section $section, bool $phone = false): mixed
{
    $page = visit(action([SectionController::class, 'show'], ['section' => $section]));

    if ($phone) {
        $page = $page->on()->mobile();
    }

    return $page->click('[data-test="new-topic-button"]')->assertVisible('#new-topic-title')->wait(0.5);
}

const SETTINGS_TOGGLE = '[data-bs-target="#new-topic-settings"]';

test('the panel starts closed and the full-width button opens it in its place with the title focused', function () {
    visit(action([SectionController::class, 'show'], ['section' => $this->ordered]))
        ->assertMissing('[data-test="new-topic-form"]')
        ->assertAttribute('[data-test="new-topic-button"]', 'aria-expanded', 'false')
        ->click('[data-test="new-topic-button"]')
        ->assertVisible('[data-test="new-topic-form"]')
        ->assertSeeIn('[data-test="new-topic-form"]', 'New topic in '.$this->ordered->title)
        ->assertAttribute('[data-test="new-topic-button"]', 'aria-expanded', 'true')
        ->assertMissing('[data-test="new-topic-button"]')
        ->assertFocused('#new-topic-title')
        ->assertNoJavaScriptErrors();
});

test('the close button closes the panel and brings the button back', function () {
    openNewTopicPanel($this->ordered)
        ->click('#new-topic .btn-close')
        ->assertMissing('[data-test="new-topic-form"]')
        ->assertVisible('[data-test="new-topic-button"]');
});

test('cancel closes the panel and clears what was typed', function () {
    openNewTopicPanel($this->ordered)
        ->fill('#new-topic-title', 'Not wanted')
        ->click('#new-topic button:has-text("Cancel")')
        ->assertMissing('[data-test="new-topic-form"]')
        ->click('[data-test="new-topic-button"]')
        ->wait(0.5)
        ->assertValue('#new-topic-title', '');
});

test('topic settings start folded and open with the chevron turned', function () {
    openNewTopicPanel($this->ordered)
        ->assertMissing('#new-topic-settings')
        ->assertAttribute(SETTINGS_TOGGLE, 'aria-expanded', 'false')
        ->click(SETTINGS_TOGGLE)
        ->assertVisible('#new-topic-settings')
        ->assertAttribute(SETTINGS_TOGGLE, 'aria-expanded', 'true')
        ->assertAttributeContains(SETTINGS_TOGGLE.' svg', 'class', 'rotate-90')
        ->assertNotChecked('#new-topic-readonly')
        ->assertNotChecked('#new-topic-secret')
        ->assertValue('#new-topic-weight', '0')
        ->assertSee('Lower numbers sit higher in the list.')
        ->wait(0.5)
        ->click(SETTINGS_TOGGLE)
        ->assertMissing('#new-topic-settings');
});

test('pinned is offered where members start topics, and not where moderators set the order', function () {
    openNewTopicPanel($this->open)
        ->click(SETTINGS_TOGGLE)
        ->assertVisible('#new-topic-sticky')
        ->assertNotChecked('#new-topic-sticky')
        ->assertSee('Keep this topic at the top of the section.');

    openNewTopicPanel($this->ordered)
        ->click(SETTINGS_TOGGLE)
        ->assertVisible('#new-topic-readonly')
        ->assertMissing('#new-topic-sticky');
});

test('previewing nothing says so', function () {
    openNewTopicPanel($this->ordered)
        ->click('#new-topic-intro-preview-tab')
        ->assertSeeIn('#new-topic-intro-preview', 'Nothing to preview yet.');
});

test('the introduction previews as formatted and comes back unchanged to write', function () {
    openNewTopicPanel($this->ordered)
        ->type('intro', 'Pints worth **the walk**')
        ->click('#new-topic-intro-preview-tab')
        ->assertPresent('#new-topic-intro-preview strong')
        ->assertSeeIn('#new-topic-intro-preview strong', 'the walk')
        ->assertAttribute('#new-topic-intro-preview-tab', 'aria-selected', 'true')
        ->click('#new-topic-intro-write-tab')
        ->assertVisible('#new-topic-intro')
        ->assertValue('intro', 'Pints worth **the walk**');
});

test('a topic can be started from the preview tab', function () {
    openNewTopicPanel($this->ordered)
        ->type('title', 'Started From Preview')
        ->type('intro', 'Written, then previewed')
        ->click('#new-topic-intro-preview-tab')
        ->assertVisible('#new-topic-intro-preview')
        ->press('Start topic')
        ->assertSee('Started From Preview');

    expect(Topic::where('title', 'Started From Preview')->firstOrFail()->intro)->toBe('Written, then previewed');
});

test('formatting help opens in a popover on desktop, and still does after a preview', function () {
    openNewTopicPanel($this->ordered)
        ->click('#new-topic-intro-hint [data-bs-toggle="popover"]')
        ->assertVisible('.popover')
        ->assertSeeIn('.popover', 'Spoilers')
        // it closes when it loses focus; tab away rather than click, as the popover can cover the title field
        ->keys('#new-topic-intro-hint [data-bs-toggle="popover"]', 'Tab')
        ->assertMissing('.popover')
        ->type('intro', 'Some **bold** text')
        ->click('#new-topic-intro-preview-tab')
        ->click('#new-topic-intro-write-tab')
        ->click('#new-topic-intro-hint [data-bs-toggle="popover"]')
        ->assertVisible('.popover');
});

test('formatting help folds out below the field on a phone', function () {
    openNewTopicPanel($this->ordered, phone: true)
        ->assertMissing('#new-topic-intro-hint [data-bs-toggle="popover"]')
        ->assertMissing('#new-topic-intro-help')
        ->click('#new-topic-intro-hint [data-bs-toggle="collapse"]')
        ->assertVisible('#new-topic-intro-help')
        ->assertSeeIn('#new-topic-intro-help', 'Spoilers');
});

test('a missing title comes back with the panel open, the error beside it, and the intro kept', function () {
    openNewTopicPanel($this->ordered)
        ->type('intro', 'An intro without a title')
        ->press('Start topic')
        ->assertVisible('[data-test="new-topic-form"]')
        ->assertVisible('#new-topic-title.is-invalid')
        ->assertSeeIn('#new-topic-title-error', 'Give the topic a title: the subject to be discussed.')
        ->assertValue('intro', 'An intro without a title')
        ->assertMissing('#new-topic-intro.is-invalid');

    expect(Topic::where('intro', 'An intro without a title')->exists())->toBeFalse();
});

test('a missing introduction comes back with the error beside it and the title kept', function () {
    openNewTopicPanel($this->ordered)
        ->type('title', 'A title without an intro')
        ->press('Start topic')
        ->assertDontSee('Server Error')
        ->assertVisible('#new-topic-intro.is-invalid')
        ->assertSeeIn('#new-topic-intro-error', 'Write a short introduction to say what the topic is about.')
        ->assertValue('title', 'A title without an intro')
        ->assertMissing('#new-topic-title.is-invalid');
});

test('settings chosen before a title error come back as they were, folded away', function () {
    openNewTopicPanel($this->ordered)
        ->type('intro', 'Settings then a missing title')
        ->click(SETTINGS_TOGGLE)
        ->click('label[for="new-topic-readonly"]')
        ->click('label[for="new-topic-secret"]')
        ->clear('weight')
        ->type('weight', '7')
        ->press('Start topic')
        ->assertVisible('#new-topic-title.is-invalid')
        ->assertMissing('#new-topic-settings')
        ->assertAttribute(SETTINGS_TOGGLE, 'aria-expanded', 'false')
        ->assertChecked('#new-topic-readonly')
        ->assertChecked('#new-topic-secret')
        ->assertValue('#new-topic-weight', '7');
});

test('an order the server refuses comes back with the settings open and the error showing', function () {
    $page = openNewTopicPanel($this->ordered)
        ->type('title', 'Negative Order')
        ->type('intro', 'Should not be created')
        ->click(SETTINGS_TOGGLE)
        ->wait(0.4);

    // past the browser's own min="0" check, to reach the server's
    $page->script("document.getElementById('new-topic-weight').removeAttribute('min')");

    $page->clear('weight')
        ->type('weight', '-1')
        ->press('Start topic')
        ->assertVisible('#new-topic-settings')
        ->assertAttribute(SETTINGS_TOGGLE, 'aria-expanded', 'true')
        ->assertVisible('#new-topic-weight-error');

    expect(Topic::where('title', 'Negative Order')->exists())->toBeFalse();
});

test('cancel folds the settings and puts them back', function () {
    openNewTopicPanel($this->ordered)
        ->click(SETTINGS_TOGGLE)
        ->wait(0.4)
        ->click('label[for="new-topic-readonly"]')
        ->click('#new-topic button:has-text("Cancel")')
        ->wait(0.5)
        ->click('[data-test="new-topic-button"]')
        ->wait(0.5)
        ->assertMissing('#new-topic-settings')
        ->assertAttribute(SETTINGS_TOGGLE, 'aria-expanded', 'false')
        ->assertNotChecked('#new-topic-readonly');
});

test('the browser refuses an order below 0', function () {
    openNewTopicPanel($this->ordered)
        ->type('title', 'Negative Order')
        ->type('intro', 'Should not be created')
        ->click(SETTINGS_TOGGLE)
        ->clear('weight')
        ->type('weight', '-1')
        ->press('Start topic')
        ->assertVisible('[data-test="new-topic-form"]')
        ->assertScript("document.getElementById('new-topic-weight').validity.rangeUnderflow", true);

    expect(Topic::where('title', 'Negative Order')->exists())->toBeFalse();
});

test('a topic with no settings chosen starts open, named and unpinned', function () {
    openNewTopicPanel($this->open)
        ->type('title', 'Plain Topic')
        ->type('intro', 'Nothing special')
        ->press('Start topic')
        ->assertSee('Plain Topic');

    $topic = Topic::where('title', 'Plain Topic')->firstOrFail();
    expect($topic->readonly)->toBe(0)
        ->and($topic->secret)->toBe(0)
        ->and($topic->sticky)->toBeFalse()
        ->and($topic->weight)->toBe(0);
});

test('every setting is saved: read only, pinned, anonymous and order', function () {
    $previouslyPinned = Topic::factory()->for($this->open)->create(['sticky' => true, 'title' => 'Previously Pinned']);

    openNewTopicPanel($this->open)
        ->type('title', 'All Settings')
        ->type('intro', 'Every switch on')
        ->click(SETTINGS_TOGGLE)
        ->click('label[for="new-topic-readonly"]')
        ->click('label[for="new-topic-sticky"]')
        ->click('label[for="new-topic-secret"]')
        ->assertChecked('#new-topic-readonly')
        ->assertChecked('#new-topic-sticky')
        ->assertChecked('#new-topic-secret')
        ->clear('weight')
        ->type('weight', '49')
        ->press('Start topic')
        ->assertSee('All Settings')
        ->assertCount('[data-test="pinned-icon"]', 1);

    $topic = Topic::where('title', 'All Settings')->firstOrFail();
    expect($topic->readonly)->toBe(1)
        ->and($topic->secret)->toBe(1)
        ->and($topic->sticky)->toBeTrue()
        ->and($topic->weight)->toBe(49)
        ->and($previouslyPinned->fresh()->sticky)->toBeFalse();
});

test('switches can be turned off again before starting the topic', function () {
    openNewTopicPanel($this->open)
        ->type('title', 'Changed My Mind')
        ->type('intro', 'On, then off')
        ->click(SETTINGS_TOGGLE)
        ->click('label[for="new-topic-readonly"]')
        ->click('label[for="new-topic-sticky"]')
        ->click('label[for="new-topic-secret"]')
        ->click('label[for="new-topic-readonly"]')
        ->click('label[for="new-topic-sticky"]')
        ->click('label[for="new-topic-secret"]')
        ->assertNotChecked('#new-topic-readonly')
        ->assertNotChecked('#new-topic-sticky')
        ->assertNotChecked('#new-topic-secret')
        ->press('Start topic')
        ->assertSee('Changed My Mind');

    $topic = Topic::where('title', 'Changed My Mind')->firstOrFail();
    expect($topic->readonly)->toBe(0)
        ->and($topic->secret)->toBe(0)
        ->and($topic->sticky)->toBeFalse();
});

test('on a phone the settings toggle is easy to tap and opens the settings', function () {
    openNewTopicPanel($this->ordered, phone: true)
        ->assertVisible(SETTINGS_TOGGLE)
        ->assertScript("document.querySelector('[data-bs-target=\"#new-topic-settings\"]').getBoundingClientRect().height >= 44", true)
        ->click(SETTINGS_TOGGLE)
        ->assertVisible('#new-topic-readonly')
        ->assertVisible('#new-topic-weight')
        ->assertNoJavaScriptErrors();
});
