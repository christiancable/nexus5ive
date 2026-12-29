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

    $this->home = Section::factory()->for($this->sysop, 'moderator')->home()->create();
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

test('author edits their newest post in place, with the same editor and preview as a new post', function () {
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
        ->assertMissing("#post-{$post->id}-view")
        ->assertSeeIn("#post-{$post->id}-compose-tab", 'Edit')
        ->assertMissing('#new-post')
        ->assertMissing("[data-test=post-{$post->id}-moderator-panel]")
        ->assertValue("#post-{$post->id}-text", 'speling mistake')
        ->fill("#post-{$post->id}-text", 'spelling **fixed**')
        ->click("#post-{$post->id}-preview-tab")
        ->assertSeeIn("#post-{$post->id}-postPreview", 'fixed')
        ->click("#post-{$post->id}-edit .d-md-flex input[type=submit][value=\"Save changes\"]")
        ->assertVisible("#post-{$post->id}-view")
        ->assertSeeIn("#post-{$post->id}-view", 'fixed')
        ->assertVisible('#new-post');

    expect($post->fresh()->text)->toBe('spelling **fixed**');
});

test('Cancel puts the post back unchanged and brings back the new-post editor', function () {
    config(['nexus.recent_edit' => 300]);
    $post = Post::factory()->create([
        'topic_id' => $this->topic->id,
        'user_id' => $this->normalUser->id,
        'text' => 'what I meant',
        'time' => now(),
    ]);

    actingAs($this->normalUser);

    visit(action([TopicController::class, 'show'], ['topic' => $this->topic]))
        ->click("#post-{$post->id} .dropdown-toggle")
        ->click("#post-{$post->id}-tab-edit")
        ->fill("#post-{$post->id}-text", 'something I regret')
        ->click("#post-{$post->id}-edit .d-md-flex button:text('Cancel')")
        ->assertVisible("#post-{$post->id}-view")
        ->assertSeeIn("#post-{$post->id}-view", 'what I meant')
        ->assertVisible('#new-post')
        ->click("#post-{$post->id} .dropdown-toggle")
        ->click("#post-{$post->id}-tab-edit")
        ->assertValue("#post-{$post->id}-text", 'what I meant');

    expect($post->fresh()->text)->toBe('what I meant');
});

test('choosing View after Edit shows the post again', function () {
    config(['nexus.recent_edit' => 300]);
    $post = Post::factory()->create([
        'topic_id' => $this->topic->id,
        'user_id' => $this->normalUser->id,
        'text' => 'second thoughts',
        'time' => now(),
    ]);

    actingAs($this->normalUser);

    visit(action([TopicController::class, 'show'], ['topic' => $this->topic]))
        ->click("#post-{$post->id} .dropdown-toggle")
        ->click("#post-{$post->id}-tab-edit")
        ->assertMissing("#post-{$post->id}-view")
        ->click("#post-{$post->id} .dropdown-toggle")
        ->click("#post-{$post->id}-tab-view")
        ->assertVisible("#post-{$post->id}-view")
        ->assertMissing("#post-{$post->id}-edit");
});

test('a moderator edits someone else\'s post with the same editor', function () {
    $post = Post::factory()->create([
        'topic_id' => $this->topic->id,
        'user_id' => $this->normalUser->id,
        'text' => 'needs tidying',
        'time' => now()->subDay(),
    ]);

    actingAs($this->moderator);

    visit(action([TopicController::class, 'show'], ['topic' => $this->topic]))
        ->click('#cog-menu-toggle')
        ->click("#post-{$post->id} .dropdown-toggle")
        ->click("#post-{$post->id}-tab-edit")
        ->assertMissing("#post-{$post->id}-view")
        ->assertSeeIn("[data-test=post-{$post->id}-moderator-panel] .card-header", $this->normalUser->username)
        ->assertSeeIn("[data-test=post-{$post->id}-moderator-panel] .card-header", 'Posted')
        ->assertSeeIn("#post-{$post->id}-compose-tab", 'Edit')
        ->assertVisible("#post-{$post->id}-edit .d-md-flex button.btn-danger")
        ->fill("#post-{$post->id}-text", 'tidied by a moderator')
        ->click("#post-{$post->id}-edit .d-md-flex input[type=submit][value=\"Save changes\"]")
        ->assertSeeIn("#post-{$post->id}-view", 'tidied by a moderator');

    expect($post->fresh())
        ->text->toBe('tidied by a moderator')
        ->update_user_id->toBe($this->moderator->id);
});

test('a moderator deletes a post from its editor', function () {
    $post = Post::factory()->create([
        'topic_id' => $this->topic->id,
        'user_id' => $this->normalUser->id,
        'text' => 'spam spam spam',
        'time' => now()->subDay(),
    ]);

    actingAs($this->moderator);

    visit(action([TopicController::class, 'show'], ['topic' => $this->topic]))
        ->click('#cog-menu-toggle')
        ->click("#post-{$post->id} .dropdown-toggle")
        ->click("#post-{$post->id}-tab-edit")
        ->click("#post-{$post->id}-edit .d-md-flex button.btn-danger")
        ->assertDontSee('spam spam spam');

    expect(Post::find($post->id))->toBeNull();
});

test('a moderator edits their own newest post from its menu without the page cog', function () {
    config(['nexus.recent_edit' => 300]);
    $post = Post::factory()->create([
        'topic_id' => $this->topic->id,
        'user_id' => $this->moderator->id,
        'text' => 'my own words',
        'time' => now(),
    ]);

    actingAs($this->moderator);

    visit(action([TopicController::class, 'show'], ['topic' => $this->topic]))
        ->click("#post-{$post->id} .dropdown-toggle")
        ->click("#post-{$post->id}-tab-edit")
        ->assertSeeIn("#post-{$post->id}-compose-tab", 'Edit')
        ->assertMissing("[data-test=post-{$post->id}-moderator-panel]")
        ->assertVisible("#post-{$post->id}-edit .d-md-flex button.btn-danger")
        ->assertValue("#post-{$post->id}-text", 'my own words');
});

test('the Moderate switch shows and hides post menus, but never the menu on your own latest post', function () {
    config(['nexus.recent_edit' => 300]);
    $someoneElses = Post::factory()->create(['topic_id' => $this->topic->id, 'user_id' => $this->normalUser->id, 'time' => now()->subMinute()]);
    $own = Post::factory()->create(['topic_id' => $this->topic->id, 'user_id' => $this->moderator->id, 'time' => now()]);

    actingAs($this->moderator);

    visit(action([TopicController::class, 'show'], ['topic' => $this->topic]))
        ->assertSee('Moderate')
        ->assertMissing("#post-{$someoneElses->id} .dropdown-toggle")
        ->assertVisible("#post-{$own->id} .dropdown-toggle")
        ->click('#cog-menu-toggle')
        ->assertChecked('#cog-menu-toggle')
        ->assertVisible("#post-{$someoneElses->id} .dropdown-toggle")
        ->assertVisible("#post-{$own->id} .dropdown-toggle")
        ->click('#cog-menu-toggle')
        ->assertNotChecked('#cog-menu-toggle')
        ->assertMissing("#post-{$someoneElses->id} .dropdown-toggle")
        ->assertVisible("#post-{$own->id} .dropdown-toggle");
});
