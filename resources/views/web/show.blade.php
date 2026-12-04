@extends('web.layout')
@php
    [$single, $plural, $prefix] = $meta;
    $gallery = $item->galleryUrls();
    $form = ['catalogue' => 'catalogue', 'product' => 'catalogue', 'studio' => 'studio', 'idea' => 'idea'][$type] ?? 'quote';
@endphp
@section('title', $item->title)
@section('description', $item->summary(155))
@if($item->coverUrl())@section('og_image', $item->coverUrl())@endif

@section('content')
@include('web.partials.banner', ['title' => $item->title, 'text' => $item->excerpt, 'image' => $item->coverUrl(), 'crumbs' => [[$plural, url($prefix)]]])

<section class="section sk sk-tower-right">
    <div class="wrap detail">
        <div>
            <span class="tag" data-anim="up">{{ $item->category ?: $single }}</span>
            @if($type === 'post' && $item->published_at)<p class="muted" style="margin-top:14px">{{ $item->published_at->format('d M Y') }}</p>@endif
            @if($item->body)<div class="prose" data-anim="up" style="margin-top:24px">{!! $item->body !!}</div>@endif

            @if(in_array($type, ['catalogue']) && $item->file)
                <div class="info-card" data-anim="up" style="margin:30px 0;align-items:center;flex-wrap:wrap">
                    <i class="fa-regular fa-file-pdf"></i>
                    <div style="flex:1;min-width:200px"><h3>{{ $item->title }} (PDF)</h3><p>Open the full catalogue - ask us for prices, finishes and delivery times.</p></div>
                    <a class="btn btn-dark" href="{{ \App\Models\WebEntry::media($item->file) }}" target="_blank" rel="noopener">Open catalogue <i class="arr fa-solid fa-arrow-right"></i></a>
                </div>
            @endif

            @if($gallery)
                <h2 style="font-size:36px;margin-top:40px" data-anim="up">Gallery</h2>
                <div class="gallery" data-stagger="zoom">
                    @foreach($gallery as $g)<a href="{{ $g }}" data-lb="g"><img src="{{ $g }}" alt="{{ $item->title }} - photo {{ $loop->iteration }}" loading="lazy"></a>@endforeach
                </div>
            @endif

            @if(! $item->body && ! $gallery && ! $item->file)
                <p class="lead" style="margin-top:20px">Talk to our designers to see more of {{ strtolower($item->title) }} - in our studio or on a video call.</p>
            @endif
        </div>
        <aside class="aside">
            <div class="box" data-anim="right">
                <h3>{{ in_array($type, ['catalogue', 'product']) ? 'Ask about this collection' : 'Want something like this?' }}</h3>
                <p style="font-size:15px">We will call you back within one working day.</p>
                @include('web.partials.form', ['form' => $form, 'subject' => $item->title, 'button' => 'Request a call back', 'id' => 'side', 'city' => false, 'message' => true, 'messageLabel' => 'Anything we should know? (optional)'])
            </div>
            @if($wa = \App\Support\Website::whatsappHref('Hi, I am interested in ' . $item->title . ' (' . url()->current() . ')'))
                <a class="btn btn-ghost btn-block" href="{{ $wa }}" target="_blank" rel="noopener">Ask on WhatsApp <i class="arr fa-brands fa-whatsapp"></i></a>
            @endif
        </aside>
    </div>
</section>

@if($more->count())
<section class="section bg-2 sk sk-house-wide">
    <div class="wrap">
        @include('web.partials.shead', ['tag' => 'More ' . strtolower($plural), 'title' => 'You may *also like*'])
        <div class="grid g3" data-stagger="up">@foreach($more as $e) @include('web.partials.card', ['e' => $e]) @endforeach</div>
    </div>
</section>
@endif
@endsection
