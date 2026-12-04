@extends('web.layout')
@section('title', $job->title . ' - Careers')
@section('description', $job->summaryText())

@section('content')
@include('web.partials.banner', ['title' => $job->title, 'text' => trim(implode(' · ', array_filter([$job->department, $job->location, $job->employment_type, $job->experience]))), 'image' => asset('build/assets/images/site/consult.jpg'), 'crumbs' => [['Careers', route('web.careers')]]])

<section class="section sk sk-tower-left">
    <div class="wrap detail">
        <div>
            <span class="tag" data-anim="up">{{ $job->department ?: 'Open position' }}</span>
            @if($job->summary)<p class="lead" style="margin-top:20px">{{ $job->summary }}</p>@endif
            @if($job->description)<div class="prose" data-anim="up" style="margin-top:20px">{!! $job->description !!}</div>@endif
            @if($others->count())
                <h3 style="margin-top:44px">Other openings</h3>
                <div class="jobs">@foreach($others as $o)<a class="job" href="{{ route('web.job', $o->slug) }}"><div><h3 style="font-size:20px">{{ $o->title }}</h3></div><span class="circle"><i class="fa-solid fa-arrow-right"></i></span></a>@endforeach</div>
            @endif
        </div>
        <aside class="aside">
            <div class="box" data-anim="right"><h3>Apply for this role</h3>@include('web.partials.apply', ['job' => $job])</div>
        </aside>
    </div>
</section>
@endsection
