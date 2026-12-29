{{--
    The cog above a record: one button that switches its edit form on and off (resources/js/modules/cogMenu.js).
    It stays highlighted while the form is showing.
--}}
<ul class="nav nav-pills justify-content-end mb-1 cog-menu {{ $forceCogMenu ?? 'd-none' }}">
    <li class="nav-item">
        <button type="button" @class(['nav-link', 'active' => $editing]) id="{{ $editTabId }}"
            data-edit-toggle data-view-pane="{{ $viewPaneId }}" data-edit-pane="{{ $editPaneId }}"
            aria-controls="{{ $editPaneId }}" aria-pressed="{{ $editing ? 'true' : 'false' }}" title="Edit">
            <x-heroicon-o-cog-6-tooth class="icon_mini" aria-hidden="true" /><span class="visually-hidden">Edit</span>
        </button>
    </li>
</ul>
