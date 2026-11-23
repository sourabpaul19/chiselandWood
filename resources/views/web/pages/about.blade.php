@extends('web.layout')
@section('title', 'About us')
@section('description', 'Chisel & Wood weaves aesthetics with function - an interior design studio and furniture house that designs, makes and installs complete interiors.')

@section('content')
<section class="page-hero has-img">
    <img src="{{ asset('build/assets/images/site/hero-2.jpg') }}" alt="">
    <div class="wrap">
        <div class="crumbs"><a href="{{ route('home') }}">Home</a> / About us</div>
        <span class="eyebrow">About Chisel &amp; Wood</span>
        <h1>Weaving aesthetics with function</h1>
        <p class="lead">We transform living spaces in a way that leaves you in awe - and upgrades the way you live every day.</p>
    </div>
</section>

<section class="section">
    <div class="wrap split">
        <div class="reveal">
            <span class="eyebrow">Who we are</span>
            <h2>A design studio and a furniture house, under one roof</h2>
            <p class="lead">Interior design is about weaving aesthetics with functionality - an art our designers have mastered. We create inviting spaces that reflect your personality, then build them with our own teams.</p>
            <p>From a classic designer sideboard in plain white to living-room combinations in high-gloss grey lacquer, genuine oak or walnut, to box-spring beds with hundreds of headboard designs - beauty lies in the details, and our experts help you handpick the right pieces for your space.</p>
            <a class="btn btn-primary" href="{{ route('web.get-a-quote') }}" data-consult="About us">Talk to a designer</a>
        </div>
        <div class="photo reveal"><img src="{{ asset('build/assets/images/site/design.jpg') }}" alt="A living room designed by Chisel & Wood" loading="lazy"></div>
    </div>
</section>

<section class="section bg-cream">
    <div class="wrap">
        <div class="head"><div><span class="eyebrow">What we do</span><h2>Design-to-execution, end to end</h2></div></div>
        <div class="grid g3">
            @foreach([['fa-ruler-combined', 'Civil work planning'], ['fa-layer-group', 'False ceiling design'], ['fa-border-all', 'Flooring design'], ['fa-chair', 'Furniture design'], ['fa-paint-roller', 'Wall design & painting'], ['fa-plug', 'Electrical planning']] as [$i, $t])
                <div class="tile reveal"><i class="fa-solid {{ $i }}"></i><h3>{{ $t }}</h3></div>
            @endforeach
        </div>
    </div>
</section>

@if($team->count())
<section class="section">
    <div class="wrap">
        <div class="head"><div><span class="eyebrow">Our people</span><h2>The team behind your home</h2></div></div>
        <div class="grid g4">
            @foreach($team as $m)
                <div class="team reveal">
                    @if($m->cover)<img src="{{ $m->coverUrl() }}" alt="{{ $m->title }}" loading="lazy">@else<div class="avatar">{{ mb_substr($m->title, 0, 1) }}</div>@endif
                    <h3 style="margin:0">{{ $m->title }}</h3>
                    @if($m->meta('role'))<p class="muted" style="margin:0">{{ $m->meta('role') }}</p>@endif
                    @if($m->summary(180))<p style="font-size:15px;margin-top:8px">{{ $m->summary(180) }}</p>@endif
                </div>
            @endforeach
        </div>
    </div>
</section>
@endif

<section class="section tight"><div class="wrap"><div class="cta-band"><h2>Let's create your living world - exactly as you like it</h2><p>Book a free consultation in our studio, at your home or on a video call.</p><div class="hero-actions"><a class="btn btn-light" href="{{ route('web.get-a-quote') }}" data-consult="About us">Book a free consultation</a></div></div></div></section>
@endsection
