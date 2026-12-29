{{--
    A record shown with View and Edit tabs, switched from the cog menu.
    The Edit tab opens by itself when the record's form came back with validation errors.

    id:             unique on the page, such as "topic-12"; the tabs and panes are named after it
    error-bag:      the record's error bag, such as "topicUpdate12"
    force-cog-menu: show the cog menu without the page's edit toggle (an author editing their own post)
--}}
@props(['id', 'errorBag', 'forceCogMenu' => null])
@php
    $editing = $errors->getBag($errorBag)->any();
@endphp
<div id="{{ $id }}" {{ $attributes }}>
    @include('nexus.shared._tabtop', [
        'forceCogMenu' => $forceCogMenu ? '' : null,
        'viewTabId' => "{$id}-tab-view",
        'viewTabLink' => "#{$id}-view",
        'editTabId' => "{$id}-tab-edit",
        'editTabLink' => "#{$id}-edit",
        'editing' => $editing,
    ])

    <div class="tab-content" id="{{ $id }}-tabContent">
        <div @class(['tab-pane fade', 'show active' => ! $editing]) id="{{ $id }}-view" role="tabpanel" aria-labelledby="{{ $id }}-tab-view">
            {{ $view }}
        </div>
        <div @class(['tab-pane fade', 'show active' => $editing]) id="{{ $id }}-edit" role="tabpanel" aria-labelledby="{{ $id }}-tab-edit">
            {{ $edit }}
        </div>
    </div>
</div>
