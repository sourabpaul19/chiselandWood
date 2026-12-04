@extends('web.layout')
@php use App\Support\Website; $hl = Website::blocks('highlights'); @endphp
@section('title', 'Get a free quote')
@section('description', 'Book a free consultation with a Chisel & Wood designer and get a detailed quote for your interiors.')

@section('content')
@include('web.partials.banner', ['title' => Website::blocks('tagline.title') ?: 'Get a free quote', 'text' => Website::blocks('tagline.sub'), 'image' => asset('build/assets/images/site/hero-1.jpg'), 'current' => 'Get a quote'])

<section class="section sk sk-tower-right">
    <div class="wrap split" style="align-items:start">
        <div>
            @include('web.partials.shead', ['tag' => 'Get a quote', 'title' => 'Designs for *every budget*', 'center' => false])
            <p data-anim="up">{{ Website::blocks('tagline.text') }}</p>
            <ul class="checks" style="grid-template-columns:1fr" data-stagger="up">
                @foreach(['A designer calls you within one working day', 'We meet in the studio, at your home or on a video call', 'You get layouts, 3D views and an itemised estimate', 'Only 5% to book - the rest is paid as work progresses'] as $t)
                    <li style="color:var(--ink)"><i class="fa-solid fa-circle-check"></i> {{ $t }}</li>
                @endforeach
            </ul>
            <p class="muted">Prefer a quick number first? Try the <a class="link" href="{{ route('web.estimator', 'home') }}">home</a> or <a class="link" href="{{ route('web.estimator', 'kitchen') }}">kitchen</a> estimator.</p>
        </div>
        <div class="box" data-anim="right">
            @include('web.partials.form', ['form' => 'quote', 'button' => 'Get my free quote', 'message' => true, 'messageLabel' => 'What would you like done? (rooms, timeline, budget)', 'id' => 'quote'])
        </div>
    </div>
</section>

@if($why = Website::blocks('why'))
<section class="section bg-2 sk sk-house-wide">
    <div class="wrap">
        @include('web.partials.shead', ['tag' => 'Why Chisel & Wood', 'title' => 'Why *Chisel and Wood*', 'center' => true])
        <div class="grid g4" data-stagger="up">
            @foreach($why as $i => $w)
                <div class="feature" style="min-height:200px">@if($w['icon'])<img class="ico" src="{{ Website::img($w['icon']) }}" alt="" loading="lazy">@endif<span class="num">{{ str_pad($i + 1, 2, '0', STR_PAD_LEFT) }}</span><h3>{{ $w['title'] }}</h3></div>
            @endforeach
        </div>
    </div>
</section>
@endif

@if($hl)
<section class="section sk sk-grid-floor" data-tabs>
    <div class="wrap">
        @include('web.partials.shead', ['tag' => 'Design highlights', 'title' => 'Design *highlights*', 'center' => true])
        <div class="tabs" role="tablist">@foreach($hl as $i => $h)<button type="button" role="tab" class="{{ $i === 0 ? 'on' : '' }}" aria-selected="{{ $i === 0 ? 'true' : 'false' }}">{{ $h['title'] }}</button>@endforeach</div>
        @foreach($hl as $i => $h)
            <div class="tabpane grid g4 {{ $i === 0 ? 'on' : '' }}" role="tabpanel">
                @foreach($h['images'] as $img)<a class="tile" href="{{ Website::img($img) }}" data-lb="hl{{ $i }}"><img src="{{ Website::img($img) }}" alt="{{ $h['title'] }} design" loading="lazy"></a>@endforeach
            </div>
        @endforeach
    </div>
</section>
@endif

@include('web.partials.sections', ['only' => ['solutions', 'testimonials', 'partners'], 'testimonials' => $testimonials])
@endsection
