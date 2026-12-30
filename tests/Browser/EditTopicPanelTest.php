<?php

/**
 * The edit topic panel on a section page (#704): every input and state of the form.
 * Save changes saves the words and settings; Move and Archive are their own actions below the divider.
 */

use App\Models\Section;
use App\Models\Topic;
use App\Models\User;

use function Pest\Laravel\actingAs;

beforeEach(function () {
    $this->moderator = User::factory()->create(['administrator' => false]);
    $this->home = Section::factory()->for($this->moderator, 'moderator')->home()->create();

    // a section where moderators set the order: nothing is pinned here
    $this->ordered = Section::factory()->for($this->moderator, 'moderator')->for($this->home, 'parent')
        ->create(['title' => 'The Bar', 'allow_user_topics' => false]);

    // a section where members start topics: topics can be pinned
    $this->open = Section::factory()->for($this->moderator, 'moderator')->for($this->home, 'parent')
        ->create(['title' => 'Beer garden', 'allow_user_topics' => true]);

    $this->topic = Topic::factory()->for($this->ordered)->create([
        'title' => 'Friday night',
        'intro' => 'Who is out on Friday?',
        'weight' => 3,
        'readonly' => false,
        'secret' => false,
    ]);
    $this->form = "topicUpdate{$this->topic->id}";

    actingAs($this->moderator);
});

/**
 * Opens a topic's edit panel from its cog, waiting out the tab's fade, and its folded settings if asked.
 */
function openEditTopicPanel(Topic $topic, bool $phone = false, bool $settings = false): mixed
{
    $page = visit('/section/'.$topic->section_id);

    if ($phone) {
        $page = $page->on()->mobile();
    }

    $page = $page->click('#cog-menu-toggle')
        ->click("#topic-{$topic->id}-tab-edit")
        ->assertVisible("#topic-{$topic->id}-edit [data-test=\"topic-edit-panel\"]")
        ->wait(0.3);

    return $settings ? openSettings($page, "topic-{$topic->id}-settings") : $page;
}

test('the panel opens with the topic as it is', function () {
    openEditTopicPanel($this->topic, settings: true)
        ->assertSee('Editing topic: Friday night')
        ->assertValue("#{$this->form}-title", 'Friday night')
        ->assertValue("#{$this->form}-intro", 'Who is out on Friday?')
        ->assertNotChecked("#{$this->form}-readonly")
        ->assertValue("#{$this->form}-weight", '3')
        ->assertVisible('[data-test="anonymous-status"]')
        ->assertSeeIn('[data-test="anonymous-status"]', 'Not anonymous.')
        ->assertMissing("[name=\"{$this->form}[secret]\"]")
        ->assertNoJavaScriptErrors();
});

test('the title, introduction, read only and order are saved together', function () {
    openEditTopicPanel($this->topic, settings: true)
        ->fill("#{$this->form}-title", 'Saturday night')
        ->fill("#{$this->form}-intro", 'Who is out on **Saturday**?')
        ->click("label[for=\"{$this->form}-readonly\"]")
        ->clear("#{$this->form}-weight")
        ->type("#{$this->form}-weight", '12')
        ->click("#topic-{$this->topic->id}-edit-form button[type=submit]")
        ->assertPathIs('/section/'.$this->ordered->id)
        ->assertSee('Saturday night');

    $this->topic->refresh();
    expect($this->topic->title)->toBe('Saturday night')
        ->and($this->topic->intro)->toBe('Who is out on **Saturday**?')
        ->and($this->topic->readonly)->toBe(1)
        ->and($this->topic->weight)->toBe(12)
        ->and($this->topic->section_id)->toBe($this->ordered->id);
});

test('read only can be turned off again', function () {
    $this->topic->update(['readonly' => true]);

    openEditTopicPanel($this->topic, settings: true)
        ->assertChecked("#{$this->form}-readonly")
        ->click("label[for=\"{$this->form}-readonly\"]")
        ->click("#topic-{$this->topic->id}-edit-form button[type=submit]")
        ->assertPathIs('/section/'.$this->ordered->id);

    expect($this->topic->fresh()->readonly)->toBe(0);
});

test('the introduction can be previewed before saving', function () {
    openEditTopicPanel($this->topic)
        ->fill("#{$this->form}-intro", 'A **bold** plan')
        ->click("#{$this->form}-intro-preview-tab")
        ->assertSeeIn("#{$this->form}-intro-preview strong", 'bold')
        ->click("#{$this->form}-intro-write-tab")
        ->assertValue("#{$this->form}-intro", 'A **bold** plan');
});

test('pinned is offered where members start topics, and saving it unpins the others', function () {
    $pinned = Topic::factory()->for($this->open)->create(['sticky' => true]);
    $topic = Topic::factory()->for($this->open)->create(['sticky' => false]);
    $form = "topicUpdate{$topic->id}";

    openEditTopicPanel($topic, settings: true)
        ->assertNotChecked("#{$form}-sticky")
        ->click("label[for=\"{$form}-sticky\"]")
        ->click("#topic-{$topic->id}-edit-form button[type=submit]")
        ->assertPathIs('/section/'.$this->open->id);

    expect($topic->fresh()->sticky)->toBeTruthy()
        ->and($pinned->fresh()->sticky)->toBeFalsy();
});

test('pinned is not offered where moderators set the order', function () {
    openEditTopicPanel($this->topic)
        ->assertPresent("#{$this->form}-readonly")
        ->assertMissing("#{$this->form}-sticky");
});

test('an anonymous topic says so, and saving keeps it anonymous', function () {
    $this->topic->update(['secret' => true]);

    openEditTopicPanel($this->topic, settings: true)
        ->assertSeeIn('[data-test="anonymous-status"]', 'Anonymous.')
        ->assertSeeIn('[data-test="anonymous-status"]', "can't change")
        ->fill("#{$this->form}-title", 'Still anonymous')
        ->click("#topic-{$this->topic->id}-edit-form button[type=submit]")
        ->assertSee('Still anonymous');

    expect($this->topic->fresh()->secret)->toBe(1);
});

test('an empty title reopens the panel with the error and what was typed', function () {
    openEditTopicPanel($this->topic)
        ->clear("#{$this->form}-title")
        ->fill("#{$this->form}-intro", 'Typed but not saved')
        ->click("#topic-{$this->topic->id}-edit-form button[type=submit]")
        ->assertVisible("#{$this->form}-title-error")
        ->assertSeeIn("#{$this->form}-title-error", 'Title is required')
        ->assertValue("#{$this->form}-intro", 'Typed but not saved')
        ->assertAttributeContains("#{$this->form}-title", 'class', 'is-invalid');

    expect($this->topic->fresh()->title)->toBe('Friday night');
});

test('cancel closes the panel and puts back what was there', function () {
    $page = openEditTopicPanel($this->topic, settings: true)
        ->fill("#{$this->form}-title", 'Not wanted')
        ->fill("#{$this->form}-intro", 'Not wanted either')
        ->click("label[for=\"{$this->form}-readonly\"]")
        ->click("#topic-{$this->topic->id}-edit-form [data-edit-cancel]")
        ->wait(0.3)
        ->assertVisible("#topic-{$this->topic->id}-view")
        ->assertMissing("#topic-{$this->topic->id}-edit");

    $page->click("#topic-{$this->topic->id}-tab-edit")
        ->wait(0.5)
        ->assertValue("#{$this->form}-title", 'Friday night')
        ->assertValue("#{$this->form}-intro", 'Who is out on Friday?')
        ->assertNotChecked("#{$this->form}-readonly")
        ->assertMissing("#topic-{$this->topic->id}-settings")
        ->assertAttribute("[data-bs-target=\"#topic-{$this->topic->id}-settings\"]", 'aria-expanded', 'false');

    expect($this->topic->fresh()->title)->toBe('Friday night');
});

test('the settings start folded, even when they are on, and the toggle opens them with the chevron turned', function () {
    $this->topic->update(['readonly' => true]);
    $toggle = "[data-bs-target=\"#topic-{$this->topic->id}-settings\"]";

    $page = openEditTopicPanel($this->topic)
        ->assertSeeIn($toggle, 'Topic settings')
        ->assertMissing("#topic-{$this->topic->id}-settings")
        ->assertAttribute($toggle, 'aria-expanded', 'false')
        ->assertAttributeDoesntContain("{$toggle} svg", 'class', 'rotate-90');

    openSettings($page, "topic-{$this->topic->id}-settings")
        ->assertAttribute($toggle, 'aria-expanded', 'true')
        ->assertAttributeContains("{$toggle} svg", 'class', 'rotate-90')
        ->assertChecked("#{$this->form}-readonly")
        ->assertNoJavaScriptErrors();
});

test('read only is saved with the settings folded away again', function () {
    openEditTopicPanel($this->topic, settings: true)
        ->click("label[for=\"{$this->form}-readonly\"]")
        ->click("[data-bs-target=\"#topic-{$this->topic->id}-settings\"]")
        ->wait(0.4)
        ->assertMissing("#topic-{$this->topic->id}-settings")
        ->click("#topic-{$this->topic->id}-edit-form button[type=submit]")
        ->assertPathIs('/section/'.$this->ordered->id);

    expect($this->topic->fresh()->readonly)->toBe(1);
});

test('an order the server refuses comes back with the settings open and the error showing', function () {
    $page = openEditTopicPanel($this->topic, settings: true);

    // past the browser's own min="0" check, to reach the server's
    $page->script("document.getElementById('{$this->form}-weight').removeAttribute('min')");

    $page->clear("#{$this->form}-weight")
        ->type("#{$this->form}-weight", '-1')
        ->click("#topic-{$this->topic->id}-edit-form button[type=submit]")
        ->assertVisible("#topic-{$this->topic->id}-settings")
        ->assertVisible("#{$this->form}-weight-error")
        ->assertAttribute("[data-bs-target=\"#topic-{$this->topic->id}-settings\"]", 'aria-expanded', 'true');

    expect($this->topic->fresh()->weight)->toBe(3);
});

test('a title error leaves the settings folded, with what was changed in them kept', function () {
    openEditTopicPanel($this->topic, settings: true)
        ->click("label[for=\"{$this->form}-readonly\"]")
        ->clear("#{$this->form}-title")
        ->click("#topic-{$this->topic->id}-edit-form button[type=submit]")
        ->assertVisible("#{$this->form}-title-error")
        ->assertMissing("#topic-{$this->topic->id}-settings")
        ->assertChecked("#{$this->form}-readonly");
});

test('the browser opens folded settings to show its own complaint about the order', function () {
    openEditTopicPanel($this->topic, settings: true)
        ->clear("#{$this->form}-weight")
        ->type("#{$this->form}-weight", '-1')
        ->click("[data-bs-target=\"#topic-{$this->topic->id}-settings\"]")
        ->wait(0.4)
        ->assertMissing("#topic-{$this->topic->id}-settings")
        ->click("#topic-{$this->topic->id}-edit-form button[type=submit]")
        ->assertVisible("#topic-{$this->topic->id}-settings")
        ->assertScript("document.getElementById('{$this->form}-weight').validity.rangeUnderflow", true);
});

test('move puts the topic in the chosen section and says so', function () {
    $move = "topicMove{$this->topic->id}";

    openEditTopicPanel($this->topic)
        ->assertVisible('[data-test="topic-move-form"]')
        ->select("#{$move}-section", (string) $this->open->id)
        ->click('[data-test="topic-move-form"] button[type=submit]')
        ->assertPathIs('/section/'.$this->open->id)
        ->assertSee('Moved Friday night here from The Bar.')
        ->assertSee('Friday night');

    expect($this->topic->fresh()->section_id)->toBe($this->open->id);
});

test('save changes does not move the topic, even after choosing a section to move to', function () {
    $move = "topicMove{$this->topic->id}";

    openEditTopicPanel($this->topic)
        ->select("#{$move}-section", (string) $this->open->id)
        ->fill("#{$this->form}-title", 'Renamed only')
        ->click("#topic-{$this->topic->id}-edit-form button[type=submit]")
        ->assertPathIs('/section/'.$this->ordered->id);

    $this->topic->refresh();
    expect($this->topic->title)->toBe('Renamed only')
        ->and($this->topic->section_id)->toBe($this->ordered->id);
});

test('archive asks first, keep it backs out, and archive topic archives it', function () {
    $id = $this->topic->id;

    $page = openEditTopicPanel($this->topic)
        ->assertMissing("#topic-{$id}-archive")
        ->click("[data-bs-target=\"#topic-{$id}-archive\"][aria-controls]")
        ->wait(0.5)
        ->assertVisible("#topic-{$id}-archive")
        ->assertSeeIn("#topic-{$id}-archive", 'Archive “Friday night”?')
        // only one Archive button while the confirmation is open
        ->assertMissing("[data-bs-target=\"#topic-{$id}-archive\"][aria-controls]")
        ->click("#topic-{$id}-archive button.btn-link")
        ->wait(0.5)
        ->assertMissing("#topic-{$id}-archive")
        ->assertVisible("[data-bs-target=\"#topic-{$id}-archive\"][aria-controls]");

    expect(Topic::find($id))->not->toBeNull();

    $page->click("[data-bs-target=\"#topic-{$id}-archive\"][aria-controls]")
        ->wait(0.5)
        ->click("#topic-{$id}-archive button[type=submit]")
        ->assertDontSee('Server Error');

    expect(Topic::find($id))->toBeNull()
        ->and(Topic::withTrashed()->find($id)->trashed())->toBeTrue();
});

test('on a phone every part of the panel is reachable', function () {
    openEditTopicPanel($this->topic, phone: true, settings: true)
        ->assertVisible("#{$this->form}-title")
        ->assertVisible("#{$this->form}-intro")
        ->assertVisible("[data-bs-target=\"#topic-{$this->topic->id}-settings\"]")
        ->assertVisible("label[for=\"{$this->form}-readonly\"]")
        ->assertVisible("#{$this->form}-weight")
        ->assertVisible("#topic-{$this->topic->id}-edit-form button[type=submit]")
        ->assertVisible('[data-test="topic-move-form"] button[type=submit]')
        ->assertVisible("[data-bs-target=\"#topic-{$this->topic->id}-archive\"][aria-controls]")
        ->assertNoJavaScriptErrors();
});
