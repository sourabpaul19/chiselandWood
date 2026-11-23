@extends('web.layout')
@php
    [$single, $plural, $prefix] = $meta;
    $gallery = $item->galleryUrls();
    $form = ['catalogue' => 'catalogue', 'studio' => 'studio', 'idea' => 'idea'][$type] ?? 'quote';
@endphp
@section('title', $item->title)
@section('description', $item->summary(155))
@if($item->coverUrl())@section('og_image', $item->coverUrl())@endif

@section('content')
<section class="page-hero {{ $item->coverUrl() && $type !== 'post' ? 'has-img' : '' }}">
    @if($item->coverUrl() && $type !== 'post')<img src="{{ $item->coverUrl() }}" alt="">@endif
    <div class="wrap">
        <div class="crumbs"><a href="{{ route('home') }}">Home</a> / <a href="{{ url($prefix) }}">{{ $plural }}</a> / {{ $item->title }}</div>
        <span class="eyebrow">{{ $item->category ?: $single }}</span>
        <h1>{{ $item->title }}</h1>
        @if($item->excerpt)<p class="lead">{{ $item->excerpt }}</p>@endif
        @if($type === 'post' && $item->published_at)<p class="muted">{{ $item->published_at->format('d M Y') }}</p>@endif
    </div>
</section>

<section class="section">
    <div class="wrap detail">
        <div>
            @if($type === 'post' && $item->coverUrl())<div class="photo" style="margin-bottom:32px;aspect-ratio:16/9"><img src="{{ $item->coverUrl() }}" alt=""></div>@endif
            @if($item->body)<div class="prose">{!! $item->body !!}</div>@endif

            @if($type === 'catalogue' && $item->file)
                <div class="tile" style="margin:28px 0;display:flex;gap:18px;align-items:center;flex-wrap:wrap">
                    <i class="fa-regular fa-file-pdf" style="margin:0"></i>
                    <div style="flex:1;min-width:200px"><h3 style="margin:0">{{ $item->title }} (PDF)</h3><p>Open the full catalogue - ask us for prices, finishes and delivery times.</p></div>
                    <a class="btn btn-dark" href="{{ \App\Models\WebEntry::media($item->file) }}" target="_blank" rel="noopener">Open catalogue</a>
                </div>
            @endif

            @if($gallery)
                <h2 style="font-size:28px;margin-top:36px">Gallery</h2>
                <div class="gallery">
                    @foreach($gallery as $g)<a href="{{ $g }}" data-lb="g"><img src="{{ $g }}" alt="{{ $item->title }} - photo {{ $loop->iteration }}" loading="lazy"></a>@endforeach
                </div>
            @endif

            @if(! $item->body && ! $gallery && ! $item->file)
                <p class="lead">Talk to our designers to see more of {{ strtolower($item->title) }} - in our studio or on a video call.</p>
            @endif
        </div>
        <aside class="aside-sticky">
            <div class="form-card">
                <h3>{{ $type === 'catalogue' ? 'Ask about this collection' : 'Want something like this?' }}</h3>
                <p class="muted" style="font-size:15px">We will call you back within one working day.</p>
                @include('web.partials.form', ['form' => $form, 'subject' => $item->title, 'button' => 'Request a call back', 'id' => 'side', 'city' => false, 'message' => true, 'messageLabel' => 'Anything we should know? (optional)'])
            </div>
            @if($wa = \App\Support\Website::whatsappHref('Hi, I am interested in ' . $item->title . ' (' . url()->current() . ')'))
                <a class="btn btn-ghost btn-block" href="{{ $wa }}" target="_blank" rel="noopener"><i class="fa-brands fa-whatsapp"></i> Ask on WhatsApp</a>
            @endif
        </aside>
    </div>
</section>

@if($more->count())
<section class="section tight bg-cream">
    <div class="wrap">
        <div class="head"><div><span class="eyebrow">More {{ strtolower($plural) }}</span><h2>You may also like</h2></div><a class="link" href="{{ url($prefix) }}">See all <i class="fa-solid fa-arrow-right"></i></a></div>
        <div class="grid g3">@foreach($more as $e) @include('web.partials.card', ['e' => $e]) @endforeach</div>
    </div>
</section>
@endif
@endsection
