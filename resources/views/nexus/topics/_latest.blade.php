<?php
$status = \App\Helpers\ViewHelper::topicStatus(Auth::user(), $topic);

// author display
$authorUrl = action('App\Http\Controllers\Nexus\UserController@show', ['user' => $topic->most_recent_post->author->username]);
$authorName = $topic->most_recent_post->author->username;
        
// remove the spoilers
$pattern = '/\[spoiler-\](.*)\[-spoiler\]/iU';
$unspoiled = preg_replace($pattern, 'XXXXXX', $topic->most_recent_post->text);

$replyLink = action('App\Http\Controllers\Nexus\TopicController@show', [
    'topic' => $topic->id,
    'reply' => true
]);

// links
$sectionLink = action('App\Http\Controllers\Nexus\SectionController@show', ['section' => $topic->section->id]);
$topicLink = action('App\Http\Controllers\Nexus\TopicController@show', ['topic' => $topic->id]);
?>


<div class="card mb-3">
        <div class="card-header position-relative">
        @if($topic->isPinned())
            <x-heroicon-s-bookmark class="icon_large text-warning position-absolute top-0 end-0 mt-2 me-2" title="Pinned" data-test="pinned-icon" />
        @endif
        <x-topic-heading title="{{ $topic->title }}" :link=$topicLink :status=$status />
        
        <small class="card-subtitle mb-2 text-muted">
            Latest post {{ $topic->most_recent_post->time?->diffForHumans() ?? 'Date unknown' }} by
            @if ($topic->secret)
                <strong>Anonymous</strong>
            @else
                <x-profile-link :url=$authorUrl :username=$authorName />
            @endif
            in 
            <a href="{{$sectionLink}}">{{$topic->section->title}}</a>
        </small>
        </div>
        @if($status->isSubscribed())
            <div class="card-body">
                    <p class="card-text text-muted">
                        <em>{!! substr(strip_tags(App\Helpers\NxCodeHelper::nxDecode($unspoiled)), 0, 140) !!}</em>&hellip;
                    </p>
                    @can('create', [App\Models\Post::class, $topic])
                    <footer class="d-flex justify-content-end">
                        <a href="{{$replyLink}}" class="btn btn-primary"> Reply </a>
                    </footer>
                    @endcan
            </div>
        @endif 
</div>

