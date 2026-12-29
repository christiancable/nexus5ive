<?php
// section moderators and admins see the moderation controls
$moderator = Auth::user()->canModerate($section);
$canStartTopic = Auth::user()->can('create', [App\Models\Topic::class, $section]);
?>
@extends('nexus.layouts.master')

@section('meta')
<title>{{$section->title}}</title>
@endsection

@section('breadcrumbs')
@include('nexus._breadcrumbs', $breadcrumbs)
@endsection 

@section('content')

<div class="container">

    {{-- The Edit switch and the New topic button share the row above the heading --}}
    @if ($moderator || $canStartTopic)
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
            <div>
                @if ($moderator)
                    @include('nexus.shared._editToggle', ['label' => 'Edit'])
                @endif
            </div>
            @if ($canStartTopic)
                <button type="button" class="btn btn-outline-primary mb-3" data-bs-toggle="collapse" data-bs-target="#new-topic"
                    aria-expanded="{{ $errors->getBag('topicCreate')->any() ? 'true' : 'false' }}" aria-controls="new-topic" data-test="new-topic-button">
                    <x-heroicon-s-plus class="icon_mini me-1" aria-hidden="true" />New topic
                </button>
            @endif
        </div>
    @endif

    {{-- Section Heading --}}
    @if ($moderator)
        @include('nexus.section-heading._moderate', $section)
        
    @else
        <x-heading heading="{{ $section->title }}" lead="{{ $section->intro }}">
            Moderated by: <x-profile-link :user="$section->moderator" />
        </x-heading>
    @endif 

    {{-- Topics - start a new topic --}}
    <?php unset($topic); ?>
    @if ($canStartTopic)
        @include('nexus.sections._new-topic', ['section' => $section, 'isModerator' => $moderator])
    @endif
    

    {{-- Topics --}}
    @if (count($topics) > 0)
        @foreach ($topics as $topic)
            @if ($moderator)
                @include('nexus.topic._moderate', compact('topic', 'moderatedSections'))
            @else
                @include('nexus.topic._view', $topic)
            @endif
        @endforeach

        {{ $topics->links() }}
    @endif

    {{-- Sub Sections --}}
    @if (count($section->sections) > 0)
        @include('nexus.sections._subsections', [$section, $moderator, $potentialModerators, $moveDestinations])
    @endif

    @if ($moderator)
        @include('nexus.sections._add-section', [$section])
    @endif
    
    
    </div>
</div>
@endsection
