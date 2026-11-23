@extends('web.layout')
@php
    [$single, $plural, $prefix] = $meta;
    $intro = [
        'studio' => ['Interior design studio', 'From consultation and concept to project management and execution, our designers turn every room into something functional and beautiful.'],
        'idea' => ['Ideas for every room', 'Bedrooms, living rooms, kitchens and more - browse room-by-room inspiration, then talk to a designer about making it yours.'],
        'project' => ['Our portfolio', 'A selection of homes and spaces designed, built and handed over by Chisel & Wood.'],
        'catalogue' => ['Furniture catalogues', 'Sofas, beds, tables, consoles and imported collections. Open a catalogue to browse, then ask us for prices and availability.'],
        'post' => ['Ideas & guides', 'Advice on planning, materials and budgets from our design team.'],
    ][$type];
@endphp
@section('title', $plural)
@section('description', $intro[1])

@section('content')
<section class="page-hero">
    <div class="wrap">
        <div class="crumbs"><a href="{{ route('home') }}">Home</a> / {{ $plural }}</div>
        <span class="eyebrow">{{ $plural }}</span>
        <h1>{{ $intro[0] }}</h1>
        <p class="lead">{{ $intro[1] }}</p>
    </div>
</section>

<section class="section">
    <div class="wrap">
        @if($categories->count() > 1)
            <div class="chips">
                <a class="chip {{ request('category') ? '' : 'on' }}" href="{{ url($prefix) }}">All</a>
                @foreach($categories as $c)<a class="chip {{ request('category') === $c ? 'on' : '' }}" href="{{ url($prefix) }}?category={{ urlencode($c) }}">{{ $c }}</a>@endforeach
            </div>
        @endif

        @if($items->count())
            <div class="grid {{ $type === 'catalogue' ? 'g4' : 'g3' }}">
                @foreach($items as $e) @include('web.partials.card', ['e' => $e]) @endforeach
            </div>
            @if($items->hasPages())
                <nav class="pager" aria-label="Pages">
                    @if($items->onFirstPage())<span class="off">‹</span>@else<a href="{{ $items->previousPageUrl() }}" rel="prev">‹</a>@endif
                    @for($p = 1; $p <= $items->lastPage(); $p++)
                        @if($p === $items->currentPage())<span class="on">{{ $p }}</span>@else<a href="{{ $items->url($p) }}">{{ $p }}</a>@endif
                    @endfor
                    @if($items->hasMorePages())<a href="{{ $items->nextPageUrl() }}" rel="next">›</a>@else<span class="off">›</span>@endif
                </nav>
            @endif
        @else
            <div class="empty"><p style="font-size:18px;color:var(--ink)">Nothing here yet.</p><p>We are adding new {{ strtolower($plural) }} soon. Meanwhile, talk to a designer about your space.</p>
                <a class="btn btn-primary" href="{{ route('web.get-a-quote') }}" data-consult="{{ $plural }}">Book a free consultation</a></div>
        @endif
    </div>
</section>

<section class="section tight bg-cream">
    <div class="wrap split">
        <div><span class="eyebrow">Like what you see?</span><h2>Let's plan your space</h2><p class="lead">A designer will call you, understand your needs and share ideas and an estimate - free.</p></div>
        <div class="form-card">@include('web.partials.form', ['form' => $type === 'catalogue' ? 'catalogue' : 'quote', 'subject' => $plural, 'button' => 'Request a call back', 'id' => 'list'])</div>
    </div>
</section>
@endsection
