@extends('nexus.layouts.master')

@section('meta')
    <title>{{ $topic->title }}</title>
@endsection

@section('breadcrumbs')
    @include('nexus._breadcrumbs', $breadcrumbs)
@endsection

@section('content')
    @php
        // section moderators and admins see the moderation controls
        $moderator = Auth::user()->canModerate($topic->section);
    @endphp
    <div class="container">

        <x-heading :heading="$topic->title" :lead="$topic->intro" />

        <section class="d-flex flex-row-reverse justify-content-between">
            @include('nexus.topics._subscribe', compact('topic', 'unsubscribed'))
            @if ($moderator)
                @include('nexus.shared._editToggle', ['label' => 'Moderate'])
            @endif
        </section>
    </div>

    <div class="container">
        <div class="content">
            <?php
            $postsChunk = $posts->simplePaginate(config('nexus.pagination'));
            Auth::user()->removeMentions($postsChunk->items());
            $postsArray = [];
            foreach ($postsChunk as $post) {
                $postsArray[] = $post;
            }
            if (!Auth::user()->viewLatestPostFirst) {
                $postsArray = array_reverse($postsArray);
            }
            ?>

            {{-- show post box --}}
            @if (Auth::user()->viewLatestPostFirst)
                @include('nexus.topics._addpost', compact('postsChunk', 'readonly', 'replyingTo'))
            @endif

            {{-- render posts --}}
            {{-- if the topic is secret but the posts are not anonymous then the user is a moderator  --}}
            @if ($topic->secret)
                @if ($anonymous)
                    <div class="alert alert-danger" role="alert">
                        <p><strong>This topic is anonymous</strong>. However, the Moderator
                            <strong>{{ $topic->section->moderator->username }}</strong> and the BBS administrator are able
                            to see who wrote each post.
                        </p>
                    </div>
                @else
                    <div class="alert alert-danger" role="alert">
                        <p><strong>This topic is anonymous</strong>. You can see who wrote each post because you are
                            privileged. <strong>Please respect people's anonymity</strong>.</p>
                    </div>
                @endif
            @endif

            @forelse($postsArray as $post)
                @php
                    // An author's own latest post opens their editor from its own menu, even when they moderate the section
                    $editableByAuthor = $post->isEditableByAuthor(Auth::user());
                @endphp
                @if ($moderator || $editableByAuthor)
                    @include('nexus.post._moderate', [
                        'post' => $post,
                        'readProgress' => $readProgress,
                        'moderating' => ! $editableByAuthor,
                        'forceCogMenu' => $editableByAuthor,
                        'allowDelete' => $moderator,
                    ])
                @else
                    @include('nexus.post._view', compact('post', 'readProgress', 'anonymous'))
                @endif

            @empty
                <p class="alert alert-warning">No Posts.</p>
            @endforelse

            {{-- show post box --}}
            @if (!Auth::user()->viewLatestPostFirst)
                @include('nexus.topics._addpost', compact('postsChunk', 'readonly', 'replyingTo'))
            @endif
            {!! $postsChunk->render() !!}
        </div>
    </div>

@endsection
