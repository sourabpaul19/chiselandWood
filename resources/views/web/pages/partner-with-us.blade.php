@extends('web.layout')
@php
    use App\Support\Website;
    $mine = old('form') === 'partner';
    $sent = session('enquiry_sent') && session('enquiry_form') === 'partner';
    $kind = $mine ? old('partner_kind') : null;
@endphp
@section('title', 'Partner with us')
@section('description', 'Suppliers, contractors, architects and designers - partner with Chisel & Wood and grow with us.')

@section('content')
<section class="page-hero has-img">
    <img src="{{ asset('build/assets/images/site/partner-1.jpg') }}" alt="">
    <div class="wrap">
        <div class="crumbs"><a href="{{ route('home') }}">Home</a> / Partner with us</div>
        <span class="eyebrow">Partner with us</span>
        <h1>Let's elevate interiors together</h1>
        <p class="lead">We work with suppliers, contractors and design professionals who share our commitment to quality and creativity.</p>
    </div>
</section>

<section class="section">
    <div class="wrap split" style="align-items:start">
        <div>
            <span class="eyebrow">Who can be a perfect partner?</span>
            <h2>Three ways to work with us</h2>
            <div class="grid" style="margin-top:24px">
                <div class="tile"><i class="fa-solid fa-boxes-stacked"></i><h3>Suppliers</h3><p>Ply and laminates, tiles, stone, paints, electricals, décor, furniture and more - supply our projects and showroom.</p></div>
                <div class="tile"><i class="fa-solid fa-helmet-safety"></i><h3>Contractors</h3><p>Furniture installation, false ceilings, electrical, civil, painting and polishing teams for our sites.</p></div>
                <div class="tile"><i class="fa-solid fa-compass-drafting"></i><h3>Architects &amp; designers</h3><p>Specify our furniture and execution for your clients, with partner pricing and a dedicated contact.</p></div>
            </div>
        </div>
        <div class="form-card">
            <h3>Partner application</h3>
            <p class="muted" style="font-size:15px">Our partnerships team reviews every application.</p>
            @if($sent)
                <div class="alert alert-ok" role="status"><i class="fa-solid fa-circle-check"></i> <span>{{ session('enquiry_sent') }}</span></div>
            @else
            <form class="form" method="POST" action="{{ route('web.enquiry') }}" novalidate>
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
                <div class="row">
                    <div class="field {{ $mine && $errors->has('phone') ? 'has-err' : '' }}"><label for="p-phone">Phone</label><input id="p-phone" name="phone" type="tel" required value="{{ $mine ? old('phone') : '' }}" autocomplete="tel">
                        @if($mine && $errors->has('phone'))<div class="err">{{ $errors->first('phone') }}</div>@endif</div>
                    <div class="field"><label for="p-email">Email</label><input id="p-email" name="email" type="email" value="{{ $mine ? old('email') : '' }}" autocomplete="email"></div>
                </div>
                <div class="field"><label for="p-city">City</label><input id="p-city" name="city" value="{{ $mine ? old('city') : '' }}"></div>
                <div class="field"><label for="p-msg">Tell us about your work (optional)</label><textarea id="p-msg" name="message" maxlength="2000">{{ $mine ? old('message') : '' }}</textarea></div>
                <button class="btn btn-primary btn-block" type="submit">Send application <i class="fa-solid fa-arrow-right"></i></button>
            </form>
            @endif
        </div>
    </div>
</section>
@endsection
