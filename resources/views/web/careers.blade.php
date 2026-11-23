@extends('web.layout')
@section('title', 'Careers')
@section('description', 'Join the Chisel & Wood team - open roles in interior design, project management, sales and site execution.')

@section('content')
<section class="page-hero has-img">
    <img src="{{ asset('build/assets/images/site/consult.jpg') }}" alt="">
    <div class="wrap">
        <div class="crumbs"><a href="{{ route('home') }}">Home</a> / Careers</div>
        <span class="eyebrow">Join our team</span>
        <h1>Build beautiful homes with us</h1>
        <p class="lead">Designers, project managers, sales and site professionals - grow with a team that designs, makes and installs.</p>
    </div>
</section>

<section class="section">
    <div class="wrap detail">
        <div>
            <h2>Open positions</h2>
            @forelse($jobs as $j)
                <a class="job reveal" href="{{ route('web.job', $j->slug) }}" style="margin-bottom:14px">
                    <div>
                        <h3>{{ $j->title }}</h3>
                        <div class="meta-row">
                            @if($j->department)<span><i class="fa-solid fa-briefcase"></i>{{ $j->department }}</span>@endif
                            @if($j->location)<span><i class="fa-solid fa-location-dot"></i>{{ $j->location }}</span>@endif
                            <span><i class="fa-regular fa-clock"></i>{{ $j->employment_type }}</span>
                            @if($j->experience)<span><i class="fa-solid fa-chart-line"></i>{{ $j->experience }}</span>@endif
                        </div>
                    </div>
                    <span class="btn btn-ghost btn-sm">View role</span>
                </a>
            @empty
                <div class="empty"><p>No open positions right now - but we are always happy to meet talented people. Send us your CV.</p></div>
            @endforelse
        </div>
        <aside class="aside-sticky">
            <div class="form-card">
                <h3>Send a general application</h3>
                <p class="muted" style="font-size:15px">Don't see your role? We keep good CVs on file.</p>
                @include('web.partials.apply')
            </div>
        </aside>
    </div>
</section>
@endsection
