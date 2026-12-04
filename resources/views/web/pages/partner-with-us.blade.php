@extends('web.layout')
@php
    use App\Support\Website;
    $mine = old('form') === 'partner';
    $sent = session('enquiry_sent') && session('enquiry_form') === 'partner';
    $kind = $mine ? old('partner_kind') : null;
    $types = Website::blocks('partner_types');
@endphp
@section('title', 'Partner with us')
@section('description', 'Architects, real-estate firms, hotels, corporate offices, furniture brands, suppliers and contractors - partner with Chisel & Wood.')

@section('content')
@include('web.partials.banner', ['title' => 'Who can be a perfect partner?', 'text' => Website::blocks('tagline.text'), 'image' => asset('build/assets/images/site/partner-1.jpg'), 'current' => 'Partner with us'])

@if($types)
<section class="section sk sk-facade">
    <span class="wm light" style="top:20px" aria-hidden="true">partner</span>
    <div class="wrap">
        @include('web.partials.shead', ['tag' => 'Partner with us', 'title' => "Let's elevate *interior design* together", 'text' => 'We work with businesses that share our commitment to quality and creativity.'])
        @foreach($types as $i => $t)
            <div class="alt">
                <div class="frame reveal-img"><img src="{{ Website::img($t['image'], 'partner-2.jpg') }}" alt="" loading="lazy"></div>
                <div data-anim="{{ $i % 2 ? 'left' : 'right' }}">
                    <span class="num">{{ str_pad($i + 1, 2, '0', STR_PAD_LEFT) }}</span>
                    <h2 style="font-size:clamp(28px,3vw,42px)">{{ $t['title'] }}</h2>
                    @if($t['sub'])<p class="lead">{{ $t['sub'] }}</p>@endif
                    @if($t['text'])<div class="prose" style="font-size:16px">{!! preg_replace('#^<p><strong>[^<]*</strong>\s*</p>|^<strong>[^<]*</strong>#', '', $t['text']) !!}</div>@endif
                    <a class="btn btn-dark" href="#apply" style="margin-top:10px">Partner with us <i class="arr fa-solid fa-arrow-right"></i></a>
                </div>
            </div>
        @endforeach
    </div>
</section>
@endif

<section class="section bg-2 sk sk-floorplan" id="apply">
    <div class="wrap split" style="align-items:start">
        <div>
            <span class="tag" data-anim="up">Suppliers &amp; contractors</span>
            <h2 data-anim="up" style="--d:.1s;margin-top:20px">Become a <span class="hl">Chisel &amp; Wood</span> partner</h2>
            <p data-anim="up">Suppliers of materials and furniture, site contractors, architects and designers - tell us what you do and our partnerships team will get in touch.</p>
            <div class="grid" data-stagger="up" style="margin-top:26px">
                <div class="info-card"><i class="fa-solid fa-boxes-stacked"></i><div><h3>Suppliers</h3><p>Ply and laminates, tiles, stone, paints, electricals, décor, furniture and more.</p></div></div>
                <div class="info-card"><i class="fa-solid fa-helmet-safety"></i><div><h3>Contractors</h3><p>Installation, false ceiling, electrical, civil, painting and polishing teams.</p></div></div>
                <div class="info-card"><i class="fa-solid fa-compass-drafting"></i><div><h3>Architects &amp; designers</h3><p>Specify our furniture and execution for your clients.</p></div></div>
            </div>
        </div>
        <div class="box" data-anim="right">
            <h3>Partner application</h3>
            @if($sent)
                <div class="alert alert-ok" role="status"><i class="fa-solid fa-circle-check"></i> <span>{{ session('enquiry_sent') }}</span></div>
            @else
            <form class="form" method="POST" action="{{ route('web.enquiry') }}#apply" novalidate>
                @csrf
                <input type="hidden" name="form" value="partner"><input type="hidden" name="_t" value="">
                <div class="hp" aria-hidden="true"><input type="text" name="website" tabindex="-1" autocomplete="off"></div>
                @if($mine && $errors->any())<div class="alert alert-err" role="alert">Please check the highlighted fields.</div>@endif
                <div class="field {{ $mine && $errors->has('partner_kind') ? 'has-err' : '' }}">
                    <label>I want to partner as</label>
                    <div class="choice">
                        @foreach(['Supplier', 'Contractor', 'Professional'] as $k)
                            <label><input type="radio" name="partner_kind" value="{{ $k }}" data-partner-kind @checked($kind === $k)><span>{{ $k === 'Professional' ? 'Architect / designer' : $k }}</span></label>
                        @endforeach
                    </div>
                    @if($mine && $errors->has('partner_kind'))<div class="err">{{ $errors->first('partner_kind') }}</div>@endif
                </div>
                @foreach(['Supplier' => Website::PARTNER_VENDOR, 'Contractor' => Website::PARTNER_CONTRACTOR, 'Professional' => Website::PARTNER_PROFESSIONAL] as $k => $opts)
                    <div class="field" data-partner-cats="{{ $k }}" @if($kind !== $k) hidden @endif>
                        <label for="pc-{{ $k }}">Category</label>
                        <select id="pc-{{ $k }}" name="partner_category" @disabled($kind !== $k)>
                            <option value="">Choose…</option>
                            @foreach($opts as $o)<option @selected($mine && old('partner_category') === $o)>{{ $o }}</option>@endforeach
                        </select>
                    </div>
                @endforeach
                <div class="field"><label for="p-firm">Firm / company</label><input id="p-firm" name="firm" value="{{ $mine ? old('firm') : '' }}" autocomplete="organization"></div>
                <div class="field {{ $mine && $errors->has('name') ? 'has-err' : '' }}"><label for="p-name">Your name</label><input id="p-name" name="name" required value="{{ $mine ? old('name') : '' }}" autocomplete="name">
                    @if($mine && $errors->has('name'))<div class="err">{{ $errors->first('name') }}</div>@endif</div>
                <div class="row2">
                    <div class="field {{ $mine && $errors->has('phone') ? 'has-err' : '' }}"><label for="p-phone">Phone</label><input id="p-phone" name="phone" type="tel" required value="{{ $mine ? old('phone') : '' }}" autocomplete="tel">
                        @if($mine && $errors->has('phone'))<div class="err">{{ $errors->first('phone') }}</div>@endif</div>
                    <div class="field"><label for="p-email">Email</label><input id="p-email" name="email" type="email" value="{{ $mine ? old('email') : '' }}" autocomplete="email"></div>
                </div>
                <div class="field"><label for="p-city">City</label><input id="p-city" name="city" value="{{ $mine ? old('city') : '' }}"></div>
                <div class="field"><label for="p-msg">Tell us about your work (optional)</label><textarea id="p-msg" name="message" maxlength="2000">{{ $mine ? old('message') : '' }}</textarea></div>
                <button class="btn btn-gold btn-block" type="submit">Send application <i class="arr fa-solid fa-arrow-right"></i></button>
            </form>
            @endif
        </div>
    </div>
</section>

{{-- WordPress: "What our Clients say?" --}}
@include('web.partials.sections', ['only' => ['testimonials']])
@endsection
