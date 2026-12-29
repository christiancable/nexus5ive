{{--
    The Order field for a topic or section: a whole number from 0, lower numbers sitting higher in the list.
    It's a number box rather than a fixed list of choices, so whatever order a record has shows, and saves, as it is (#706).

    name:  the field's name, as its form submits it
    id:    the input's id; its help and error are named after it
    value: the current order
    error: the field's validation message, if any
--}}
@props(['name', 'id', 'value' => 0, 'error' => null])
<label class="form-label fw-semibold" for="{{ $id }}">Order</label>
<input type="number" name="{{ $name }}" id="{{ $id }}" min="0" step="1" inputmode="numeric" value="{{ $value }}"
    style="max-width: 8rem" data-test="order-input"
    @class(['form-control', 'is-invalid' => $error])
    aria-describedby="{{ $id }}-help{{ $error ? " {$id}-error" : '' }}">
@if ($error)
    <div id="{{ $id }}-error" class="invalid-feedback">{{ $error }}</div>
@endif
<div id="{{ $id }}-help" class="form-text text-body">Lower numbers sit higher in the list.</div>
