@extends('web.layout')
@php use App\Support\Website; @endphp
@section('title', 'Why Chisel & Wood')
@section('description', '25-year warranty, 50-60 day delivery, 10+ design experts and post-installation service - why homeowners choose Chisel & Wood.')

@section('content')
<section class="page-hero">
    <div class="wrap">
        <div class="crumbs"><a href="{{ route('home') }}">Home</a> / Why us</div>
        <span class="eyebrow">Why Chisel &amp; Wood</span>
        <h1>Built properly, delivered on time, looked after for years</h1>
        <p class="lead">One team designs, manufactures and installs - so the home you approve on screen is the home you move into.</p>
    </div>
</section>

<section class="section">
    <div class="wrap">
        <div class="grid g4">
            @foreach([
                ['fa-shield-halved', Website::get('web_stat_years') . '-year warranty', 'On the furniture and modular work we make.'],
                ['fa-truck-fast', '50-60 day delivery', 'A fixed schedule agreed before work starts.'],
                ['fa-user-pen', '10+ design experts', 'A dedicated designer and project manager for you.'],
                ['fa-screwdriver-wrench', 'Post-installation service', 'Service tickets and visits whenever you need them.'],
                ['fa-handshake', 'Long-term relationship', 'Many of our clients come back for their next home.'],
                ['fa-indian-rupee-sign', 'Transparent pricing', 'Itemised estimates; payment in stages, never all upfront.'],
                ['fa-gears', 'Function first', 'Storage, ergonomics and daily use planned into every design.'],
                ['fa-star', 'Best-in-class service', 'Clear updates from first meeting to handover.'],
            ] as [$i, $t, $d])
                <div class="tile reveal"><i class="fa-solid {{ $i }}"></i><h3>{{ $t }}</h3><p>{{ $d }}</p></div>
            @endforeach
        </div>
    </div>
</section>

<section class="section bg-dark">
    <div class="wrap split">
        <div class="photo reveal"><img src="{{ asset('build/assets/images/site/handover.jpg') }}" alt="Handover to a happy client" loading="lazy"></div>
        <div class="reveal">
            <span class="eyebrow">Pay as we progress</span>
            <h2 style="color:#fff">Payments tied to milestones</h2>
            <p class="lead">5% to book your designer, 50% when production starts, and the balance at installation. You always see what you are paying for.</p>
            <a class="btn btn-light" href="{{ route('web.estimator', 'home') }}">Get an estimate</a>
        </div>
    </div>
</section>

@if($testimonials->count())
<section class="section bg-cream">
    <div class="wrap">
        <div class="head"><div><span class="eyebrow">Client diaries</span><h2>What our clients say</h2></div></div>
        <div class="quotes">@foreach($testimonials as $t) @include('web.partials.quote', ['t' => $t]) @endforeach</div>
    </div>
</section>
@endif
@endsection
