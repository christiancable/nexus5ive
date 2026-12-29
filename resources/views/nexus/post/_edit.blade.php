{{--
    Editing a post uses the same editor as writing one.
    Moderators edit inside a panel whose header says whose post it is and when it was written;
    authors editing their own latest post get the editor on its own.
--}}
@php
    $moderating = $moderating ?? false;
    $deleteForm = ($allowDelete ?? false) ? "post-{$post->id}-delete" : null;
    $editor = ['topic' => $post->topic, 'post' => $post, 'deleteForm' => $deleteForm];
@endphp

@if ($moderating)
    <div class="card border-primary mt-3 mb-3" data-test="post-{{ $post->id }}-moderator-panel">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-1">
            <div>
                @if ($anonymous ?? false)
                    Unknown User
                @else
                    <x-profile-link :user="$post->author"/> <span class="text-muted">&ndash;</span> {{ $post->popname }}
                @endif
            </div>
            <small class="text-muted">Posted {{ $post->displayTime($anonymous ?? false) }}</small>
        </div>
        <div class="card-body pb-0">
            @livewire('post-compose', $editor, key('post-edit-'.$post->id))
        </div>
    </div>
@else
    @livewire('post-compose', $editor, key('post-edit-'.$post->id))
@endif

@if ($deleteForm)
    <form id="{{ $deleteForm }}" action="{{ route('posts.destroy', ['post' => $post->id]) }}" method="POST" class="d-none">
        @csrf
        @method('DELETE')
    </form>
@endif
