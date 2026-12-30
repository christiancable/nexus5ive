<?php

use App\Models\Section;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

use function Pest\Laravel\actingAs;

beforeEach(function () {
    // a section moderator who is not a BBS administrator
    $this->moderator = User::factory()->create(['administrator' => false]);
    $this->section = Section::factory()->home()->create([
        'user_id' => $this->moderator->id,
    ]);
    $this->topic = Topic::factory()->create([
        'section_id' => $this->section->id,
        'title' => 'Original topic title',
        'weight' => 0,
    ]);

    Cache::flush();
});

/**
 * Opens the moderator's Edit tab for the topic on the section page.
 */
function openTopicEditTab(Topic $topic): mixed
{
    return visit('/section/'.$topic->section_id)
        ->click('#cog-menu-toggle')
        ->click("#topic-{$topic->id}-tab-edit")
        ->assertMissing("#topic-{$topic->id}-view");
}

test('a section moderator who is not an admin can rename a topic', function () {
    actingAs($this->moderator);

    $formName = "topicUpdate{$this->topic->id}";

    openTopicEditTab($this->topic)
        ->fill("#topic-{$this->topic->id}-edit [name=\"{$formName}[title]\"]", 'Renamed by the moderator')
        ->click("#topic-{$this->topic->id}-edit-form button[type=submit]")
        ->assertPathIs('/section/'.$this->section->id)
        ->assertSee('Renamed by the moderator')
        ->assertDontSee('Server Error');

    expect($this->topic->fresh()->title)->toBe('Renamed by the moderator');
});

test('a section moderator who is not an admin can make a topic sticky', function () {
    // topics are only pinned in sections where members start topics
    $this->section->update(['allow_user_topics' => true]);
    $alreadySticky = Topic::factory()->create([
        'section_id' => $this->section->id,
        'sticky' => true,
        'weight' => 0,
    ]);
    actingAs($this->moderator);

    $formName = "topicUpdate{$this->topic->id}";

    openSettings(openTopicEditTab($this->topic), "topic-{$this->topic->id}-settings")
        ->click("label[for=\"{$formName}-sticky\"]")
        ->click("#topic-{$this->topic->id}-edit-form button[type=submit]")
        ->assertPathIs('/section/'.$this->section->id)
        ->assertDontSee('Server Error');

    expect($this->topic->fresh()->sticky)->toBeTrue()
        ->and($alreadySticky->fresh()->sticky)->toBeFalse();
});

test('an admin who does not moderate the section can rename a topic in it', function () {
    $admin = User::factory()->create(['administrator' => true]);
    actingAs($admin);

    $formName = "topicUpdate{$this->topic->id}";

    openTopicEditTab($this->topic)
        ->fill("#topic-{$this->topic->id}-edit [name=\"{$formName}[title]\"]", 'Renamed by an admin')
        ->click("#topic-{$this->topic->id}-edit-form button[type=submit]")
        ->assertPathIs('/section/'.$this->section->id)
        ->assertSee('Renamed by an admin')
        ->assertDontSee('Server Error');

    expect($this->topic->fresh()->title)->toBe('Renamed by an admin');
});
