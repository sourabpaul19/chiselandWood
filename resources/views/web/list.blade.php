@extends('web.layout')
@php
    use App\Support\Website;
    [$single, $plural, $prefix] = $meta;
    $intro = [
        'studio' => ['Interior design studio', 'From consultation and concept development to project management and execution, our designers deliver functional and stylish solutions that transform any space.'],
        'idea' => ['Living space ideas', 'Bedrooms, living rooms, kitchens, offices and more - room-by-room inspiration from our designers.'],
        'project' => [Website::blocks('portfolio.title') ?: 'Our portfolio', Website::blocks('portfolio.text') ?: 'A selection of homes and spaces designed, built and handed over by Chisel & Wood.'],
        'catalogue' => ['Our catalogues', 'Sofas, beds, tables, consoles and imported collections. Open a catalogue to browse, then ask us for prices and availability.'],
        'product' => ['Designer furniture', 'Sofas, sofa tables, high-back chairs and more - made and finished to order.'],
        'post' => ['Blog & articles', 'Advice on planning, materials and budgets from our design team.'],
    ][$type];
    $gallery = $type === 'project' ? Website::blocks('portfolio.gallery') : [];
    $first = $items->first();
@endphp
@section('title', $plural)
@section('description', $intro[1])

@section('content')
@include('web.partials.banner', ['title' => $plural, 'text' => $type === 'project' ? null : $intro[1], 'image' => $first?->coverUrl()])

<section class="section sk sk-tower-right">
    <div class="wrap">
        @include('web.partials.shead', ['tag' => $plural, 'title' => $intro[0], 'text' => $type === 'project' ? $intro[1] : null])

        @if($categories->count() > 1)
            <div class="chips">
                <a class="chip {{ request('category') ? '' : 'on' }}" href="{{ url($prefix) }}">All</a>
                @foreach($categories as $c)<a class="chip {{ request('category') === $c ? 'on' : '' }}" href="{{ url($prefix) }}?category={{ urlencode($c) }}">{{ $c }}</a>@endforeach
            </div>
        @endif

        @if($items->count())
            @if(in_array($type, ['studio', 'project']))
                <div class="grid g3" data-stagger="up">
                    @foreach($items as $e)
                        <a class="proj" href="{{ $e->url() }}">
                            <div class="card-img">@if($e->coverUrl())<img src="{{ $e->coverUrl() }}" alt="{{ $e->title }}" loading="lazy">@else<div class="ph">{{ mb_substr($e->title, 0, 1) }}</div>@endif<span class="pill">{{ $e->category ?: $single }}</span></div>
                            <h3>{{ $e->title }}</h3>
                            <div class="meta">{{ $e->summary(90) }}</div>
                        </a>
                    @endforeach
                </div>
            @else
                <div class="grid {{ in_array($type, ['catalogue', 'product']) ? 'g4' : 'g3' }}" data-stagger="up">
                    @foreach($items as $e) @include('web.partials.card', ['e' => $e]) @endforeach
                </div>
            @endif
            @if($items->hasPages())
                <nav class="pager" aria-label="Pages">
                    @if($items->onFirstPage())<span class="off"><i class="fa-solid fa-arrow-left"></i></span>@else<a href="{{ $items->previousPageUrl() }}" rel="prev" aria-label="Previous"><i class="fa-solid fa-arrow-left"></i></a>@endif
                    @for($p = 1; $p <= $items->lastPage(); $p++)
                        @if($p === $items->currentPage())<span class="on">{{ $p }}</span>@else<a href="{{ $items->url($p) }}">{{ $p }}</a>@endif
                    @endfor
                    @if($items->hasMorePages())<a href="{{ $items->nextPageUrl() }}" rel="next" aria-label="Next"><i class="fa-solid fa-arrow-right"></i></a>@else<span class="off"><i class="fa-solid fa-arrow-right"></i></span>@endif
                </nav>
            @endif
        @elseif(! $gallery)
            <div class="empty"><h3>Nothing here yet</h3><p>We are adding new {{ strtolower($plural) }} soon. Meanwhile, talk to a designer about your space.</p>
                <a class="btn btn-gold" href="{{ route('web.get-a-quote') }}" data-consult="{{ $plural }}">Book a free consultation <i class="arr fa-solid fa-arrow-right"></i></a></div>
        @endif
    </div>
</section>

@if($gallery)
<section class="section bg-2 sk sk-city" style="padding-top:clamp(50px,6vw,80px)">
    <span class="wm light" style="top:10px" aria-hidden="true">gallery</span>
    <div class="wrap">
        @include('web.partials.shead', ['tag' => 'Project gallery', 'title' => 'Spaces we have *delivered*', 'center' => true])
        <div class="mosaic">@foreach($gallery as $g)<a href="{{ Website::img($g) }}" data-lb="pf" data-anim="up"><img src="{{ Website::img($g) }}" alt="Chisel & Wood project photo" loading="lazy"></a>@endforeach</div>
    </div>
</section>
@endif

{{-- as on WordPress: the studio page also shows living space ideas, the ideas page shows our projects --}}
@if($type === 'studio')
    @include('web.partials.sections', ['only' => ['related'], 'related' => ['idea', 'Living space *ideas*', 'Living space ideas']])
@elseif($type === 'idea')
    @include('web.partials.sections', ['only' => ['related'], 'related' => ['project', 'Living space *projects*', 'Our projects']])
@endif

<section class="section bg-2 sk sk-house-wide">
    <div class="wrap split">
        <div>
            <span class="tag" data-anim="up">Like what you see?</span>
            <h2 data-anim="up" style="--d:.1s;margin-top:20px">Let's plan <span class="hl">your space</span></h2>
            <p data-anim="up">A designer will call you, understand your needs and share ideas and an estimate - free.</p>
        </div>
        <div class="box" data-anim="right">@include('web.partials.form', ['form' => in_array($type, ['catalogue', 'product']) ? 'catalogue' : 'quote', 'subject' => $plural, 'button' => 'Request a call back', 'id' => 'list'])</div>
    </div>
</section>
@endsection
