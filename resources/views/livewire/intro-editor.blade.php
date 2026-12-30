@php
    $writing = $tab === \App\Livewire\IntroEditor::TAB_WRITE;
    $id = $inputId;
@endphp
{{-- Both panes stay in the page, so the textarea is submitted with the form whichever tab is showing --}}
<div class="mb-3" data-intro-editor="{{ $id }}">
    <label class="form-label fw-semibold" for="{{ $id }}">{{ $label }}</label>

    <ul class="nav nav-tabs mb-2" role="tablist">
        <li class="nav-item" role="presentation">
            <button type="button" role="tab" @class(['nav-link', 'active' => $writing]) id="{{ $id }}-write-tab"
                aria-controls="{{ $id }}-write" aria-selected="{{ $writing ? 'true' : 'false' }}" wire:click="showWrite">Write</button>
        </li>
        <li class="nav-item" role="presentation">
            <button type="button" role="tab" @class(['nav-link', 'active' => ! $writing]) id="{{ $id }}-preview-tab"
                aria-controls="{{ $id }}-preview" aria-selected="{{ $writing ? 'false' : 'true' }}" wire:click="showPreview">Preview</button>
        </li>
    </ul>

    <div class="tab-content">
        <div role="tabpanel" @class(['tab-pane', 'active' => $writing]) id="{{ $id }}-write" aria-labelledby="{{ $id }}-write-tab">
            <textarea name="{{ $name }}" id="{{ $id }}" rows="{{ $rows }}" wire:model="text"
                @class(['form-control', 'is-invalid' => $error])
                aria-describedby="{{ $id }}-hint{{ $error ? " {$id}-error" : '' }}">{{ $text }}</textarea>
            @if ($error)
                <div id="{{ $id }}-error" class="invalid-feedback">{{ $error }}</div>
            @endif
        </div>

        <div role="tabpanel" @class(['tab-pane', 'active' => ! $writing]) id="{{ $id }}-preview" aria-labelledby="{{ $id }}-preview-tab">
            <div class="card">
                <div class="card-body">
                    @if (trim($text) === '')
                        <p class="card-text fst-italic">Nothing to preview yet.</p>
                    @else
                        <div class="card-text">{!! $preview !!}</div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    {{-- Formatting help as in the post editor: a popover from medium screens up, a fold-out card below --}}
    <div id="{{ $id }}-hint" class="form-text text-body">
        {{ $hint }} Formatted like a post.
        <a tabindex="0" class="d-none d-md-inline" role="button" data-bs-html="true" data-bs-placement="right"
            data-bs-toggle="popover" data-bs-trigger="focus" title="Formatting Help" data-bs-content="{{ $formattingHelp }}">Formatting help</a>
        <a href="#{{ $id }}-help" class="d-md-none" data-bs-toggle="collapse" role="button" aria-expanded="false" aria-controls="{{ $id }}-help">Formatting help</a>
    </div>
    <div class="collapse d-md-none" id="{{ $id }}-help" wire:ignore.self>
        <div class="card card-body mt-2">{!! $formattingHelp !!}</div>
    </div>
</div>
