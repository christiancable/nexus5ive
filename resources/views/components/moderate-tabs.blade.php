{{--
    A record shown with a view and an edit form, switched by the cog button above it.
    The edit form opens by itself when it came back with validation errors.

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
        'editTabId' => "{$id}-tab-edit",
        'viewPaneId' => "{$id}-view",
        'editPaneId' => "{$id}-edit",
        'editing' => $editing,
    ])

    <div class="tab-content" id="{{ $id }}-tabContent">
        <div @class(['tab-pane fade', 'show active' => ! $editing]) id="{{ $id }}-view">
            {{ $view }}
        </div>
        <div @class(['tab-pane fade', 'show active' => $editing]) id="{{ $id }}-edit" aria-labelledby="{{ $id }}-tab-edit">
            {{ $edit }}
        </div>
    </div>
</div>
