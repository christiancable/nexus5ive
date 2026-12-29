<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\Report;
use App\Models\Section;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ReportControllerTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $user;

    private Post $post;

    protected function setUp(): void
    {
        parent::setUp();

        $owner = User::factory()->forTheme()->create();
        $home = Section::factory()->for($owner, 'moderator')->home()->create();
        $section = Section::factory()->for($owner, 'moderator')->for($home, 'parent')->create();
        $topic = Topic::factory()->for($section)->create();
        $this->post = Post::factory()->for($topic)->for($owner, 'author')->create();

        $this->admin = User::factory()->forTheme()->create(['administrator' => true]);
        $this->user = User::factory()->forTheme()->create();
    }

    #[Test]
    public function authenticated_user_can_submit_a_report(): void
    {
        $response = $this->actingAs($this->user)->post("/report/post/{$this->post->id}", [
            'reason' => 'spam',
            'details' => 'This is spam content.',
            'anonymous' => false,
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('reports', [
            'reportable_type' => Post::class,
            'reportable_id' => $this->post->id,
            'reason' => 'spam',
            'reporter_id' => $this->user->id,
            'status' => 'new',
        ]);
    }

    #[Test]
    public function user_can_submit_an_anonymous_report(): void
    {
        $this->actingAs($this->user)->post("/report/post/{$this->post->id}", [
            'reason' => 'harassment',
            'anonymous' => true,
        ]);

        $this->assertDatabaseHas('reports', [
            'reportable_id' => $this->post->id,
            'reporter_id' => null,
        ]);
    }

    #[Test]
    public function report_requires_a_reason(): void
    {
        $response = $this->actingAs($this->user)->post("/report/post/{$this->post->id}", [
            'reason' => '',
        ]);

        $response->assertSessionHasErrors('reason');
    }

    #[Test]
    public function the_report_form_posts_to_the_route_every_member_can_use(): void
    {
        // the admin-only reports resource also maps to store, so the form must name the public route
        $this->actingAs($this->user)
            ->get(route('report', $this->post))
            ->assertSuccessful()
            ->assertSee('action="'.url("/report/post/{$this->post->id}").'"', false);
    }

    #[Test]
    public function admin_can_view_reports_index(): void
    {
        $this->actingAs($this->admin)->get(route('reports.index'))->assertSuccessful();
    }

    #[Test]
    public function non_admin_cannot_view_reports_index(): void
    {
        $this->actingAs($this->user)->get(route('reports.index'))->assertStatus(403);
    }

    #[Test]
    public function admin_can_update_report_status(): void
    {
        $report = Report::factory()->create([
            'reportable_type' => Post::class,
            'reportable_id' => $this->post->id,
            'reason' => 'spam',
            'status' => 'new',
        ]);

        $response = $this->actingAs($this->admin)->put(route('reports.update', $report), [
            'status' => 'closed',
        ]);

        $response->assertRedirect(route('reports.index'));
        $this->assertDatabaseHas('reports', ['id' => $report->id, 'status' => 'closed']);
    }

    #[Test]
    public function non_admin_cannot_update_report_status(): void
    {
        $report = Report::factory()->create([
            'reportable_type' => Post::class,
            'reportable_id' => $this->post->id,
            'reason' => 'spam',
            'status' => 'new',
        ]);

        $response = $this->actingAs($this->user)->put(route('reports.update', $report), [
            'status' => 'closed',
        ]);

        $response->assertStatus(403);
    }

    #[Test]
    public function update_rejects_invalid_status(): void
    {
        $report = Report::factory()->create([
            'reportable_type' => Post::class,
            'reportable_id' => $this->post->id,
            'reason' => 'spam',
            'status' => 'new',
        ]);

        $response = $this->actingAs($this->admin)->put(route('reports.update', $report), [
            'status' => 'not_a_valid_status',
        ]);

        $response->assertSessionHasErrors('status');
    }

    private function reportWithStatus(string $status): Report
    {
        return Report::factory()->create([
            'reportable_type' => Post::class,
            'reportable_id' => $this->post->id,
            'reason' => 'spam',
            'status' => $status,
        ]);
    }

    #[Test]
    public function changing_the_status_records_the_moderator(): void
    {
        $report = $this->reportWithStatus('new');

        $this->actingAs($this->admin)->put(route('reports.update', $report), ['status' => 'under_review']);

        $this->assertDatabaseHas('reports', [
            'id' => $report->id,
            'status' => 'under_review',
            'moderator_id' => $this->admin->id,
        ]);
    }

    #[Test]
    public function adding_a_note_without_changing_the_status_keeps_the_moderator(): void
    {
        $report = $this->reportWithStatus('under_review');

        $this->actingAs($this->admin)
            ->put(route('reports.update', $report), ['status' => 'under_review', 'moderator_note' => 'Checked the thread'])
            ->assertSessionHasNoErrors();

        $this->assertNull($report->fresh()->moderator_id);
        $this->assertDatabaseHas('moderation_notes', ['report_id' => $report->id, 'note' => 'Checked the thread']);
    }

    #[Test]
    public function a_report_cannot_go_back_to_new(): void
    {
        $report = $this->reportWithStatus('closed');

        $this->actingAs($this->admin)
            ->put(route('reports.update', $report), ['status' => 'new'])
            ->assertSessionHasErrors('status');

        $this->assertDatabaseHas('reports', ['id' => $report->id, 'status' => 'closed']);
    }

    #[Test]
    public function a_closed_report_can_be_reopened_for_review(): void
    {
        $report = $this->reportWithStatus('closed');

        $this->actingAs($this->admin)
            ->put(route('reports.update', $report), ['status' => 'under_review'])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('reports', ['id' => $report->id, 'status' => 'under_review']);
    }

    #[Test]
    public function moderator_notes_are_limited_to_5000_characters(): void
    {
        $report = $this->reportWithStatus('new');

        $this->actingAs($this->admin)
            ->put(route('reports.update', $report), ['status' => 'new', 'moderator_note' => str_repeat('a', 5001)])
            ->assertSessionHasErrors('moderator_note');

        $this->assertDatabaseMissing('moderation_notes', ['report_id' => $report->id]);
    }

    #[Test]
    public function the_status_picker_only_offers_allowed_statuses(): void
    {
        $report = $this->reportWithStatus('closed');

        $this->actingAs($this->admin)
            ->get(route('reports.show', $report))
            ->assertOk()
            ->assertSee('value="closed"', false)
            ->assertSee('value="under_review"', false)
            ->assertDontSee('value="new"', false);
    }

    #[Test]
    public function the_index_ignores_an_unknown_status_filter(): void
    {
        $this->reportWithStatus('new');
        $this->reportWithStatus('closed');

        $this->actingAs($this->admin)
            ->get(route('reports.index', ['status' => 'bogus']))
            ->assertOk()
            ->assertViewHas('reports', fn ($reports) => $reports->total() === 2);
    }
}
