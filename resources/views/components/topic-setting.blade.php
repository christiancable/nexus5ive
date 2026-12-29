{{--
    One of a topic's on/off settings as a labelled switch, with the line that explains it.
    The new topic and edit topic forms both use it, so the wording is the same in both.
    A hidden 0 goes with the switch, so turning it off is submitted too.

    setting: readonly, sticky or secret
    name:    the field's name, as its form submits it
    id:      the switch's id; its help is named after it
    checked: whether it's on
--}}
@props(['setting', 'name', 'id', 'checked' => false])
@php
    [$label, $help] = [
        'readonly' => ['Read only', 'Only moderators can post. Use this to close a topic.'],
        'sticky' => ['Pinned', 'Keep this topic at the top of the section.'],
        'secret' => ['Anonymous', 'Posts in this topic don\'t show who wrote them. This can\'t be changed once the topic starts.'],
    ][$setting];
@endphp
{{-- the hidden 0 sits inside the wrapper: Bootstrap clears a legend's float only on the element straight after it --}}
<div class="form-check form-switch mb-3">
    <input type="hidden" name="{{ $name }}" value="0">
    <input class="form-check-input" type="checkbox" role="switch" value="1" name="{{ $name }}" id="{{ $id }}"
        aria-describedby="{{ $id }}-help" @checked($checked)>
    <label class="form-check-label fw-semibold" for="{{ $id }}">{{ $label }}</label>
    <div id="{{ $id }}-help" class="form-text text-body mt-0">{{ $help }}</div>
</div>
