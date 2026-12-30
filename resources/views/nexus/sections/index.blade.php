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

    @if ($moderator)
        @include('nexus.shared._editToggle', ['label' => 'Edit'])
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

    {{-- Add a section: after the topics, before the sections already inside --}}
    @if ($moderator)
        @include('nexus.sections._new-section', compact('section', 'potentialModerators'))
    @endif

    {{-- Sub Sections --}}
    @if (count($section->sections) > 0)
        @include('nexus.sections._subsections', [$section, $moderator, $potentialModerators, $moveDestinations])
    @endif

    
    
    </div>
</div>
@endsection
