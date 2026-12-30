<x-moderate-tabs :id="'section-heading-'.$section->id" :error-bag="'sectionUpdate'.$section->id">
    <x-slot:view>
        <x-heading heading="{{ $section->title }}" lead="{{ $section->intro }}">
            Moderated by: <x-profile-link :user="$section->moderator" />
        </x-heading>
    </x-slot:view>
    <x-slot:edit>
        @include('nexus.section._edit', ['editedSection' => $section, 'tabsId' => 'section-heading-'.$section->id])
    </x-slot:edit>
</x-moderate-tabs>
