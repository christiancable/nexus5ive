<?php

namespace Tests\Feature\Livewire;

use App\Livewire\PostCompose;
use App\Models\Post;
use App\Models\Section;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PostComposeTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Topic $topic;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->forTheme()->create();
        $owner = User::factory()->forTheme()->create();
        $home = Section::factory()->for($owner, 'moderator')->home()->create();
        $section = Section::factory()->for($owner, 'moderator')->for($home, 'parent')->create();
        $this->topic = Topic::factory()->for($section)->create();
    }

    #[Test]
    public function mount_without_reply_leaves_text_empty(): void
    {
        Livewire::actingAs($this->user)
            ->test(PostCompose::class, ['topic' => $this->topic])
            ->assertSet('text', '');
    }

    #[Test]
    public function mount_with_reply_prefills_text_with_quoted_content(): void
    {
        $reply = ['text' => 'original message', 'username' => 'alice'];

        $component = Livewire::actingAs($this->user)
            ->test(PostCompose::class, ['topic' => $this->topic, 'reply' => $reply]);

        $text = $component->get('text');
        $this->assertStringContainsString('> original message', $text);
        $this->assertStringContainsString('@alice', $text);
    }

    #[Test]
    public function a_failed_submit_leaves_the_buttons_enabled(): void
    {
        Livewire::actingAs($this->user)
            ->test(PostCompose::class, ['topic' => $this->topic])
            ->set('text', '')
            ->call('save')
            ->assertHasErrors(['text' => 'required'])
            ->assertSeeHtml('type="submit"')
            ->assertDontSeeHtml('disabled');
    }

    #[Test]
    public function the_user_can_submit_again_after_fixing_a_failed_post(): void
    {
        Livewire::actingAs($this->user)
            ->test(PostCompose::class, ['topic' => $this->topic])
            ->call('save')
            ->assertHasErrors(['text'])
            ->set('text', 'Second attempt')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect();

        $this->assertDatabaseHas('posts', ['topic_id' => $this->topic->id, 'text' => 'Second attempt']);
    }

    #[Test]
    public function compose_is_the_tab_shown_first(): void
    {
        Livewire::actingAs($this->user)
            ->test(PostCompose::class, ['topic' => $this->topic])
            ->assertSet('tab', PostCompose::TAB_COMPOSE)
            ->assertSeeHtml('class="nav-link active" id="compose-tab"')
            ->assertSeeHtml('class="nav-link" id="preview-tab"');
    }

    #[Test]
    public function switching_tabs_shows_one_tab_at_a_time(): void
    {
        Livewire::actingAs($this->user)
            ->test(PostCompose::class, ['topic' => $this->topic])
            ->set('text', '**bold**')
            ->call('showPreview')
            ->assertSet('tab', PostCompose::TAB_PREVIEW)
            ->assertSeeHtml('class="nav-link" id="compose-tab"')
            ->assertSeeHtml('class="nav-link active" id="preview-tab"')
            ->assertSeeHtml('<strong>bold</strong>')
            ->call('showCompose')
            ->assertSet('tab', PostCompose::TAB_COMPOSE)
            ->assertSeeHtml('class="nav-link active" id="compose-tab"');
    }

    /**
     * A post by $this->user, new enough to be editable by its author.
     */
    private function recentPostByUser(string $text = 'speling mistake'): Post
    {
        config(['nexus.recent_edit' => 300]);

        return Post::factory()->for($this->topic)->for($this->user, 'author')->create([
            'title' => 'Typo',
            'text' => $text,
            'time' => now(),
        ]);
    }

    #[Test]
    public function editing_prefills_the_post_and_labels_the_button_save_changes(): void
    {
        $post = $this->recentPostByUser();

        Livewire::actingAs($this->user)
            ->test(PostCompose::class, ['topic' => $this->topic, 'post' => $post])
            ->assertSet('title', 'Typo')
            ->assertSet('text', 'speling mistake')
            ->assertSeeHtml('id="post-'.$post->id.'-compose-tab"')
            ->assertSeeHtml('value="Save changes"')
            ->assertDontSeeHtml('value="Add Comment"');
    }

    #[Test]
    public function the_author_saves_an_edit_and_returns_to_the_page_they_were_on(): void
    {
        $post = $this->recentPostByUser();
        Livewire::withUrlParams(['page' => 2])->actingAs($this->user)
            ->test(PostCompose::class, ['topic' => $this->topic, 'post' => $post])
            ->set('title', 'Fixed')
            ->set('text', 'spelling fixed')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirectContains('page=2');

        $post->refresh();
        $this->assertSame('Fixed', $post->title);
        $this->assertSame('spelling fixed', $post->text);
        $this->assertSame($this->user->id, $post->update_user_id);
        $this->assertSame(1, $this->topic->posts()->count());
    }

    #[Test]
    public function an_edit_cannot_empty_the_post(): void
    {
        $post = $this->recentPostByUser();

        Livewire::actingAs($this->user)
            ->test(PostCompose::class, ['topic' => $this->topic, 'post' => $post])
            ->set('text', '')
            ->call('save')
            ->assertHasErrors(['text' => 'required']);

        $this->assertSame('speling mistake', $post->fresh()->text);
    }

    #[Test]
    public function someone_else_cannot_save_an_edit_to_the_post(): void
    {
        $post = $this->recentPostByUser();
        $stranger = User::factory()->forTheme()->create();

        Livewire::actingAs($stranger)
            ->test(PostCompose::class, ['topic' => $this->topic, 'post' => $post])
            ->set('text', 'not mine')
            ->call('save')
            ->assertForbidden();

        $this->assertSame('speling mistake', $post->fresh()->text);
    }

    #[Test]
    public function the_author_cannot_save_an_edit_after_the_edit_window(): void
    {
        $post = $this->recentPostByUser();
        $post->update(['time' => now()->subHour()]);

        Livewire::actingAs($this->user)
            ->test(PostCompose::class, ['topic' => $this->topic, 'post' => $post])
            ->set('text', 'too late')
            ->call('save')
            ->assertForbidden();

        $this->assertSame('speling mistake', $post->fresh()->text);
    }

    #[Test]
    public function an_edit_mentions_only_names_it_adds(): void
    {
        $alice = User::factory()->forTheme()->create(['username' => 'alice']);
        $bob = User::factory()->forTheme()->create(['username' => 'bob']);
        $post = $this->recentPostByUser('hello @alice');
        $alice->addMention($post);

        Livewire::actingAs($this->user)
            ->test(PostCompose::class, ['topic' => $this->topic, 'post' => $post])
            ->set('text', 'hello @alice and @bob')
            ->call('save');

        $this->assertSame(1, $alice->mentions()->count());
        $this->assertSame(1, $bob->mentions()->where('post_id', $post->id)->count());
    }

    #[Test]
    public function a_new_post_mentions_each_name_once(): void
    {
        $bob = User::factory()->forTheme()->create(['username' => 'bob']);

        Livewire::actingAs($this->user)
            ->test(PostCompose::class, ['topic' => $this->topic])
            ->set('text', '@bob are you there? @bob?')
            ->call('save');

        $this->assertSame(1, $bob->mentions()->count());
    }

    #[Test]
    public function the_sections_moderator_and_an_admin_can_save_an_edit_to_an_old_post(): void
    {
        $post = $this->recentPostByUser();
        $post->update(['time' => now()->subWeek()]);
        $moderator = $this->topic->section->moderator;
        $admin = User::factory()->forTheme()->create(['administrator' => true]);

        foreach (['by the moderator' => $moderator, 'by an admin' => $admin] as $text => $editor) {
            Livewire::actingAs($editor)
                ->test(PostCompose::class, ['topic' => $this->topic, 'post' => $post])
                ->set('text', $text)
                ->call('save')
                ->assertHasNoErrors();

            $this->assertSame($text, $post->fresh()->text);
            $this->assertSame($editor->id, $post->fresh()->update_user_id);
        }
    }

    #[Test]
    public function editing_labels_the_first_tab_edit_and_offers_cancel(): void
    {
        $post = $this->recentPostByUser();

        Livewire::actingAs($this->user)
            ->test(PostCompose::class, ['topic' => $this->topic, 'post' => $post])
            ->assertSeeHtml('wire:click="showCompose">Edit</a>')
            ->assertSeeHtml('wire:click="cancel">Cancel</button>');

        Livewire::actingAs($this->user)
            ->test(PostCompose::class, ['topic' => $this->topic])
            ->assertSeeHtml('wire:click="showCompose">Compose</a>')
            ->assertDontSeeHtml('wire:click="cancel"');
    }

    #[Test]
    public function cancel_puts_the_post_back_and_tells_the_page_to_show_it(): void
    {
        $post = $this->recentPostByUser();

        Livewire::actingAs($this->user)
            ->test(PostCompose::class, ['topic' => $this->topic, 'post' => $post])
            ->set('title', 'Half-finished')
            ->set('text', '')
            ->call('save')
            ->assertHasErrors('text')
            ->call('showPreview')
            ->call('cancel')
            ->assertHasNoErrors()
            ->assertSet('title', 'Typo')
            ->assertSet('text', 'speling mistake')
            ->assertSet('tab', PostCompose::TAB_COMPOSE)
            ->assertDispatched('post-edit-cancelled', postId: $post->id);

        $this->assertSame('speling mistake', $post->fresh()->text);
    }

    #[Test]
    public function the_delete_button_shows_only_when_a_delete_form_is_given(): void
    {
        $post = $this->recentPostByUser();

        Livewire::actingAs($this->user)
            ->test(PostCompose::class, ['topic' => $this->topic, 'post' => $post])
            ->assertDontSeeHtml('form="post-'.$post->id.'-delete"');

        Livewire::actingAs($this->user)
            ->test(PostCompose::class, ['topic' => $this->topic, 'post' => $post, 'deleteForm' => "post-{$post->id}-delete"])
            ->assertSeeHtml('form="post-'.$post->id.'-delete"');
    }

    #[Test]
    public function a_post_with_no_text_can_be_edited_and_cancelled(): void
    {
        $post = $this->recentPostByUser();
        $post->forceFill(['title' => null, 'text' => null])->save();

        Livewire::actingAs($this->user)
            ->test(PostCompose::class, ['topic' => $this->topic, 'post' => $post])
            ->assertSet('title', '')
            ->assertSet('text', '')
            ->set('text', 'typed something')
            ->call('cancel')
            ->assertSet('text', '')
            ->set('text', 'now with words')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect();

        $this->assertSame('now with words', $post->fresh()->text);
    }

    #[Test]
    public function formatting_help_is_an_ordinary_link_not_muted_text(): void
    {
        Livewire::actingAs($this->user)
            ->test(PostCompose::class, ['topic' => $this->topic])
            ->assertSeeHtml('<a tabindex="0" class="small" role="button"')
            ->assertSeeHtml('title="Formatting Help"')
            ->assertDontSeeHtml('class="small text-muted"');
    }
}
