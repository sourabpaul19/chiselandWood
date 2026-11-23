@extends('web.layout')
@section('title', $job->title . ' - Careers')
@section('description', $job->summaryText())

@section('content')
<section class="page-hero">
    <div class="wrap">
        <div class="crumbs"><a href="{{ route('home') }}">Home</a> / <a href="{{ route('web.careers') }}">Careers</a> / {{ $job->title }}</div>
        <span class="eyebrow">{{ $job->department ?: 'Open position' }}</span>
        <h1>{{ $job->title }}</h1>
        <div class="meta-row" style="font-size:15px">
            @if($job->location)<span><i class="fa-solid fa-location-dot"></i>{{ $job->location }}</span>@endif
            <span><i class="fa-regular fa-clock"></i>{{ $job->employment_type }}</span>
            @if($job->experience)<span><i class="fa-solid fa-chart-line"></i>{{ $job->experience }}</span>@endif
        </div>
    </div>
</section>

<section class="section">
    <div class="wrap detail">
        <div>
            @if($job->summary)<p class="lead">{{ $job->summary }}</p>@endif
            @if($job->description)<div class="prose">{!! $job->description !!}</div>@endif
            @if($others->count())
                <h3 style="margin-top:40px">Other openings</h3>
                @foreach($others as $o)<a class="job" style="margin-bottom:10px" href="{{ route('web.job', $o->slug) }}"><div><h3 style="font-size:18px">{{ $o->title }}</h3></div><i class="fa-solid fa-arrow-right"></i></a>@endforeach
            @endif
        </div>
        <aside class="aside-sticky">
            <div class="form-card"><h3>Apply for this role</h3>@include('web.partials.apply', ['job' => $job])</div>
        </aside>
    </div>
</section>
@endsection
