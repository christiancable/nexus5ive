<?php

namespace Tests\Feature;

use App\Livewire\PostCompose;
use App\Models\Post;
use App\Models\Section;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Admins can moderate every section and topic, even ones they don't moderate,
 * and see the moderation controls for them. The home section's structural
 * rules still apply to them.
 */
class AdminModerationTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $moderator;

    protected User $member;

    protected Section $home;

    protected Section $section;

    protected Section $subSection;

    protected Topic $topic;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['administrator' => true]);
        $this->moderator = User::factory()->create(['administrator' => false]);
        $this->member = User::factory()->create(['administrator' => false]);

        $this->home = Section::factory()->for($this->moderator, 'moderator')->home()->create();
        $this->section = Section::factory()->for($this->moderator, 'moderator')->for($this->home, 'parent')->create();
        $this->subSection = Section::factory()->for($this->moderator, 'moderator')->for($this->section, 'parent')->create();
        $this->topic = Topic::factory()->create(['section_id' => $this->section->id, 'weight' => 0]);
    }

    #[Test]
    public function admins_and_the_sections_moderator_can_moderate_it_but_other_members_cannot(): void
    {
        $this->assertTrue($this->admin->canModerate($this->section));
        $this->assertTrue($this->moderator->canModerate($this->section));
        $this->assertFalse($this->member->canModerate($this->section));
    }

    #[Test]
    public function admins_can_move_things_into_any_section_and_moderators_into_their_own(): void
    {
        $elsewhere = Section::factory()->for($this->member, 'moderator')->for($this->home, 'parent')->create();

        $this->assertContains($elsewhere->id, $this->admin->sectionsToMoveInto()->modelKeys());
        $this->assertNotContains($elsewhere->id, $this->moderator->sectionsToMoveInto()->modelKeys());
        $this->assertContains($this->section->id, $this->moderator->sectionsToMoveInto()->modelKeys());
    }

    #[Test]
    public function an_admin_sees_the_moderation_controls_on_a_section_they_do_not_moderate(): void
    {
        $this->actingAs($this->admin)
            ->get(route('section.show', ['section' => $this->section->id]))
            ->assertOk()
            ->assertSee('id="cog-menu-toggle"', false)
            ->assertSeeInOrder(['role="switch" id="cog-menu-toggle"', 'for="cog-menu-toggle">Edit</label>'], false)
            ->assertSee('action="'.route('section.update', $this->section->id).'"', false)
            ->assertSee('action="'.route('section.update', $this->subSection->id).'"', false)
            ->assertSee('action="'.route('topic.update', $this->topic->id).'"', false)
            ->assertSee('action="'.route('section.store').'"', false);
    }

    #[Test]
    public function a_member_sees_no_moderation_controls(): void
    {
        $this->actingAs($this->member)
            ->get(route('section.show', ['section' => $this->section->id]))
            ->assertOk()
            ->assertDontSee('id="cog-menu-toggle"', false)
            ->assertDontSee('action="'.route('topic.update', $this->topic->id).'"', false)
            ->assertDontSee('action="'.route('section.store').'"', false);
    }

    #[Test]
    public function an_admin_sees_the_post_moderation_controls_on_a_topic_they_do_not_moderate(): void
    {
        $post = Post::factory()->create([
            'topic_id' => $this->topic->id,
            'user_id' => $this->member->id,
            'time' => now()->subDay(),
        ]);

        $this->actingAs($this->admin)
            ->get(route('topic.show', ['topic' => $this->topic->id]))
            ->assertOk()
            ->assertSee('id="cog-menu-toggle"', false)
            ->assertSee('for="cog-menu-toggle">Moderate</label>', false)
            ->assertSee('data-test="post-'.$post->id.'-moderator-panel"', false)
            ->assertSee('id="post-'.$post->id.'-delete"', false);
    }

    #[Test]
    public function an_admin_can_create_a_sub_section_in_a_section_they_do_not_moderate(): void
    {
        $this->actingAs($this->admin)
            ->post(route('section.store'), ['parent_id' => $this->section->id, 'title' => 'Made by an admin', 'moderator' => $this->admin->username, 'weight' => 0])
            ->assertRedirect();

        $this->assertDatabaseHas('sections', ['parent_id' => $this->section->id, 'title' => 'Made by an admin']);
    }

    #[Test]
    public function a_member_cannot_create_a_sub_section_in_someone_elses_section(): void
    {
        $this->actingAs($this->member)
            ->post(route('section.store'), ['parent_id' => $this->section->id, 'title' => 'Not allowed', 'moderator' => $this->member->username, 'weight' => 0])
            ->assertForbidden();
    }

    #[Test]
    public function an_admin_can_delete_a_section_they_do_not_moderate(): void
    {
        $this->actingAs($this->admin)
            ->delete(route('section.destroy', ['section' => $this->subSection->id]))
            ->assertRedirect();

        $this->assertSoftDeleted('sections', ['id' => $this->subSection->id]);
    }

    #[Test]
    public function nobody_can_delete_or_move_the_home_section_not_even_an_admin(): void
    {
        $this->assertFalse($this->admin->can('delete', $this->home));
        $this->assertFalse($this->admin->can('move', [$this->home, $this->section]));

        $this->actingAs($this->admin)
            ->delete(route('section.destroy', ['section' => $this->home->id]))
            ->assertForbidden();

        $this->assertNotSoftDeleted('sections', ['id' => $this->home->id]);
    }

    #[Test]
    public function an_admin_can_edit_and_delete_posts_in_any_section(): void
    {
        $post = Post::factory()->create(['topic_id' => $this->topic->id, 'user_id' => $this->member->id, 'time' => now()->subDay()]);

        $this->assertTrue($this->admin->can('update', $post));
        $this->assertTrue($this->admin->can('delete', $post));
        $this->assertFalse($this->member->can('delete', $post));
    }

    #[Test]
    public function editing_someone_elses_post_or_profile_is_still_forbidden(): void
    {
        $post = Post::factory()->create(['topic_id' => $this->topic->id, 'user_id' => $this->moderator->id, 'time' => now()->subDay()]);

        Livewire::actingAs($this->member)
            ->test(PostCompose::class, ['topic' => $post->topic, 'post' => $post])
            ->set('text', 'x')
            ->call('save')
            ->assertForbidden();

        $this->actingAs($this->member)
            ->patch(route('users.update', $this->moderator), ['username' => 'hijacked'])
            ->assertForbidden();
    }
}
