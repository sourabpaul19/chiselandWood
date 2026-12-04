@extends('web.layout')
@php
    use App\Support\Website;
    $wwd = Website::blocks('what_we_do', []);
@endphp
@section('title', 'Why us')
@section('description', 'Why homeowners choose Chisel & Wood: best service, long-term relationships, fair pricing, functionality, warranty, fast delivery and post-installation service.')

@section('content')
@include('web.partials.banner', ['title' => 'Why Chisel & Wood', 'text' => 'Your home interiors journey, from the first meeting to move-in day.', 'image' => asset('build/assets/images/site/handover.jpg'), 'current' => 'Why us'])

@if($why = Website::blocks('why'))
<section class="section sk sk-tower-left" id="why">
    <span class="wm light" style="top:20px" aria-hidden="true">quality</span>
    <div class="wrap">
        @include('web.partials.shead', ['tag' => 'Why Chisel & Wood', 'title' => 'Why *Chisel & Wood*', 'text' => Website::blocks('tagline.text')])
        <div class="grid g4" data-stagger="up">
            @foreach($why as $i => $w)
                <div class="feature" style="min-height:220px">
                    @if($w['icon'])<img class="ico" src="{{ Website::img($w['icon']) }}" alt="" loading="lazy">@endif
                    <span class="num">{{ str_pad($i + 1, 2, '0', STR_PAD_LEFT) }}</span><h3>{{ $w['title'] }}</h3>
                </div>
            @endforeach
        </div>
    </div>
</section>
@endif

@if(! empty($wwd['items']))
<section class="section bg-dark" id="what-we-do">
    <span class="wm dark" style="bottom:-20px" aria-hidden="true">what we do</span>
    <div class="wrap split">
        <div>
            <span class="tag" data-anim="up">What we do</span>
            <h2 data-anim="up" style="--d:.1s;margin-top:20px">Every detail of your space, <span class="hl">planned</span></h2>
            <p data-anim="up">{{ $wwd['text'] ?? '' }}</p>
            <ul class="checks" data-stagger="up">@foreach($wwd['items'] as $w)<li><i class="fa-solid fa-circle-check"></i> {{ $w['title'] }}</li>@endforeach</ul>
        </div>
        @if(! empty($wwd['gallery']))
            <div class="gallery" data-stagger="zoom">@foreach(array_slice($wwd['gallery'], 0, 5) as $g)<a href="{{ Website::img($g) }}" data-lb="wwd"><img src="{{ Website::img($g) }}" alt="" loading="lazy"></a>@endforeach</div>
        @endif
    </div>
</section>
@endif

@if($os = Website::blocks('offer_steps'))
<section class="section sk sk-house" id="offer">
    <div class="wrap">
        @include('web.partials.shead', ['tag' => 'What we offer', 'title' => 'From *3D floor plan* to handover', 'text' => Website::blocks('offer.text')])
        <div class="grid g3" data-stagger="up">
            @foreach($os as $i => $o)
                <div class="card">
                    <div class="card-img" style="aspect-ratio:16/10">@if($o['image'])<img src="{{ Website::img($o['image']) }}" alt="" loading="lazy">@endif<span class="pill">{{ str_pad($i + 1, 2, '0', STR_PAD_LEFT) }}</span></div>
                    <div class="card-body" style="flex-direction:row;align-items:center;gap:14px">
                        @if($o['icon'])<img src="{{ Website::img($o['icon']) }}" alt="" style="width:40px;height:40px;object-fit:contain" loading="lazy">@endif
                        <h3>{{ $o['title'] }}</h3>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</section>
@endif

@include('web.partials.sections', ['only' => ['steps', 'stats', 'testimonials', 'budget'], 'testimonials' => $testimonials])
@endsection
