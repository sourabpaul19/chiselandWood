@extends('layouts.admin')
@section('title', 'Reports')

@section('content')
<x-ins.page title="Reports" eyebrow="Insights" :printable="false"
            subtitle="Every report in one place. Headline numbers are live for {{ $fyLabel }} to date; open a report to change the period, export to CSV or print.">
    @foreach($groups as $group => $reports)
        <div class="ins-section-title">{{ $group }}</div>
        <div class="ins-grid ins-g-3">
            @foreach($reports as [$route, $icon, $title, $desc, $metricLabel, $metric])
                <a href="{{ route($route) }}" class="ins-report-card">
                    <div class="top">
                        <span class="ico"><i class="fa-solid {{ $icon }}"></i></span>
                        <h3>{{ $title }}</h3>
                    </div>
                    <p>{{ $desc }}</p>
                    <div class="metric"><small>{{ $metricLabel }}</small><strong>{{ $metric }}</strong></div>
                </a>
            @endforeach
        </div>
    @endforeach
</x-ins.page>
@endsection
