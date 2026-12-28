@php
    $composing = $tab === \App\Livewire\PostCompose::TAB_COMPOSE;
@endphp
{{-- Livewire disables the submit buttons while the post is being sent --}}
<form method="POST" wire:submit.prevent="save">
    <!-- Nav tabs -->
    <ul class="nav nav-tabs mb-3" id="myTab" role="tablist">
        <li class="nav-item">
            <a @class(['nav-link', 'active' => $composing]) id="compose-tab" href="#postEdit" role="tab"
                aria-controls="postEdit" aria-selected="{{ $composing ? 'true' : 'false' }}" wire:click="showCompose">Compose</a>
        </li>
        <li class="nav-item">
            <a @class(['nav-link', 'active' => ! $composing]) id="preview-tab" href="#postPreview" role="tab"
                aria-controls="postPreview" aria-selected="{{ $composing ? 'false' : 'true' }}" wire:click="showPreview">Preview</a>
        </li>
    </ul>

    <!-- Tab panes -->
    <div class="tab-content">
        
        <div role="tabpanel" @class(['tab-pane', 'active' => $composing]) id="postEdit">
            <div class="mb-3">
                <input class="form-control" placeholder="Subject" id="title" name="title" type="text" wire:model="title" />
            </div>

            <div class="mb-3">
                <textarea class="form-control" id="text" name="text" cols="50" rows="10" wire:model="text"
                    ref="text"></textarea>
            </div>

            
        

            @error('text')
            <div class="alert alert-danger">
                <p>(╯°□°）╯︵ ┻━┻</p>
                <p>{!! __('nexus.validation.post.empty') !!}</p>
            </div>

            @enderror


        </div>


        <div role="tabpanel" @class(['tab-pane', 'active' => ! $composing]) id="postPreview">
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
        <div class="mb-3">
            <input dusk="addCommentBtn" class="btn btn-primary form-control" type="submit" value="Add Comment" />
        </div>

        <a tabindex="0" class="small text-muted" role="button" data-bs-html="true" data-bs-placement="left"
            data-bs-toggle="popover" data-bs-trigger="focus" title="Formating Help" data-bs-content="{!! $help !!}">
            Formatting Help
        </a>
    </div>

    <!-- buttons and help - below medium screens -->
    <div class="d-md-none">
        <div class="mb-3">
            <input class="btn btn-primary form-control" type="submit" value="Add Comment" />
        </div>
    </div>

    <div class="d-md-none">
        <p>
            <a data-bs-toggle="collapse" href="#collapseExample" role="button" aria-expanded="false"
                aria-controls="collapseExample">
                <x-heroicon-m-chevron-right class="icon_mini me-1"/>
                Formatting Help
            </a>
        </p>
        <div class="collapse" id="collapseExample">
            <div class="card card-body mb-4">{!! $help !!}</div>
        </div>
    </div>
</form>