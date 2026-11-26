@extends('web.layout')
@php
    use App\Support\Website;
    $blocks = Website::blocks('about_page');
    $fallback = ['design.jpg', 'furniture.jpg', 'materials.jpg', 'handover.jpg'];
@endphp
@section('title', 'About us')
@section('description', $blocks[0]['text'] ?? 'Chisel & Wood - interior designers and furniture manufacturers.')

@section('content')
@include('web.partials.banner', ['title' => 'About us', 'text' => Website::blocks('tagline.sub'), 'image' => asset('build/assets/images/site/hero-2.jpg')])

{{-- who we are / what we do / why us / vision --}}
@if($blocks)
<section class="section">
    <span class="wm light" style="top:20px" aria-hidden="true">about</span>
    <div class="wrap">
        @include('web.partials.shead', ['tag' => 'Who we are', 'title' => Website::blocks('tagline.title') ?: 'Luxury that defines you', 'text' => Website::blocks('tagline.text')])
        @foreach($blocks as $i => $b)
            <div class="alt">
                <div class="frame reveal-img"><img src="{{ Website::img($b['image'], $fallback[$i % 4]) }}" alt="" loading="lazy"></div>
                <div data-anim="{{ $i % 2 ? 'left' : 'right' }}">
                    <span class="num">{{ str_pad($i + 1, 2, '0', STR_PAD_LEFT) }}</span>
                    <h2 style="font-size:clamp(30px,3.4vw,46px)">{{ $b['title'] }}</h2>
                    <p>{{ $b['text'] }}</p>
                </div>
            </div>
        @endforeach
    </div>
</section>
@endif

{{-- promises --}}
@if($promises = Website::blocks('promises'))
<section class="section tight bg-dark">
    <div class="wrap grid g4" data-stagger="up">
        @foreach($promises as $p)
            <div style="display:flex;gap:16px;align-items:center">
                @if($p['icon'])<span style="width:64px;height:64px;border-radius:50%;background:rgba(255,255,255,.06);display:grid;place-items:center;flex:none"><img src="{{ Website::img($p['icon']) }}" alt="" style="width:34px;height:34px;object-fit:contain;filter:brightness(0) invert(1)" loading="lazy"></span>@endif
                <h3 style="margin:0;font-size:24px">{{ $p['title'] }}</h3>
            </div>
        @endforeach
    </div>
</section>
@endif

@include('web.partials.sections', ['only' => ['stats']])

{{-- end-to-end interior solutions --}}
@if($sol = Website::blocks('solutions'))
<section class="section bg-2">
    <div class="wrap">
        @include('web.partials.shead', ['tag' => 'Interior solutions', 'title' => 'End-to-end *interior solutions*', 'text' => 'Everything a home needs, designed, made and installed by one team.'])
        <div class="tiles" data-stagger="zoom">
            @foreach($sol as $s)<div class="tile icon">@if($s['image'])<img src="{{ Website::img($s['image']) }}" alt="" loading="lazy">@endif<span>{{ $s['title'] }}</span></div>@endforeach
        </div>
    </div>
</section>
@endif

@include('web.partials.sections', ['only' => ['steps']])

{{-- stay safe, design virtually --}}
@if(! empty(Website::blocks('safe.items')))
<section class="section bg-2">
    <div class="wrap">
        @include('web.partials.shead', ['tag' => 'Design virtually', 'title' => Website::blocks('safe.title') ?: 'Stay safe. Design virtually', 'center' => true])
        <div class="grid g4" data-stagger="up">
            @foreach(Website::blocks('safe.items') as $s)
                <div class="feature" style="min-height:260px">
                    @if($s['image'])<img class="ico" src="{{ Website::img($s['image']) }}" alt="" loading="lazy">@endif
                    <h3>{{ $s['title'] }}</h3><p>{{ $s['text'] }}</p>
                </div>
            @endforeach
        </div>
    </div>
</section>
@endif

@if($team->count())
<section class="section">
    <div class="wrap">
        @include('web.partials.shead', ['tag' => 'Our team', 'title' => 'Meet the *people* behind your home'])
        <div class="team">
            <div class="team-photo" id="team-photo" data-anim="left">@foreach($team as $m)<img src="{{ $m->coverUrl() ?: asset('build/assets/images/site/consult.jpg') }}" alt="{{ $m->title }}" loading="lazy">@endforeach</div>
            <ul class="team-list" data-swap="team-photo" data-anim="right">
                @foreach($team as $i => $m)
                    <li tabindex="0"><small>{{ str_pad($i + 1, 2, '0', STR_PAD_LEFT) }}</small><b>{{ $m->title }}</b><span>{{ $m->meta('role') ?: 'Chisel & Wood' }}</span><i class="fa-solid fa-arrow-right" style="color:var(--gold)"></i>
                        @if($m->summary(500))<p>{{ $m->summary(500) }}</p>@endif</li>
                @endforeach
            </ul>
        </div>
    </div>
</section>
@endif

@include('web.partials.sections', ['only' => ['testimonials', 'partners', 'cta'], 'testimonials' => $testimonials])
@endsection
