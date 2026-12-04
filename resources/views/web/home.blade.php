@extends('web.layout')
@php
    use App\Support\Website;
    $slides = Website::blocks('slides') ?: [['eyebrow' => 'Chisel & Wood', 'title' => Website::blocks('tagline.title') ?: 'Luxury that defines you', 'text' => Website::blocks('tagline.sub') ?: '', 'image' => null]];
    $fallback = ['hero-1.jpg', 'hero-2.jpg'];
    $why = Website::blocks('why') ?: [];
    $safe = Website::blocks('safe.items') ?: [];
    $about = Website::blocks('about') ?: [];
    $offer = Website::blocks('offer') ?: [];
    $hl = Website::blocks('highlights') ?: [];
    $video = Website::blocks('video_consult') ?: [];
    $strip = array_slice(Website::blocks('portfolio.gallery') ?: [], 0, 5);
    $nlSent = session('enquiry_sent') && session('enquiry_form') === 'quote';
@endphp
@section('description', ! empty($about['text']) ? \Illuminate\Support\Str::limit($about['text'], 155) : '')

@section('content')
{{-- 1. hero: large copy on the left, slide progress, and the "Designs for every budget" quote bar along the bottom --}}
@php
    $bMine = old('form') === 'banner';
    $bSent = session('enquiry_sent') && session('enquiry_form') === 'banner';
    $bErr = fn ($k) => $bMine && $errors->has($k);
@endphp
<div class="hero-shell">
<section class="hero hero2" aria-label="Featured">
    @foreach($slides as $i => $s)
        <div class="slide {{ $i === 0 ? 'on' : '' }}" @if($i) aria-hidden="true" @endif>
            <img src="{{ Website::img($s['image'], $fallback[$i % 2]) }}" alt="" @if($i === 0) fetchpriority="high" @else loading="lazy" @endif>
            <div class="wrap">
                <div class="hero-copy">
                    <span class="eyebrow">{{ $s['eyebrow'] ?: 'Chisel & Wood' }}</span>
                    <h1>{{ $s['title'] }}</h1>
                    <p>{{ $s['text'] }}</p>
                    <div class="hero-btns">
                        <a class="btn btn-gold" href="{{ route('web.get-a-quote') }}" data-consult="Home banner">Book free consultation <i class="arr fa-solid fa-arrow-right"></i></a>
                        <a class="btn btn-line" href="{{ route('web.studio.index') }}">Explore our work <i class="arr fa-solid fa-arrow-right"></i></a>
                    </div>
                </div>
            </div>
        </div>
    @endforeach
    <div class="hero-meta">
        <div class="wrap">
            @if(count($slides) > 1)
                <div class="hero-dots" aria-label="Slides">@foreach($slides as $i => $s)<button type="button" class="{{ $i === 0 ? 'on' : '' }}" aria-label="Slide {{ $i + 1 }}"><b>{{ str_pad($i + 1, 2, '0', STR_PAD_LEFT) }}</b><span>{{ $s['eyebrow'] ?: 'Slide ' . ($i + 1) }}</span><i></i></button>@endforeach</div>
            @endif
            <a class="scroll-down" href="#who" aria-label="Scroll down"><span>Scroll</span><i class="fa-solid fa-arrow-down"></i></a>
        </div>
    </div>
</section>
<div class="hero-bar-wrap" id="budget">
    <div class="wrap">
        @if($bSent)
            <div class="hero-bar sent" role="status"><i class="fa-solid fa-circle-check"></i> {{ session('enquiry_sent') }}</div>
        @else
        <form class="hero-bar" method="POST" action="{{ route('web.enquiry') }}" novalidate>
            @csrf
            <input type="hidden" name="form" value="banner"><input type="hidden" name="subject" value="Home banner"><input type="hidden" name="_t" value="">
            <div class="hp" aria-hidden="true"><input type="text" name="website" tabindex="-1" autocomplete="off"></div>
            <div class="hb-title"><b>{{ Website::text('home.banner.form_title') }}</b><span>{{ Website::text('home.banner.form_text') }}</span></div>
            <label class="hb-field {{ $bErr('name') ? 'err' : '' }}"><span>Full name</span><input name="name" required autocomplete="name" placeholder="Your name" value="{{ $bMine ? old('name') : '' }}"></label>
            <label class="hb-field {{ $bErr('phone') ? 'err' : '' }}"><span>Mobile number</span><input name="phone" type="tel" required autocomplete="tel" inputmode="tel" placeholder="+91" value="{{ $bMine ? old('phone') : '' }}"></label>
            <label class="hb-field {{ $bErr('email') ? 'err' : '' }}"><span>Email</span><input name="email" type="email" autocomplete="email" placeholder="Optional" value="{{ $bMine ? old('email') : '' }}"></label>
            <label class="hb-field {{ $bErr('pincode') ? 'err' : '' }}"><span>Pincode</span><input name="pincode" inputmode="numeric" maxlength="6" autocomplete="postal-code" placeholder="6 digits" value="{{ $bMine ? old('pincode') : '' }}"></label>
            <button class="btn btn-gold" type="submit">Get free quote <i class="arr fa-solid fa-arrow-right"></i></button>
            @if($bMine && $errors->any())<p class="hb-error" role="alert">{{ $errors->first() }}</p>@endif
        </form>
        @endif
    </div>
</div>
</div>

{{-- everything below the banner follows the index-5 layout (sections in web/partials/home-v5) --}}
@include('web.partials.home-v5')
@endsection
