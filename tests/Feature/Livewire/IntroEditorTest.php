<?php

namespace Tests\Feature\Livewire;

use App\Livewire\IntroEditor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class IntroEditorTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
    }

    #[Test]
    public function it_starts_on_write_with_the_given_text_in_a_named_textarea(): void
    {
        Livewire::actingAs($this->user)
            ->test(IntroEditor::class, ['name' => 'intro', 'inputId' => 'new-topic-intro', 'value' => 'Hello'])
            ->assertSet('tab', IntroEditor::TAB_WRITE)
            ->assertSeeHtml('name="intro"')
            ->assertSeeHtml('id="new-topic-intro"')
            ->assertSee('Hello');
    }

    #[Test]
    public function a_null_value_starts_empty(): void
    {
        Livewire::actingAs($this->user)
            ->test(IntroEditor::class, ['value' => null])
            ->assertSet('text', '');
    }

    #[Test]
    public function preview_renders_the_text_as_formatted(): void
    {
        Livewire::actingAs($this->user)
            ->test(IntroEditor::class)
            ->set('text', 'some **bold** text')
            ->call('showPreview')
            ->assertSet('tab', IntroEditor::TAB_PREVIEW)
            ->assertSeeHtml('<strong>bold</strong>')
            ->call('showWrite')
            ->assertSet('tab', IntroEditor::TAB_WRITE);
    }

    #[Test]
    public function preview_of_nothing_says_so(): void
    {
        Livewire::actingAs($this->user)
            ->test(IntroEditor::class)
            ->call('showPreview')
            ->assertSee('Nothing to preview yet.');
    }

    #[Test]
    public function the_textarea_stays_in_the_form_while_previewing(): void
    {
        Livewire::actingAs($this->user)
            ->test(IntroEditor::class, ['name' => 'intro'])
            ->set('text', 'Still here')
            ->call('showPreview')
            ->assertSeeHtml('name="intro"');
    }

    #[Test]
    public function a_validation_message_marks_the_field_invalid(): void
    {
        Livewire::actingAs($this->user)
            ->test(IntroEditor::class, ['inputId' => 'new-topic-intro', 'error' => 'Write a short introduction.'])
            ->assertSeeHtml('is-invalid')
            ->assertSee('Write a short introduction.');
    }

    #[Test]
    public function revert_puts_back_the_text_it_opened_with(): void
    {
        Livewire::actingAs($this->user)
            ->test(IntroEditor::class, ['inputId' => 'topicUpdate1-intro', 'value' => 'Saved intro'])
            ->set('text', 'Half typed')
            ->call('showPreview')
            ->dispatch('intro-editor-revert', inputId: 'topicUpdate1-intro')
            ->assertSet('text', 'Saved intro')
            ->assertSet('tab', IntroEditor::TAB_WRITE);
    }

    #[Test]
    public function revert_for_another_editor_leaves_this_one_alone(): void
    {
        Livewire::actingAs($this->user)
            ->test(IntroEditor::class, ['inputId' => 'topicUpdate1-intro', 'value' => 'Saved intro'])
            ->set('text', 'Half typed')
            ->dispatch('intro-editor-revert', inputId: 'topicUpdate2-intro')
            ->assertSet('text', 'Half typed');
    }
}
