@extends('web.layout')
@php
    use App\Support\Website;
    $slides = Website::blocks('slides') ?: [['eyebrow' => 'Chisel & Wood', 'title' => Website::blocks('tagline.title', 'Luxury that defines you'), 'text' => Website::blocks('tagline.sub', ''), 'image' => null]];
    $fallback = ['hero-1.jpg', 'hero-2.jpg'];
    $why = Website::blocks('why');
    $about = Website::blocks('about', []);
    $offer = Website::blocks('offer', []);
    $wwd = Website::blocks('what_we_do', []);
    $services = Website::blocks('services');
@endphp
@section('description', Website::blocks('about.text') ? \Illuminate\Support\Str::limit(Website::blocks('about.text'), 155) : '')

@section('content')
{{-- 1. hero slider --}}
<section class="hero" aria-label="Featured">
    @foreach($slides as $i => $s)
        <div class="slide {{ $i === 0 ? 'on' : '' }}" @if($i) aria-hidden="true" @endif>
            <img src="{{ Website::img($s['image'], $fallback[$i % 2]) }}" alt="" @if($i === 0) fetchpriority="high" @else loading="lazy" @endif>
            <div class="wrap">
                <span class="eyebrow">{{ $s['eyebrow'] ?: 'Chisel & Wood' }}</span>
                <h1>{{ $s['title'] }}</h1>
                <div class="row">
                    <p>{{ $s['text'] }}</p>
                    <div style="display:flex;gap:12px;flex-wrap:wrap">
                        <a class="btn btn-gold" href="{{ route('web.get-a-quote') }}" data-consult="Home banner">Book free consultation <i class="arr fa-solid fa-arrow-right"></i></a>
                        <a class="btn btn-line" href="{{ route('web.contact') }}">Contact us <i class="arr fa-solid fa-arrow-right"></i></a>
                    </div>
                </div>
            </div>
        </div>
    @endforeach
    @if(count($slides) > 1)
        <div class="hero-dots">@foreach($slides as $i => $s)<button type="button" class="{{ $i === 0 ? 'on' : '' }}" aria-label="Slide {{ $i + 1 }}">{{ str_pad($i + 1, 2, '0', STR_PAD_LEFT) }}</button>@endforeach</div>
    @endif
    <a class="scroll-down" href="#why" aria-label="Scroll down"><i class="fa-solid fa-arrow-down"></i></a>
</section>

{{-- 2. why Chisel & Wood --}}
@if($why)
<section class="section" id="why">
    <span class="wm light" style="bottom:0" aria-hidden="true">chisel</span>
    <div class="wrap">
        @include('web.partials.shead', ['tag' => 'Why Chisel & Wood', 'title' => 'Why *Chisel & Wood*', 'text' => Website::blocks('tagline.text', '')])
        <div class="grid g4" data-stagger="up">
            @foreach($why as $i => $w)
                <div class="feature" style="min-height:230px">
                    @if($w['icon'])<img class="ico" src="{{ Website::img($w['icon']) }}" alt="" loading="lazy">@endif
                    <span class="num">{{ str_pad($i + 1, 2, '0', STR_PAD_LEFT) }}</span>
                    <h3>{{ $w['title'] }}</h3>
                </div>
            @endforeach
        </div>
    </div>
</section>
@endif

{{-- 3. about band (dark) --}}
@if(! empty($about['text']))
<section class="section bg-dark" style="overflow:hidden">
    <span class="wm dark" style="bottom:-30px" aria-hidden="true">chisel&amp;wood</span>
    <div class="wrap split">
        <div>
            <span class="tag" data-anim="up">About us</span>
            <h2 data-anim="up" style="--d:.1s;margin-top:20px">{{ Website::blocks('tagline.sub') ?: 'Create a living world exactly as you like it' }}</h2>
            @if(! empty($about['usps']))<ul class="checks" data-stagger="up">@foreach($about['usps'] as $u)<li><i class="fa-solid fa-circle-check"></i> {{ $u }}</li>@endforeach</ul>@endif
            <p data-anim="up">{{ $about['text'] }}</p>
            <a class="btn btn-gold" data-anim="up" href="{{ route('web.about') }}">More about us <i class="arr fa-solid fa-arrow-right"></i></a>
        </div>
        <div class="frame tall reveal-img"><img src="{{ asset('build/assets/images/site/design.jpg') }}" alt="A living room by Chisel & Wood" loading="lazy">
            <div class="badge-stat" data-anim="up" style="--d:.4s"><b>{{ Website::blocks('tagline.title') ?: 'Luxury' }}</b><span>Chisel &amp; Wood</span></div></div>
    </div>
</section>
@endif

{{-- 4. what we offer: numbered list + swapping image --}}
@if(! empty($offer['items']))
<section class="section">
    <div class="wrap">
        @include('web.partials.shead', ['tag' => 'What we offer', 'title' => 'Explore our *end-to-end* interior solutions', 'text' => $offer['text'] ?? ''])
        <div class="svc">
            <div class="svc-media" id="svc-media" data-anim="left">
                @foreach($offer['items'] as $o)<img src="{{ Website::img($o['image'], 'design.jpg') }}" alt="{{ $o['title'] }}" loading="lazy">@endforeach
                <div class="cap"></div>
            </div>
            <ul class="svc-list" data-swap="svc-media" data-anim="right">
                @foreach($offer['items'] as $i => $o)
                    <li data-cap="{{ $o['title'] }} - part of every Chisel & Wood project, planned with you from the first drawing.">
                        <a href="{{ route('web.why-us') }}#offer"><small>{{ str_pad($i + 1, 2, '0', STR_PAD_LEFT) }}</small><span>{{ $o['title'] }}</span><i class="fa-solid fa-arrow-right"></i></a>
                    </li>
                @endforeach
            </ul>
        </div>
    </div>
</section>
@endif

@include('web.partials.sections', ['only' => ['stats']])

{{-- 5. what we do --}}
@if(! empty($wwd['items']))
<section class="section bg-2" style="overflow:hidden">
    <span class="wm light" style="top:30px" aria-hidden="true">interior</span>
    <div class="wrap split">
        <div>
            <span class="tag" data-anim="up">What we do</span>
            <h2 data-anim="up" style="--d:.1s;margin-top:20px">Designer furniture that <span class="hl">complements</span> your space</h2>
            <p data-anim="up">{{ $wwd['text'] ?? '' }}</p>
            <div class="grid g2" data-stagger="up" style="margin:26px 0 30px;gap:12px">
                @foreach($wwd['items'] as $w)
                    <div style="display:flex;gap:12px;align-items:center;background:#fff;border-radius:14px;padding:12px 14px">
                        @if($w['icon'])<img src="{{ Website::img($w['icon']) }}" alt="" style="width:34px;height:34px;object-fit:contain" loading="lazy">@endif
                        <span style="font-family:var(--display);color:var(--ink)">{{ $w['title'] }}</span>
                    </div>
                @endforeach
            </div>
            <a class="btn btn-dark" data-anim="up" href="{{ route('web.why-us') }}">See more <i class="arr fa-solid fa-arrow-right"></i></a>
        </div>
        @if(! empty($wwd['gallery']))
            <div class="grid g2" style="gap:14px">
                @foreach(array_slice($wwd['gallery'], 0, 4) as $k => $g)
                    <a class="frame reveal-img" href="{{ Website::img($g) }}" data-lb="wwd" style="aspect-ratio:1;{{ $k % 2 ? 'margin-top:40px' : '' }}"><img src="{{ Website::img($g) }}" alt="Chisel & Wood interior" loading="lazy"></a>
                @endforeach
            </div>
        @endif
    </div>
</section>
@endif

{{-- 6. design studio as tall project cards --}}
@if($studio->count())
<section class="section">
    <div class="wrap">
        @include('web.partials.shead', ['tag' => 'Interior design studio', 'title' => 'Creative spaces that *define* your style', 'text' => 'From consultation and concept to project management and execution - every room designed around the way you live.'])
        <div class="grid g3" data-stagger="up">
            @foreach($studio->take(3) as $e)
                <a class="proj" href="{{ $e->url() }}">
                    <div class="card-img">@if($e->coverUrl())<img src="{{ $e->coverUrl() }}" alt="{{ $e->title }}" loading="lazy">@endif<span class="pill">Design studio</span></div>
                    <h3>{{ $e->title }}</h3>
                    <div class="meta">{{ \Illuminate\Support\Str::limit($e->summary(80), 80) }}</div>
                </a>
            @endforeach
        </div>
        <p class="center" style="margin-top:40px"><a class="btn btn-dark" href="{{ route('web.studio.index') }}">Explore the studio <i class="arr fa-solid fa-arrow-right"></i></a></p>
    </div>
</section>
@endif

@include('web.partials.sections', ['only' => ['steps']])

{{-- 7. studio + partner services --}}
@if($services)
<section class="section bg-2">
    <div class="wrap grid g2">
        @foreach($services as $i => $s)
            <div class="card" data-anim="{{ $i ? 'right' : 'left' }}">
                <div class="card-img" style="aspect-ratio:16/10"><img src="{{ Website::img($s['image'], $i ? 'partner-1.jpg' : 'design.jpg') }}" alt="" loading="lazy"><span class="pill">{{ $i ? 'Partnership' : 'Studio' }}</span></div>
                <div class="card-body" style="padding:30px">
                    <h3 style="font-size:30px">{{ $s['title'] }}</h3>
                    <p>{{ $s['text'] }}</p>
                    <a class="link" href="{{ $s['link'] ? url($s['link']) : route('web.studio.index') }}">Learn more <i class="fa-solid fa-arrow-right"></i></a>
                </div>
            </div>
        @endforeach
    </div>
</section>
@endif

{{-- 8. living space ideas --}}
@if($ideas->count())
<section class="section">
    <div class="wrap">
        @include('web.partials.shead', ['tag' => 'Living space ideas', 'title' => 'Ideas for *every room*', 'text' => 'Bedrooms, kitchens, offices, restaurants and shops - browse room-by-room inspiration from our designers.'])
        <div class="grid g3" data-stagger="up">@foreach($ideas as $e) @include('web.partials.card', ['e' => $e]) @endforeach</div>
        <p class="center" style="margin-top:40px"><a class="btn btn-dark" href="{{ route('web.idea.index') }}">All ideas <i class="arr fa-solid fa-arrow-right"></i></a></p>
    </div>
</section>
@endif

@include('web.partials.sections', ['only' => ['estimators', 'testimonials', 'video'], 'testimonials' => $testimonials])

{{-- 9. team --}}
@if($team->count())
<section class="section">
    <div class="wrap">
        @include('web.partials.shead', ['tag' => 'Our team', 'title' => 'Meet the *people* behind your home'])
        <div class="team">
            <div class="team-photo" id="team-photo" data-anim="left">@foreach($team as $m)<img src="{{ $m->coverUrl() ?: asset('build/assets/images/site/consult.jpg') }}" alt="{{ $m->title }}" loading="lazy">@endforeach</div>
            <ul class="team-list" data-swap="team-photo" data-anim="right">
                @foreach($team as $i => $m)
                    <li tabindex="0"><small>{{ str_pad($i + 1, 2, '0', STR_PAD_LEFT) }}</small><b>{{ $m->title }}</b><span>{{ $m->meta('role') ?: 'Chisel & Wood' }}</span><i class="fa-solid fa-arrow-right" style="color:var(--gold)"></i>
                        @if($m->summary(400))<p>{{ $m->summary(400) }}</p>@endif</li>
                @endforeach
            </ul>
        </div>
    </div>
</section>
@endif

{{-- 10. furniture & catalogues --}}
@if($products->count() || $catalogues->count())
<section class="section bg-2">
    <div class="wrap">
        @include('web.partials.shead', ['tag' => 'Furniture', 'title' => 'High-quality *designer furniture* for your home', 'text' => 'Sofas, beds, tables, consoles and imported collections - browse, then ask us for finishes and prices.'])
        <div class="grid g4" data-stagger="up">@foreach($products->concat($catalogues)->take(8) as $e) @include('web.partials.card', ['e' => $e]) @endforeach</div>
        <p class="center" style="margin-top:40px"><a class="btn btn-dark" href="{{ route('web.catalogue.index') }}">All catalogues <i class="arr fa-solid fa-arrow-right"></i></a></p>
    </div>
</section>
@endif

@include('web.partials.sections', ['only' => ['partners']])

@if($posts->count())
<section class="section">
    <div class="wrap">
        @include('web.partials.shead', ['tag' => 'From the blog', 'title' => 'Take a look at our *latest* articles'])
        <div class="grid g3" data-stagger="up">@foreach($posts as $e) @include('web.partials.card', ['e' => $e]) @endforeach</div>
    </div>
</section>
@endif
@endsection
