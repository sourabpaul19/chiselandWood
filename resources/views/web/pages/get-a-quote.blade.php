@extends('web.layout')
@section('title', 'Get a free quote')
@section('description', 'Book a free consultation with a Chisel & Wood designer and get a detailed quote for your home or office interiors.')

@section('content')
<section class="page-hero">
    <div class="wrap">
        <div class="crumbs"><a href="{{ route('home') }}">Home</a> / Get a quote</div>
        <span class="eyebrow">Free consultation</span>
        <h1>Get a free quote for your interiors</h1>
        <p class="lead">Tell us about your space. A designer will call you, understand your needs and share a detailed estimate.</p>
    </div>
</section>

<section class="section">
    <div class="wrap split" style="align-items:start">
        <div class="form-card">
            @include('web.partials.form', ['form' => 'quote', 'button' => 'Get my free quote', 'message' => true, 'messageLabel' => 'What would you like done? (rooms, timeline, budget)', 'id' => 'quote'])
        </div>
        <div>
            <h2>What happens next</h2>
            <ul class="ticks" style="font-size:17px">
                <li>A designer calls you within one working day</li>
                <li>We meet - in the studio, at your home or on a video call</li>
                <li>You get layouts, 3D views and an itemised estimate</li>
                <li>Only 5% to book; the rest is paid as work progresses</li>
            </ul>
            <p class="muted">Prefer a quick number first? Try the <a class="link" href="{{ route('web.estimator', 'home') }}">home</a> or <a class="link" href="{{ route('web.estimator', 'kitchen') }}">kitchen</a> estimator.</p>
        </div>
    </div>
</section>
@endsection
