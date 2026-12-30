{{-- the moderator of the parent can edit the sub sections here --}}
@foreach ($section->sections as $subSection)
    @if ($moderator)
        @include('nexus.section._moderate', compact('subSection', 'potentialModerators', 'moveDestinations'))
    @else
        @include('nexus.section._view', $subSection)
    @endif
@endforeach
