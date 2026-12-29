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

    $page->assertPresent('#allow_user_topics_'.$this->section->id)
        ->assertSee('Allow all users to create topics');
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

test('the introduction can be previewed before starting the topic', function () {
    actingAs($this->moderator);

    visit(action([SectionController::class, 'show'], ['section' => $this->section]))
        ->click('[data-test="new-topic-button"]')
        ->type('intro', 'Pints worth **the walk**')
        ->click('Preview')
        ->assertPresent('#new-topic-intro-preview strong')
        ->assertSeeIn('#new-topic-intro-preview', 'the walk')
        ->click('Write')
        ->assertVisible('#new-topic-intro');
});

test('formatting help opens in a popover, as in the post editor, and still does after a preview', function () {
    actingAs($this->moderator);

    visit(action([SectionController::class, 'show'], ['section' => $this->section]))
        ->click('[data-test="new-topic-button"]')
        ->click('#new-topic-intro-hint [data-bs-toggle="popover"]')
        ->assertVisible('.popover')
        ->assertSeeIn('.popover', 'Spoilers')
        ->click('#new-topic-title')
        ->assertMissing('.popover')
        ->type('intro', 'Some **bold** text')
        ->click('Preview')
        ->click('Write')
        ->click('#new-topic-intro-hint [data-bs-toggle="popover"]')
        ->assertVisible('.popover');
});

test('a topic without a title comes back with the panel open and the error beside the field', function () {
    actingAs($this->moderator);

    visit(action([SectionController::class, 'show'], ['section' => $this->section]))
        ->click('[data-test="new-topic-button"]')
        ->type('intro', 'An intro without a title')
        ->press('Start topic')
        ->assertVisible('#new-topic-title.is-invalid')
        ->assertSee('Give the topic a title: the subject to be discussed.')
        ->assertValue('intro', 'An intro without a title');
});

test('moderator can start a pinned topic with an order', function () {
    $this->section->update(['allow_user_topics' => true]);

    actingAs($this->moderator);

    visit(action([SectionController::class, 'show'], ['section' => $this->section]))
        ->click('[data-test="new-topic-button"]')
        ->type('title', 'Pinned From The Form')
        ->type('intro', 'Started by a moderator')
        ->click('Topic settings')
        ->click('label[for="new-topic-sticky"]')
        ->clear('weight')
        ->type('weight', '49')
        ->press('Start topic')
        ->assertSee('Pinned From The Form');

    $topic = Topic::where('title', 'Pinned From The Form')->firstOrFail();
    expect($topic->sticky)->toBeTrue();
    expect($topic->weight)->toBe(49);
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
