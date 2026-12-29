<?php

namespace App\Livewire;

use App\Helpers\BoilerplateHelper;
use App\Helpers\NxCodeHelper;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * A Write | Preview editor for an introduction (a topic's, for example), used inside an ordinary form.
 * It doesn't save anything: its textarea is submitted with the form around it.
 */
class IntroEditor extends Component
{
    public const TAB_WRITE = 'write';

    public const TAB_PREVIEW = 'preview';

    /**
     * Name of the textarea, as the surrounding form submits it.
     */
    #[Locked]
    public string $name = 'intro';

    /**
     * Id of the textarea; the tabs and panes are named after it.
     */
    #[Locked]
    public string $inputId = 'intro';

    #[Locked]
    public string $label = 'Introduction';

    /**
     * A line under the editor saying where the text shows.
     */
    #[Locked]
    public string $hint = '';

    #[Locked]
    public int $rows = 5;

    /**
     * The validation message for this field from the surrounding form's error bag, if any.
     */
    #[Locked]
    public ?string $error = null;

    public string $text = '';

    /**
     * The text the editor opened with, put back by revert().
     */
    #[Locked]
    public string $initialText = '';

    /**
     * Which tab is showing: TAB_WRITE or TAB_PREVIEW.
     */
    public string $tab = self::TAB_WRITE;

    public string $preview = '';

    /**
     * Takes the starting text as value, not text: Livewire would assign a parameter named after the
     * property before mount() runs. Null (an empty field flashed back by old() after a failed submit) starts empty.
     */
    public function mount(?string $value = null): void
    {
        $this->text = $value ?? '';
        $this->initialText = $this->text;
    }

    /**
     * Puts back the text the editor opened with, as Cancel does for the rest of its form.
     */
    #[On('intro-editor-revert')]
    public function revert(string $inputId): void
    {
        if ($inputId !== $this->inputId) {
            return;
        }

        $this->text = $this->initialText;
        $this->tab = self::TAB_WRITE;
    }

    public function render(): View
    {
        return view('livewire.intro-editor', [
            'formattingHelp' => BoilerplateHelper::formattingHelp(),
        ]);
    }

    public function showWrite(): void
    {
        $this->tab = self::TAB_WRITE;
    }

    public function showPreview(): void
    {
        $this->preview = NxCodeHelper::nxDecode($this->text);
        $this->tab = self::TAB_PREVIEW;
    }
}
