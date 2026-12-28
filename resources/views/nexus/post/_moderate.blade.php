<x-moderate-tabs :id="'post-'.$post->id" :error-bag="'postUpdate'.$post->id" :force-cog-menu="$forceCogMenu ?? false">
    <x-slot:view>
        @include('nexus.post._view', $post)
    </x-slot:view>
    <x-slot:edit>
        @include('nexus.post._edit', [$post, $allowDelete])
    </x-slot:edit>
</x-moderate-tabs>
