@extends('nexus.layouts.master')

@section('meta')
    <title>Moderation</title>
@endsection

@section('breadcrumbs')
    @include('nexus._breadcrumbs', $breadcrumbs)
@endsection

@section('content')
    <div class="container my-4">

        <x-heading heading="Moderation">
            <x-slot:icon>
                <x-heroicon-s-flag class="icon_large me-1" aria-hidden="true" />
            </x-slot>
        </x-heading>

        <ul class="nav nav-pills mb-2 card flex-row align-items-center py-2 px-2">
            <li class="nav-item">
                <a class="nav-link {{ request('status') ? '' : 'active bg-primary text-white' }}"
                   href="{{ route('reports.index') }}" data-test="report-filter-all">
                    All
                </a>
            </li>
            @foreach (\App\Enums\ReportStatus::cases() as $status)
                @php($key = $status->value)
                @php($label = $status->label())
                <li class="nav-item">
                    <a class="nav-link {{ request('status') === $key ? 'active bg-primary text-white' : '' }}"
                       href="{{ route('reports.index', ['status' => $key]) }}" data-test="report-filter-{{ $key }}">
                        {{ $label }}
                        <span class="badge bg-light text-secondary">
                            {{ $totals[$key] ?? 0 }}
                        </span>
                    </a>
                </li>
            @endforeach
        </ul>



        @foreach ($reports as $report)
            <x-content-report :report="$report" />
        @endforeach

        <div>
            {{ $reports->links() }}
        </div>
    </div>
@endsection
