<?php

use App\Http\Controllers\Nexus\TopicController;
use App\Models\Post;
use App\Models\Section;
use App\Models\Topic;
use App\Models\User;
use function Pest\Laravel\actingAs;

beforeEach(function () {
    $this->sysop = User::factory()->create(['administrator' => true]);
    $this->moderator = User::factory()->create();
    $this->normalUser = User::factory()->create();

    $this->home = Section::factory()->for($this->sysop, 'moderator')->create([
        'parent_id' => null,
    ]);
    $this->subSection = Section::factory()
        ->for($this->moderator, 'moderator')
        ->for($this->home, 'parent')
        ->create();

    $this->topic = Topic::factory()
        ->for($this->subSection, 'section')
        ->create();

    $this->closedTopic = Topic::factory()
        ->for($this->subSection, 'section')
        ->create(['readonly' => true]);
});

test('user can post in topic', function () {
    $title = 'Hello Everyone!';
    $text = 'this is a test go back to sleep';

    actingAs($this->normalUser);

    visit(action([TopicController::class, 'show'], ['topic' => $this->topic]))
        ->type('title', $title)
        ->type('text', $text)
        ->press('Add Comment')
        ->assertSeeIn('.card-title', $title)
        ->assertSee($text);
});

test('user cannot post in read only topic', function () {
    actingAs($this->normalUser);

    visit(action([TopicController::class, 'show'], ['topic' => $this->closedTopic]))
        ->assertDontSee('Add Comment')
        ->assertSee(strip_tags(__('nexus.topic.closed.normal')));
});

test('owner can post in read only topic with warning', function () {
    $title = 'Hello Everyone!';
    $text = 'this is a test go back to sleep';

    actingAs($this->moderator);

    visit(action([TopicController::class, 'show'], ['topic' => $this->closedTopic]))
        ->assertSee(strip_tags(__('nexus.topic.closed.moderator')))
        ->type('title', $title)
        ->type('text', $text)
        ->press('Add Comment')
        ->assertSeeIn('.card-title', $title)
        ->assertSee($text);
});

test('admin can post in read only topic with warning', function () {
    $title = 'Hello Everyone!';
    $text = 'this is a test go back to sleep';

    actingAs($this->sysop);

    visit(action([TopicController::class, 'show'], ['topic' => $this->closedTopic]))
        ->assertSee(strip_tags(__('nexus.topic.closed.moderator')))
        ->type('title', $title)
        ->type('text', $text)
        ->press('Add Comment')
        ->assertSeeIn('.card-title', $title)
        ->assertSee($text);
});

test('user cannot post empty post in topic', function () {
    actingAs($this->normalUser);

    visit(action([TopicController::class, 'show'], ['topic' => $this->topic]))
        ->type('title', 'Hello Everyone!')
        ->press('Add Comment')
        ->assertSeeIn('.alert-danger', strip_tags(__('nexus.validation.post.empty')));
});

test('user can preview and post after an empty post is rejected', function () {
    $text = 'second time lucky';

    actingAs($this->normalUser);

    visit(action([TopicController::class, 'show'], ['topic' => $this->topic]))
        ->press('Add Comment')
        ->assertSee('┻━┻')
        ->type('text', $text)
        ->click('#preview-tab')
        ->assertSeeIn('#postPreview', $text)
        ->click('#compose-tab')
        ->press('Add Comment')
        ->assertSee($text)
        ->assertDontSee('┻━┻');

    expect($this->topic->posts()->where('text', $text)->exists())->toBeTrue();
});

test('user can write a post, preview it and post it from the preview tab', function () {
    $title = 'Previewed first';
    $text = 'checked this before sending';

    actingAs($this->normalUser);

    visit(action([TopicController::class, 'show'], ['topic' => $this->topic]))
        ->type('title', $title)
        ->type('text', $text)
        ->click('#preview-tab')
        ->assertSeeIn('#postPreview', $text)
        ->press('Add Comment')
        ->assertSeeIn('.card-title', $title)
        ->assertSee($text);

    expect($this->topic->posts()->where('text', $text)->exists())->toBeTrue();
});

test('in archive mode a topic shows the archive message and no reply box', function () {
    config(['nexus.archive_mode' => true]);

    actingAs($this->normalUser);

    visit(action([TopicController::class, 'show'], ['topic' => $this->topic]))
        ->assertSee(strip_tags(__('nexus.topic.closed.archive')))
        ->assertDontSee('Add Comment');
});

test('author can edit their newest post from its cog menu', function () {
    config(['nexus.recent_edit' => 300]);
    $post = Post::factory()->create([
        'topic_id' => $this->topic->id,
        'user_id' => $this->normalUser->id,
        'title' => 'Typo',
        'text' => 'speling mistake',
        'time' => now(),
    ]);

    actingAs($this->normalUser);

    visit(action([TopicController::class, 'show'], ['topic' => $this->topic]))
        ->click("#post-{$post->id} .dropdown-toggle")
        ->click("#post-{$post->id}-tab-edit")
        ->fill("#post-{$post->id}-edit textarea[name=\"form[{$post->id}][text]\"]", 'spelling fixed')
        ->click("#post-{$post->id}-edit button[type=submit]")
        ->assertSee('spelling fixed');

    expect($post->fresh()->text)->toBe('spelling fixed');
});
