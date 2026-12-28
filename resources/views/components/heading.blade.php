<h1 class="display-4">
    {!! Str::inlineMarkdown($heading) !!}
    @if (filled($icon))
    <span style="opacity: 0.2">{{ $icon }}</span>
    @endif
</h1>

@if (filled($lead))
    <span class="fs-6">
        {!! \App\Helpers\NxCodeHelper::nxDecode($lead) !!}
    </span>
@endif

@if (filled($introduction))
    {!! App\Helpers\NxCodeHelper::nxDecode($introduction) !!}
@endif

{{ $slot }}
<hr>
