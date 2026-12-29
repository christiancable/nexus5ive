@php
    $composing = $tab === \App\Livewire\PostCompose::TAB_COMPOSE;
    $p = $this->idPrefix();
    $editing = $this->isEditing();
    $submitLabel = $editing ? 'Save changes' : 'Add Comment';
@endphp
{{-- Livewire disables the submit buttons while the post is being sent --}}
<form method="POST" wire:submit.prevent="save">
    <!-- Nav tabs -->
    <ul class="nav nav-tabs mb-3" id="{{ $p }}myTab" role="tablist">
        <li class="nav-item">
            <a @class(['nav-link', 'active' => $composing]) id="{{ $p }}compose-tab" href="#{{ $p }}postEdit" role="tab"
                aria-controls="{{ $p }}postEdit" aria-selected="{{ $composing ? 'true' : 'false' }}" wire:click="showCompose">{{ $editing ? 'Edit' : 'Compose' }}</a>
        </li>
        <li class="nav-item">
            <a @class(['nav-link', 'active' => ! $composing]) id="{{ $p }}preview-tab" href="#{{ $p }}postPreview" role="tab"
                aria-controls="{{ $p }}postPreview" aria-selected="{{ $composing ? 'false' : 'true' }}" wire:click="showPreview">Preview</a>
        </li>
    </ul>

    <!-- Tab panes -->
    <div class="tab-content">
        
        <div role="tabpanel" @class(['tab-pane', 'active' => $composing]) id="{{ $p }}postEdit">
            <div class="mb-3">
                <input class="form-control" placeholder="Subject" id="{{ $p }}title" name="title" type="text" wire:model="title" />
            </div>

            <div class="mb-3">
                <textarea class="form-control" id="{{ $p }}text" name="text" cols="50" rows="10" wire:model="text"
                    ref="text"></textarea>
            </div>

            
        

            @error('text')
            <div class="alert alert-danger">
                <p>(╯°□°）╯︵ ┻━┻</p>
                <p>{!! __('nexus.validation.post.empty') !!}</p>
            </div>

            @enderror


        </div>


        <div role="tabpanel" @class(['tab-pane', 'active' => ! $composing]) id="{{ $p }}postPreview">
            <div class="card mb-3">
                <div class="card-body">
                    <p class="card-text">
                        {!! $postPreview !!}
                    </p>
                </div>
            </div>

        </div>
    </div>

    <!-- buttons and help - medium screens and above -->
    <div class="d-none d-md-flex justify-content-between">
        @if ($editing)
            <div class="mb-3 d-flex gap-2">
                <input class="btn btn-primary" type="submit" value="{{ $submitLabel }}" />
                <button type="button" class="btn btn-outline-primary" wire:click="cancel">Cancel</button>
            </div>
        @else
            <div class="mb-3">
                <input dusk="addCommentBtn" class="btn btn-primary form-control" type="submit" value="{{ $submitLabel }}" />
            </div>
        @endif

        <div class="d-flex align-items-start gap-3">
            {{-- an ordinary link, as in the intro editor: muted text doesn't read as something to press --}}
            <a tabindex="0" class="small" role="button" data-bs-html="true" data-bs-placement="left" data-test="formatting-help"
                data-bs-toggle="popover" data-bs-trigger="focus" title="Formatting Help" data-bs-content="{!! $help !!}">
                Formatting help
            </a>
            @if ($deleteForm)
                <x-ui.button variant="danger" type="submit" form="{{ $deleteForm }}">
                    <x-heroicon-s-trash class="icon_mini me-1" aria-hidden="true" />Delete
                </x-ui.button>
            @endif
        </div>
    </div>

    <!-- buttons and help - below medium screens -->
    <div class="d-md-none">
        @if ($editing)
            <div class="mb-3 d-flex gap-2">
                <input class="btn btn-primary" type="submit" value="{{ $submitLabel }}" />
                <button type="button" class="btn btn-outline-primary" wire:click="cancel">Cancel</button>
            </div>
        @else
            <div class="mb-3">
                <input class="btn btn-primary form-control" type="submit" value="{{ $submitLabel }}" />
            </div>
        @endif
    </div>

    <div class="d-md-none">
        <p>
            <a data-bs-toggle="collapse" href="#{{ $p }}collapseExample" role="button" aria-expanded="false"
                aria-controls="{{ $p }}collapseExample">
                <x-heroicon-m-chevron-right class="icon_mini me-1"/>
                Formatting help
            </a>
        </p>
        <div class="collapse" id="{{ $p }}collapseExample">
            <div class="card card-body mb-4">{!! $help !!}</div>
        </div>
        @if ($deleteForm)
            <div class="mb-3">
                <x-ui.button variant="danger" type="submit" form="{{ $deleteForm }}">
                    <x-heroicon-s-trash class="icon_mini me-1" aria-hidden="true" />Delete
                </x-ui.button>
            </div>
        @endif
    </div>
</form>