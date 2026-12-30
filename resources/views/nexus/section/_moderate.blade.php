<x-moderate-tabs :id="'section-'.$subSection->id" :error-bag="'sectionUpdate'.$subSection->id" class="card border-0 bg-transparent">
    <x-slot:view>
        @include('nexus.section._view', $subSection)
    </x-slot:view>
    <x-slot:edit>
        @include('nexus.section._edit', ['editedSection' => $subSection, 'tabsId' => 'section-'.$subSection->id])
    </x-slot:edit>
</x-moderate-tabs>
