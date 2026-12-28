<?php

namespace Tests\Feature;

use App\Helpers\ChatHelper;
use App\Livewire\ProfileMenu;
use App\Models\Comment;
use App\Models\Post;
use App\Models\Report;
use App\Models\Section;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The navbar badges. The profile menu counts what is inside it: new comments, unread chats and,
 * for admins, open reports. The mobile menu button counts everything behind it: the profile menu
 * plus mentions.
 */
class NotificationCountsTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $member;

    protected Post $post;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->forTheme()->create(['administrator' => true]);
        $this->member = User::factory()->forTheme()->create(['administrator' => false]);
        $section = Section::factory()->for($this->admin, 'moderator')->create(['parent_id' => null]);
        $topic = Topic::factory()->create(['section_id' => $section->id]);
        $this->post = Post::factory()->create(['topic_id' => $topic->id, 'user_id' => $this->admin->id, 'time' => now()]);
    }

    /**
     * One new comment, one unread chat and one mention for the user, and one open and one closed report.
     */
    private function giveEachKindOfNotificationTo(User $user): void
    {
        Comment::factory()->create(['user_id' => $user->id, 'author_id' => $this->post->user_id, 'read' => false]);
        ChatHelper::sendMessage(User::factory()->create()->id, $user->id, 'hello');
        $user->addMention($this->post);

        foreach (['new', 'closed'] as $status) {
            Report::factory()->create(['reportable_type' => Post::class, 'reportable_id' => $this->post->id, 'reason' => 'spam', 'status' => $status]);
        }
    }

    #[Test]
    public function an_admins_profile_menu_counts_comments_chats_and_open_reports(): void
    {
        $this->giveEachKindOfNotificationTo($this->admin);

        $this->assertSame(1, $this->admin->openReportCount());
        $this->assertSame(3, $this->admin->profileMenuNotificationCount());

        Livewire::actingAs($this->admin)->test(ProfileMenu::class)
            ->assertSet('notificationCount', 3)
            ->assertSet('reportsCount', 1);
    }

    #[Test]
    public function a_members_profile_menu_counts_comments_and_chats_but_not_reports(): void
    {
        $this->giveEachKindOfNotificationTo($this->member);

        $this->assertSame(0, $this->member->openReportCount());
        $this->assertSame(2, $this->member->profileMenuNotificationCount());

        Livewire::actingAs($this->member)->test(ProfileMenu::class)
            ->assertSet('notificationCount', 2)
            ->assertSet('reportsCount', 0);
    }

    #[Test]
    public function the_menu_button_counts_the_profile_menu_plus_mentions(): void
    {
        $this->giveEachKindOfNotificationTo($this->admin);
        $this->giveEachKindOfNotificationTo($this->member);

        // each call above adds an open report, so there are two
        $this->assertSame(1 + 1 + 2 + 1, $this->admin->notificationCount(), 'comment + chat + open reports + mention');
        $this->assertSame(1 + 1 + 1, $this->member->notificationCount(), 'comment + chat + mention');
    }

    #[Test]
    public function the_menu_button_badge_shows_an_admins_open_reports(): void
    {
        foreach (['new', 'under_review'] as $status) {
            Report::factory()->create(['reportable_type' => Post::class, 'reportable_id' => $this->post->id, 'reason' => 'spam', 'status' => $status]);
        }

        $this->actingAs($this->admin)
            ->get(route('section.show', ['section' => $this->post->topic->section_id]))
            ->assertOk()
            ->assertSee('<span class="badge text-bg-danger" id="notification-count">2</span>', false);
    }

    #[Test]
    public function with_nothing_new_there_are_no_badges(): void
    {
        $this->assertSame(0, $this->member->notificationCount());

        $this->actingAs($this->member)
            ->get(route('section.show', ['section' => $this->post->topic->section_id]))
            ->assertOk()
            ->assertSee('<span class="visually-hidden" id="notification-count">0</span>', false);
    }
}
