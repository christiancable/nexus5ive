<?php

namespace Tests\Feature\Livewire;

use App\Livewire\PostCompose;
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
        $home = Section::factory()->for($owner, 'moderator')->create(['parent_id' => null]);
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
}
