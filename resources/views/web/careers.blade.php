@extends('web.layout')
@php use App\Support\Website; @endphp
@section('title', 'Careers')
@section('description', 'Join the Chisel & Wood team - open roles in interior design, project management, sales and execution.')

@section('content')
@include('web.partials.banner', ['title' => 'Join our team', 'text' => 'Designers, project managers, sales and site professionals - grow with a team that designs, makes and installs.', 'image' => asset('build/assets/images/site/consult.jpg'), 'current' => 'Careers'])

<section class="section sk sk-tower-left">
    <div class="wrap detail">
        <div>
            @include('web.partials.shead', ['tag' => 'Careers', 'title' => 'Build *beautiful homes* with us', 'center' => false])
            @if($t = Website::blocks('career.text'))<p class="lead" data-anim="up" style="margin-bottom:34px">{{ $t }}</p>@endif
            <div class="jobs" data-stagger="up">
                @forelse($jobs as $j)
                    <a class="job" href="{{ route('web.job', $j->slug) }}">
                        <div>
                            <h3>{{ $j->title }}</h3>
                            <div class="meta-row">
                                @if($j->department)<span><i class="fa-solid fa-briefcase"></i>{{ $j->department }}</span>@endif
                                @if($j->location)<span><i class="fa-solid fa-location-dot"></i>{{ $j->location }}</span>@endif
                                <span><i class="fa-regular fa-clock"></i>{{ $j->employment_type }}</span>
                                @if($j->experience)<span><i class="fa-solid fa-chart-line"></i>{{ $j->experience }}</span>@endif
                            </div>
                        </div>
                        <span class="circle"><i class="fa-solid fa-arrow-right"></i></span>
                    </a>
                @empty
                    <div class="empty"><p>No open positions right now - but we are always happy to meet talented people. Send us your CV.</p></div>
                @endforelse
            </div>
        </div>
        <aside class="aside">
            <div class="box" data-anim="right">
                <h3>Send a general application</h3>
                <p style="font-size:15px">Don't see your role? We keep good CVs on file.</p>
                @include('web.partials.apply')
            </div>
        </aside>
    </div>
</section>

{{-- WordPress career page: team members and client testimonials --}}
@include('web.partials.sections', ['only' => ['team', 'testimonials'], 'teamTitle' => 'The *team* you will work with'])
@endsection
