<x-moderate-tabs :id="'topic-'.$topic->id" :error-bag="'topicUpdate'.$topic->id">
    <x-slot:view>
        @include('nexus.topic._view', $topic)
    </x-slot:view>
    <x-slot:edit>
        @include('nexus.topic._edit', [$topic, $moderatedSections])
    </x-slot:edit>
</x-moderate-tabs>
