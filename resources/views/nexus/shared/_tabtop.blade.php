<ul class="nav nav-pills justify-content-end mb-1 cog-menu {{ $forceCogMenu ?? 'd-none' }}">

    <li class="nav-item dropdown">
        <a class="nav-link dropdown-toggle" data-bs-toggle="dropdown" href="#" role="button" aria-haspopup="true"
            aria-expanded="false">
            <x-heroicon-o-cog-6-tooth class="icon_mini" aria-hidden="true" /><span class="visually-hidden">Settings</span>
        </a>

        <div class="dropdown-menu dropdown-menu-end">

            {{-- Bootstrap hides the pane of whichever link is active, so one must match the pane showing --}}
            <a @class(['dropdown-item', 'active' => ! $editing]) href="{{ $viewTabLink }}" id="{{ $viewTabId }}" data-bs-toggle="tab"
                role="tab" aria-controls="{{ ltrim($viewTabLink, '#') }}" aria-selected="{{ $editing ? 'false' : 'true' }}">View</a>

            <a @class(['dropdown-item', 'active' => $editing]) href="{{ $editTabLink }}" id="{{ $editTabId }}" data-bs-toggle="tab"
                role="tab" aria-controls="{{ ltrim($editTabLink, '#') }}" aria-selected="{{ $editing ? 'true' : 'false' }}">Edit</a>

        </div>
    </li>

</ul>
