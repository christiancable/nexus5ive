{{--
    A panel's settings, folded away behind a toggle (#726): New topic, edit topic, edit section and new section
    all use it, so they look and behave the same. The box always starts folded, even when a setting is on.
    It comes back open only when the form returns with an error in one of its own fields, so the error is seen;
    an error elsewhere (the title, say) leaves it folded. Cancel folds it again (cogMenu.js).

    id:     the box's id
    label:  the toggle's words, and the hidden legend that names the box for screen readers
    bag:    the form's error bag
    fields: the error keys of the fields inside the box
    note:   optional words beside the toggle
--}}
@props(['id', 'label', 'bag', 'fields', 'note' => null])
@php
    $open = $bag->hasAny($fields);
@endphp
<p class="mb-2 d-flex flex-wrap align-items-center column-gap-2">
    <button class="btn btn-link px-0 settings-fold-toggle" type="button" data-bs-toggle="collapse" data-bs-target="#{{ $id }}"
        aria-expanded="{{ $open ? 'true' : 'false' }}" aria-controls="{{ $id }}" data-test="settings-toggle">
        <x-heroicon-m-chevron-right @class(['icon_mini me-1 collapse-icon', 'rotate-90' => $open]) aria-hidden="true" />{{ $label }}
    </button>
    @if ($note)
        <small>{{ $note }}</small>
    @endif
</p>
<div @class(['collapse', 'show' => $open]) id="{{ $id }}" data-settings-fold>
    <fieldset {{ $attributes->merge(['class' => 'border rounded p-3 mb-3']) }}>
        <legend class="visually-hidden">{{ $label }}</legend>
        {{ $slot }}
    </fieldset>
</div>
