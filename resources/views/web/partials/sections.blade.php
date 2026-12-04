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
<section class="section sk sk-grid-floor">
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
<section class="section tight sk sk-city">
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
@php $testimonials ??= \App\Models\WebEntry::live('testimonial')->ordered()->take(8)->get(); @endphp
@if($testimonials->count())
<section class="section bg-2 sk sk-floorplan">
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
{{-- "Our trusted partners": small centred title between two hairlines, then a slow sliding row of plain greyscale logos (colour on hover) --}}
@if($logos = Website::blocks('partners'))
<section class="partners">
    <div class="wrap">
        <h2 class="partners-title" data-anim="up"><span>Our <b class="hl">{{ count($logos) }}+</b> Trusted Partner Brands</span></h2>
    </div>
    <div class="partners-strip" aria-label="Partner brands">
        <div class="partners-track">
            @foreach(array_merge($logos, $logos) as $k => $l)<div class="partners-item" @if($k >= count($logos)) aria-hidden="true" @endif><img src="{{ Website::img($l) }}" alt="{{ $k < count($logos) ? 'Partner brand' : '' }}" loading="lazy"></div>@endforeach
        </div>
    </div>
</section>
@endif
@break

@case('estimators')
@if($est = Website::blocks('estimators'))
<section class="section bg-2 sk sk-house-wide">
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

{{-- end-to-end interior solutions (WordPress: About, Get a quote) --}}
@case('solutions')
@if($sol = Website::blocks('solutions'))
<section class="section bg-2 sk sk-city">
    <div class="wrap">
        @include('web.partials.shead', ['tag' => 'Interior solutions', 'title' => 'End-to-end *interior solutions*', 'text' => 'Everything a home needs, designed, made and installed by one team.'])
        <div class="tiles" data-stagger="zoom">
            @foreach($sol as $s)<div class="tile icon">@if($s['image'])<img src="{{ Website::img($s['image']) }}" alt="" loading="lazy">@endif<span>{{ $s['title'] }}</span></div>@endforeach
        </div>
    </div>
</section>
@endif
@break

{{-- team members (WordPress: About, Career) --}}
@case('team')
@php $team ??= \App\Models\WebEntry::live('team')->ordered()->get(); @endphp
@if($team->count())
<section class="section sk sk-house">
    <div class="wrap">
        @include('web.partials.shead', ['tag' => 'Our team', 'title' => $teamTitle ?? 'Meet the *people* behind your home'])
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
@break

{{-- a strip of another content type, e.g. ['related' => ['idea', 'Living space *ideas*', 'Tag']] (WordPress: studio page shows ideas, ideas page shows projects) --}}
@case('related')
@php [$rType, $rTitle, $rTag] = $related; $rItems = \App\Models\WebEntry::live($rType)->ordered()->take(6)->get(); @endphp
@if($rItems->count())
<section class="section bg-2 sk sk-floorplan">
    <div class="wrap">
        <div class="shead">
            <div data-anim="left"><span class="tag">{{ $rTag }}</span></div>
            <div style="display:flex;justify-content:space-between;align-items:end;gap:20px;flex-wrap:wrap">
                <h2 data-anim="up" style="margin:0">{!! preg_replace('/\*(.+?)\*/', '<span class="hl">$1</span>', e($rTitle)) !!}</h2>
                <a class="btn btn-gold" href="{{ route('web.' . $rType . '.index') }}" data-anim="up">View all <i class="arr fa-solid fa-arrow-right"></i></a>
            </div>
        </div>
        <div class="grid g3" data-stagger="up">@foreach($rItems as $e) @include('web.partials.card', ['e' => $e]) @endforeach</div>
    </div>
</section>
@endif
@break

{{-- "Designs for every budget" call-back form, shown on every WordPress page --}}
@case('budget')
<section class="section bg-2 sk sk-house-wide">
    <div class="wrap split">
        <div>
            <span class="tag" data-anim="left">Get a quote</span>
            <h2 data-anim="up" style="--d:.1s;margin-top:20px">Designs for <span class="hl">every budget</span></h2>
            <p class="lead" data-anim="up" style="--d:.2s">Tell us about your home - a designer will call you back with ideas and an estimate that fits your budget.</p>
            <ul class="ticks" data-anim="up" style="--d:.3s"><li>Free consultation and site visit</li><li>3D designs before work starts</li><li>Transparent, itemised quote</li></ul>
        </div>
        <div class="box" data-anim="right">@include('web.partials.form', ['form' => 'banner', 'button' => 'Get free quote', 'id' => 'budget'])</div>
    </div>
</section>
@break

@endswitch
@endforeach
