<?php
// section moderators and admins see the moderation controls
$moderator = Auth::user()->canModerate($section);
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

    {{-- Section Heading --}}
    @if ($moderator)
        <section class="d-flex flex-row justify-content-between">
            @include('nexus.shared._editToggle', ['label' => 'Edit'])
        </section>
        @include('nexus.section-heading._moderate', $section)
        
    @else
        <x-heading heading="{{ $section->title }}" lead="{{ $section->intro }}">
            Moderated by: <x-profile-link :user="$section->moderator" />
        </x-heading>
    @endif 

    {{-- Topics - add new topic --}}
    <?php unset($topic); ?>
    @can('create', [App\Models\Topic::class, $section])
        @include('nexus.sections._add-topic', ['section' => $section, 'isModerator' => $moderator])
    @endcan
    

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
