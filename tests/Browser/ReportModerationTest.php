<?php

use App\Enums\ReportStatus;
use App\Models\Post;
use App\Models\Report;
use App\Models\Section;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

use function Pest\Laravel\actingAs;

beforeEach(function () {
    $sysop = User::factory()->create();
    $this->admin = User::factory()->create(['administrator' => true]);
    $this->member = User::factory()->create();
    $this->poster = User::factory()->create();

    $section = Section::factory()->home()->create(['user_id' => $sysop->id]);
    $this->topic = Topic::factory()->create(['section_id' => $section->id]);
    $this->post = Post::factory()->create([
        'topic_id' => $this->topic->id,
        'user_id' => $this->poster->id,
        'text' => 'Buy cheap watches now',
        'time' => now(),
    ]);

    Cache::flush();
});

test('a member can report a post they see in a topic', function () {
    actingAs($this->member);

    visit('/topic/'.$this->topic->id)
        ->assertSee('Buy cheap watches now')
        ->click("@report-post-{$this->post->id}")
        ->assertPathIs("/posts/{$this->post->id}/report")
        ->assertSee('Report post')
        ->select('reason', 'spam')
        ->fill('details', 'Advertising in the middle of a conversation')
        ->click('Submit Report')
        ->assertPathIs('/topic/'.$this->topic->id)
        ->assertSee('Reported!')
        ->assertNoJavaScriptErrors();

    $report = Report::sole();
    expect($report->reportable->is($this->post))->toBeTrue()
        ->and($report->reason)->toBe('spam')
        ->and($report->details)->toBe('Advertising in the middle of a conversation')
        ->and($report->reporter_id)->toBe($this->member->id)
        ->and($report->status)->toBe(ReportStatus::New);
});

test('an admin is notified of new reports and can follow the notification to them', function () {
    Report::factory()->count(2)->for($this->post, 'reportable')->create();

    actingAs($this->admin);

    visit('/')
        ->click('#profiledropdown')
        ->assertSeeIn('@reports-count', '2')
        ->click('@moderation-link')
        ->assertPathIs('/admin/reports')
        ->assertQueryStringHas('status', 'new')
        ->assertSee('Moderation')
        ->assertNoJavaScriptErrors();
});

test('a member who is not an admin gets no report notifications', function () {
    Report::factory()->for($this->post, 'reportable')->create();

    actingAs($this->member);

    visit('/')
        ->click('#profiledropdown')
        ->assertMissing('@reports-count')
        ->assertMissing('@moderation-link');
});

test('an admin can filter reports by status', function () {
    Report::factory()->for($this->post, 'reportable')->create(['details' => 'Still waiting for a look']);
    Report::factory()->underReview()->for($this->post, 'reportable')->create(['details' => 'Being looked at']);
    Report::factory()->closed()->for($this->post, 'reportable')->create(['details' => 'Dealt with already']);

    actingAs($this->admin);

    $page = visit('/admin/reports')
        ->assertSee('Still waiting for a look')
        ->assertSee('Being looked at')
        ->assertSee('Dealt with already');

    $page->click('@report-filter-closed')
        ->assertQueryStringHas('status', 'closed')
        ->assertSee('Dealt with already')
        ->assertDontSee('Still waiting for a look')
        ->assertDontSee('Being looked at');

    $page->click('@report-filter-new')
        ->assertQueryStringHas('status', 'new')
        ->assertSee('Still waiting for a look')
        ->assertDontSee('Being looked at')
        ->assertDontSee('Dealt with already');

    $page->click('@report-filter-all')
        ->assertQueryStringMissing('status')
        ->assertSee('Still waiting for a look')
        ->assertSee('Being looked at')
        ->assertSee('Dealt with already')
        ->assertNoJavaScriptErrors();
});

test('an admin can review a report, close it and leave a note', function () {
    $report = Report::factory()->for($this->post, 'reportable')->create(['details' => 'Looks like spam to me']);

    actingAs($this->admin);

    visit('/admin/reports')
        ->assertSee('Looks like spam to me')
        ->click('Review')
        ->assertPathIs("/admin/reports/{$report->id}")
        ->assertSee('Moderation Actions')
        ->select('status', ReportStatus::Closed->value)
        ->fill('moderator_note', 'Removed the post and warned the poster')
        ->click('Update Report')
        ->assertPathIs('/admin/reports')
        ->assertSee('Report updated successfully.')
        ->assertNoJavaScriptErrors();

    visit("/admin/reports/{$report->id}")
        ->assertSee('Moderation Log')
        ->assertSee('Removed the post and warned the poster')
        ->assertSee('Status last changed by');

    $report->refresh();
    expect($report->status)->toBe(ReportStatus::Closed)
        ->and($report->moderator_id)->toBe($this->admin->id)
        ->and($report->moderationNotes()->sole()->note)->toBe('Removed the post and warned the poster');
});
