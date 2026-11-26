{{--
    Reusable page sections built from the imported content (App\Support\Website::blocks()).
    @include('web.partials.sections', ['only' => ['steps', 'stats', 'testimonials', 'partners', 'estimators', 'video', 'cta']])
    Pass 'testimonials' (collection) when including that section.
--}}
@php use App\Support\Website; $only = $only ?? []; @endphp

@foreach($only as $sec)
@switch($sec)

@case('steps')
@if($steps = Website::blocks('steps'))
<section class="section">
    <span class="wm light" style="top:40px" aria-hidden="true">process</span>
    <div class="wrap">
        @include('web.partials.shead', ['tag' => 'How we work', 'title' => 'Five clear steps to your *dream home*', 'text' => 'One team designs, manufactures and installs - and you pay as the work progresses.'])
        <div class="steps" data-stagger="up">
            @foreach($steps as $i => $s)
                <div class="step">
                    <div class="ico">@if($s['icon'])<img src="{{ Website::img($s['icon']) }}" alt="" loading="lazy">@endif</div>
                    <h3><em>{{ str_pad($i + 1, 2, '0', STR_PAD_LEFT) }}.</em> {{ $s['title'] }}</h3>
                    @if($s['note'])<span class="note">{{ $s['note'] }}</span>@endif
                    <span class="big" aria-hidden="true">{{ str_pad($i + 1, 2, '0', STR_PAD_LEFT) }}</span>
                </div>
            @endforeach
        </div>
        <p class="center" style="margin-top:46px" data-anim="up">We've been working hard to impress you. <a class="link" href="{{ route('web.get-a-quote') }}" data-consult="How we work">Start yours today</a></p>
    </div>
</section>
@endif
@break

@case('stats')
@if($stats = Website::blocks('stats'))
<section class="section tight">
    <div class="wrap">
        <div class="stats" data-stagger="up">
            @foreach($stats as $s)
                <div class="stat"><b data-count="{{ $s['value'] }}" data-suffix="{{ $s['plus'] ? '+' : '' }}">{{ number_format($s['value']) }}{{ $s['plus'] ? '+' : '' }}</b><h4>{{ $s['label'] }}</h4></div>
            @endforeach
        </div>
    </div>
</section>
@endif
@break

@case('testimonials')
@if(isset($testimonials) && $testimonials->count())
<section class="section bg-2">
    <div class="wrap">
        <div class="shead">
            <div data-anim="left"><span class="tag">Client diaries</span></div>
            <div style="display:flex;justify-content:space-between;align-items:end;gap:20px;flex-wrap:wrap">
                <h2 data-anim="up" style="margin:0">Here's what <span class="hl">our clients</span> say</h2>
            </div>
        </div>
        <div class="tslider" data-slider>
            <div class="ttrack" data-stagger="up">@foreach($testimonials as $t) @include('web.partials.quote', ['t' => $t]) @endforeach</div>
            <div class="tnav" style="justify-content:flex-end;margin-top:22px">
                <button class="circle" type="button" data-dir="-1" aria-label="Previous"><i class="fa-solid fa-arrow-left"></i></button>
                <button class="circle" type="button" data-dir="1" aria-label="Next"><i class="fa-solid fa-arrow-right"></i></button>
            </div>
        </div>
    </div>
</section>
@endif
@break

@case('partners')
@if($logos = Website::blocks('partners'))
<section class="section tight">
    <div class="wrap">
        <p class="center" style="margin-bottom:30px" data-anim="up"><span class="tag">Our trusted partners</span></p>
    </div>
    <div class="marquee" aria-label="Partner brands">
        <div class="marquee-track">
            @foreach(array_merge($logos, $logos) as $k => $l)<div class="logo-tile" @if($k >= count($logos)) aria-hidden="true" @endif><img src="{{ Website::img($l) }}" alt="{{ $k < count($logos) ? 'Partner brand' : '' }}" loading="lazy"></div>@endforeach
        </div>
    </div>
</section>
@endif
@break

@case('estimators')
@if($est = Website::blocks('estimators'))
<section class="section bg-2">
    <div class="wrap">
        @include('web.partials.shead', ['tag' => 'Price estimator', 'title' => 'Calculate the *approximate cost* of your interiors', 'text' => 'Answer a few quick questions and a designer sends you an approximate cost - free.'])
        <div class="grid g5" data-stagger="up">
            @foreach($est as $e)
                @php $href = $e['link'] ? url($e['link']) : route('web.get-a-quote'); @endphp
                <a class="est-card" href="{{ $href }}" @unless($e['link']) data-consult="{{ $e['title'] }} estimate" @endunless>
                    @if($e['icon'])<img src="{{ Website::img($e['icon']) }}" alt="" loading="lazy">@endif
                    <h3>{{ $e['title'] }}</h3>
                    <p>{{ $e['link'] ? $e['text'] : 'Get an approximate costing for your ' . strtolower($e['title']) . ' interiors.' }}</p>
                    <span class="link">Calculate <i class="fa-solid fa-arrow-right"></i></span>
                </a>
            @endforeach
        </div>
    </div>
</section>
@endif
@break

@case('video')
@php $v = Website::blocks('video_consult', []); @endphp
<section class="section">
    <div class="wrap">
        <div class="vcta" data-anim="zoom">
            <img src="{{ Website::img($v['image'] ?? null, 'video-call.jpg') }}" alt="" loading="lazy">
            <button class="play" type="button" data-consult="Video consultation" aria-label="Book a video consultation"><i class="fa-solid fa-video"></i></button>
            <div class="in">
                <h2>{{ $v['title'] ?? 'Design consultation via video calls' }}</h2>
                <div>
                    @if(! empty($v['eyebrow']))<span class="tag" style="background:rgba(255,255,255,.12);color:#fff;border-color:rgba(255,255,255,.2)">{{ $v['eyebrow'] }}</span>@endif
                    <p style="margin-top:14px">{{ $v['text'] ?? '' }}</p>
                    <a class="btn btn-gold" href="{{ route('web.get-a-quote') }}" data-consult="Video consultation">Book free consultation <i class="arr fa-solid fa-arrow-right"></i></a>
                </div>
            </div>
        </div>
    </div>
</section>
@break

@case('cta')
<section class="section tight">
    <div class="wrap">
        <div class="vcta" style="min-height:420px" data-anim="zoom">
            <img src="{{ asset('build/assets/images/site/consult.jpg') }}" alt="" loading="lazy">
            <div class="in">
                <h2 style="font-size:clamp(36px,5vw,72px)">Unlock your dream home today!</h2>
                <div><p>Share your ideas, preferences and budget - a designer will call you back and plan it with you.</p>
                    <a class="btn btn-gold" href="{{ route('web.get-a-quote') }}" data-consult="Dream home CTA">Book a free consultation <i class="arr fa-solid fa-arrow-right"></i></a></div>
            </div>
        </div>
    </div>
</section>
@break

@endswitch
@endforeach
