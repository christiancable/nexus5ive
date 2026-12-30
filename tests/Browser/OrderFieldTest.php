<?php

/**
 * The Order field on the topic and sub section edit forms (#706): it used to be a 0 to 10 list, so a record
 * ordered above 10 showed as 0, and saving any other change reset it to 0.
 */

use App\Models\Section;
use App\Models\Topic;
use App\Models\User;

use function Pest\Laravel\actingAs;

beforeEach(function () {
    $this->moderator = User::factory()->create(['administrator' => false]);
    $this->section = Section::factory()->home()->create(['user_id' => $this->moderator->id]);

    actingAs($this->moderator);
});

/**
 * Opens one record's edit form on the section page, such as "topic-12" or "section-3", with its settings
 * (where Order is) unfolded.
 */
function openRecordEditForm(Section $page, string $record): mixed
{
    $page = visit('/section/'.$page->id)
        ->click('#cog-menu-toggle')
        ->click("#{$record}-tab-edit")
        ->assertVisible("#{$record}-edit")
        ->wait(0.3);

    return openSettings($page, "{$record}-settings");
}

test('renaming a topic ordered above 10 keeps its order', function () {
    $topic = Topic::factory()->create(['section_id' => $this->section->id, 'weight' => 49, 'title' => 'Ordered 49']);
    $form = "topicUpdate{$topic->id}";

    openRecordEditForm($this->section, "topic-{$topic->id}")
        ->assertValue("#{$form}-weight", '49')
        ->fill("#topic-{$topic->id}-edit [name=\"{$form}[title]\"]", 'Renamed, still 49')
        ->click("#topic-{$topic->id}-edit-form button[type=submit]")
        ->assertSee('Renamed, still 49');

    $topic->refresh();
    expect($topic->title)->toBe('Renamed, still 49')
        ->and($topic->weight)->toBe(49);
});

test('a topic can be given an order above 10', function () {
    $topic = Topic::factory()->create(['section_id' => $this->section->id, 'weight' => 2]);
    $form = "topicUpdate{$topic->id}";

    openRecordEditForm($this->section, "topic-{$topic->id}")
        ->clear("#{$form}-weight")
        ->type("#{$form}-weight", '63')
        ->click("#topic-{$topic->id}-edit-form button[type=submit]")
        ->assertPathIs('/section/'.$this->section->id);

    expect($topic->fresh()->weight)->toBe(63);
});

test('the browser refuses a topic order below 0', function () {
    $topic = Topic::factory()->create(['section_id' => $this->section->id, 'weight' => 4]);
    $form = "topicUpdate{$topic->id}";

    openRecordEditForm($this->section, "topic-{$topic->id}")
        ->clear("#{$form}-weight")
        ->type("#{$form}-weight", '-1')
        ->click("#topic-{$topic->id}-edit-form button[type=submit]")
        ->assertVisible("#topic-{$topic->id}-edit")
        ->assertScript("document.getElementById('{$form}-weight').validity.rangeUnderflow", true);

    expect($topic->fresh()->weight)->toBe(4);
});

test('renaming a sub section keeps its order, and the order can go above 10', function () {
    $subSection = Section::factory()->create([
        'parent_id' => $this->section->id,
        'user_id' => $this->moderator->id,
        'weight' => 15,
        'title' => 'Ordered 15',
    ]);
    $form = "section{$subSection->id}";

    openRecordEditForm($this->section, "section-{$subSection->id}")
        ->assertValue("#{$form}-weight", '15')
        ->fill("#section-{$subSection->id}-edit [name=\"form[{$form}][title]\"]", 'Renamed, still 15')
        ->click("#section-{$subSection->id}-edit-form button[type=submit]")
        ->assertSee('Renamed, still 15');

    $subSection->refresh();
    expect($subSection->title)->toBe('Renamed, still 15')
        ->and($subSection->weight)->toBe(15);

    openRecordEditForm($this->section, "section-{$subSection->id}")
        ->clear("#{$form}-weight")
        ->type("#{$form}-weight", '25')
        ->click("#section-{$subSection->id}-edit-form button[type=submit]")
        // saving a section goes to its own page
        ->assertPathIs('/section/'.$subSection->id);

    expect($subSection->fresh()->weight)->toBe(25);
});
