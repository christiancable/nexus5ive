<?php

use App\Http\Controllers\Nexus\SectionController;
use App\Models\Post;
use App\Models\Section;
use App\Models\Topic;
use App\Models\User;

use function Pest\Laravel\actingAs;

beforeEach(function () {
    $this->moderator = User::factory()->create();
    $this->normalUser = User::factory()->create();

    $this->home = Section::factory()
        ->for($this->moderator, 'moderator')
        ->home()->create();

    $this->section = Section::factory()
        ->for($this->moderator, 'moderator')
        ->for($this->home, 'parent')
        ->create(['allow_user_topics' => false]);
});

test('section edit form has allow user topics checkbox', function () {
    actingAs($this->moderator);

    $page = visit(action([SectionController::class, 'show'], ['section' => $this->section]));

    $page->script("document.querySelector('#section-heading-{$this->section->id}-edit').classList.add('show', 'active');");

    openSettings($page, "section-heading-{$this->section->id}-settings")
        ->assertPresent('#section'.$this->section->id.'-allow_user_topics')
        ->assertSee('Members can start topics');
});

test('moderator sees all topic options', function () {
    actingAs($this->moderator);

    visit(action([SectionController::class, 'show'], ['section' => $this->section]))
        ->click('[data-test="new-topic-button"]')
        ->assertVisible('#new-topic-title')
        ->click('Topic settings')
        ->assertVisible('input#new-topic-readonly[type="checkbox"]')
        ->assertMissing('input#new-topic-sticky')
        ->assertVisible('input#new-topic-secret[type="checkbox"]')
        ->assertVisible('input#new-topic-weight[type="number"]')
        ->assertSee('Only moderators can post. Use this to close a topic.');
});

test('normal user does not see new topic when disabled', function () {
    actingAs($this->normalUser);

    visit(action([SectionController::class, 'show'], ['section' => $this->section]))
        ->assertMissing('[data-test="new-topic-button"]')
        ->assertMissing('[data-test="new-topic-form"]');
});

test('normal user sees new topic when enabled', function () {
    $this->section->update(['allow_user_topics' => true]);

    actingAs($this->normalUser);

    visit(action([SectionController::class, 'show'], ['section' => $this->section]))
        ->assertVisible('[data-test="new-topic-button"]')
        ->assertDontSee('Add New Topic');
});

test('normal user does not see moderator only options', function () {
    $this->section->update(['allow_user_topics' => true]);

    actingAs($this->normalUser);

    visit(action([SectionController::class, 'show'], ['section' => $this->section]))
        ->click('[data-test="new-topic-button"]')
        ->assertVisible('#new-topic-title')
        ->assertDontSee('Topic settings')
        ->assertMissing('input[name="secret"]')
        ->assertMissing('input[name="readonly"]')
        ->assertMissing('input[name="sticky"]')
        ->assertMissing('input[name="weight"]');
});

test('normal user can create topic', function () {
    $this->section->update(['allow_user_topics' => true]);

    actingAs($this->normalUser);

    visit(action([SectionController::class, 'show'], ['section' => $this->section]))
        ->click('[data-test="new-topic-button"]')
        ->type('title', 'My New Topic')
        ->type('intro', 'This is my topic introduction')
        ->press('Start topic')
        ->assertSee('My New Topic');

    $topic = Topic::where('title', 'My New Topic')->first();
    expect($topic)->not->toBeNull();
    expect($topic->secret)->toBe(0);
    expect($topic->readonly)->toBe(0);
    expect($topic->weight)->toBe(0);

    $post = Post::where('topic_id', $topic->id)->first();
    expect($post)->not->toBeNull();
    expect($post->text)->toBe('This is my topic introduction');
    expect($post->user_id)->toBe($this->normalUser->id);
});
