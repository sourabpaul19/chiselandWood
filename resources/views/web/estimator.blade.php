@extends('web.layout')
@php
    $home = $kind === 'home';
    $form = $home ? 'estimate-home' : 'estimate-kitchen';
    $sent = session('enquiry_sent') && session('enquiry_form') === $form;
    $mine = old('form') === $form;
    $packages = [
        'Essentials' => ['Laminate finishes', 'Standard hardware', 'Practical, budget-smart layouts'],
        'Premium' => ['Acrylic / PU finishes', 'Soft-close branded hardware', 'Lighting and décor accents'],
        'Luxury' => ['Veneer, lacquer and stone', 'Premium imported fittings', 'Fully bespoke design'],
    ];
    $sizes = ['1 BHK' => null, '2 BHK' => [800, 'Compact (below 800 sq ft)', 'Large (above 800 sq ft)'], '3 BHK' => [1200, 'Compact (below 1,200 sq ft)', 'Large (above 1,200 sq ft)'],
        '4 BHK' => [1800, 'Compact (below 1,800 sq ft)', 'Large (above 1,800 sq ft)'], '5 BHK' => null];
    $walls = ['L-shaped' => ['A', 'B'], 'Straight' => ['A'], 'U-shaped' => ['A', 'B', 'C'], 'Parallel' => ['A', 'B']];
@endphp
@section('title', $home ? 'Home interior price estimator' : 'Modular kitchen price estimator')
@section('description', $home ? 'Get an approximate cost for your full home interiors in four quick steps.' : 'Get an approximate cost for your modular kitchen in four quick steps.')

@section('content')
@include('web.partials.banner', ['title' => $home ? 'Home price estimator' : 'Kitchen price estimator', 'text' => 'Calculate the approximate cost of doing up your interiors - four quick steps, free.', 'image' => asset('build/assets/images/site/' . ($home ? 'hero-2.jpg' : 'materials.jpg')), 'crumbs' => [['Price estimator', null]], 'current' => $home ? 'Full home' : 'Kitchen'])
<div class="wrap" style="margin-top:40px">
    <div class="chips" style="margin:0">
        <a class="chip {{ $home ? 'on' : '' }}" href="{{ route('web.estimator', 'home') }}">Full home</a>
        <a class="chip {{ $home ? '' : 'on' }}" href="{{ route('web.estimator', 'kitchen') }}">Kitchen</a>
    </div>
</div>

<section class="section sk sk-floorplan" style="padding-top:30px">
    <div class="wrap">
        @if($sent)
            <div class="box center" style="max-width:640px;margin:auto">
                <i class="fa-solid fa-circle-check" style="font-size:44px;color:var(--pos)"></i>
                <h2 style="margin-top:14px">Thank you!</h2>
                <p class="lead">{{ session('enquiry_sent') }}</p>
                <a class="btn btn-dark" href="{{ route('web.idea.index') }}">Browse ideas while you wait <i class="arr fa-solid fa-arrow-right"></i></a>
            </div>
        @else
        <form class="est" method="POST" action="{{ route('web.enquiry') }}" data-estimator novalidate>
            @csrf
            <input type="hidden" name="form" value="{{ $form }}"><input type="hidden" name="_t" value="">
            <div class="hp" aria-hidden="true"><input type="text" name="website" tabindex="-1" autocomplete="off"></div>
            <ol class="est-steps">
                <li><b>1</b> {{ $home ? 'Your home' : 'Layout' }}</li>
                <li><b>2</b> {{ $home ? 'Rooms' : 'Measurements' }}</li>
                <li><b>3</b> Package</li>
                <li><b>4</b> Your details</li>
            </ol>
            <div class="box">
                @if($mine && $errors->any())<div class="alert alert-err" role="alert" style="margin-bottom:16px">Please check your details: {{ $errors->first() }}</div>@endif

                @if($home)
                <div class="est-pane">
                    <h3>What size is your home?</h3>
                    <div class="field" data-need="bhk">
                        <div class="choice">@foreach(array_keys($sizes) as $b)<label><input type="radio" name="bhk" value="{{ $b }}" @checked($mine && old('bhk') === $b)><span>{{ $b }}</span></label>@endforeach</div>
                        <div class="err" hidden>Please choose one.</div>
                    </div>
                    @foreach($sizes as $b => $s) @if($s)
                        <div class="field" data-show-src="bhk" data-show-for="{{ $b }}" data-need="size" hidden style="margin-top:18px">
                            <label>And the carpet area?</label>
                            <div class="choice"><label><input type="radio" name="size" value="Compact"><span>{{ $s[1] }}</span></label><label><input type="radio" name="size" value="Large"><span>{{ $s[2] }}</span></label></div>
                            <div class="err" hidden>Please choose one.</div>
                        </div>
                    @endif @endforeach
                    <div class="est-nav"><span></span><button class="btn btn-gold" type="button" data-next>Continue <i class="arr fa-solid fa-arrow-right"></i></button></div>
                </div>
                <div class="est-pane">
                    <h3>Which rooms should we design?</h3>
                    @foreach(['living_room' => 'Living room', 'kitchen' => 'Kitchen', 'bedroom' => 'Bedroom', 'bathroom' => 'Bathroom', 'dining' => 'Dining'] as $k => $l)
                        <div class="counter"><span>{{ $l }}</span><div class="ctl">
                            <button type="button" data-d="-1" aria-label="Fewer {{ strtolower($l) }}s">−</button>
                            <output>{{ in_array($k, ['living_room', 'kitchen']) ? 1 : ($k === 'bedroom' ? 2 : 0) }}</output>
                            <input type="hidden" name="rooms[{{ $k }}]" value="{{ in_array($k, ['living_room', 'kitchen']) ? 1 : ($k === 'bedroom' ? 2 : 0) }}">
                            <button type="button" data-d="1" aria-label="More {{ strtolower($l) }}s">+</button></div></div>
                    @endforeach
                    <div class="est-nav"><button class="btn btn-ghost plain" type="button" data-prev>Back</button><button class="btn btn-gold" type="button" data-next>Continue <i class="arr fa-solid fa-arrow-right"></i></button></div>
                </div>
                @else
                <div class="est-pane">
                    <h3>What is your kitchen layout?</h3>
                    <div class="field" data-need="layout">
                        <div class="choice">@foreach(array_keys($walls) as $l)<label><input type="radio" name="layout" value="{{ $l }}" @checked($mine && old('layout') === $l)><span>{{ $l }}</span></label>@endforeach</div>
                        <div class="err" hidden>Please choose one.</div>
                    </div>
                    <div class="est-nav"><span></span><button class="btn btn-gold" type="button" data-next>Continue <i class="arr fa-solid fa-arrow-right"></i></button></div>
                </div>
                <div class="est-pane">
                    <h3>Wall lengths</h3>
                    <p class="muted">Approximate is fine - measure along the wall where the counter will go.</p>
                    @foreach($walls as $l => $ws)
                        <div data-show-src="layout" data-show-for="{{ $l }}" hidden>
                            <div class="form" style="display:grid;gap:14px;grid-template-columns:repeat({{ count($ws) }},1fr)">
                                @foreach($ws as $w)
                                    <div class="field" data-need="walls[{{ $w }}]"><label>Wall {{ $w }}</label>
                                        <select name="walls[{{ $w }}]"><option value="">ft</option>@for($f = 3; $f <= 20; $f++)<option value="{{ $f }}">{{ $f }} ft</option>@endfor</select>
                                        <div class="err" hidden>Required</div></div>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                    <div class="est-nav"><button class="btn btn-ghost plain" type="button" data-prev>Back</button><button class="btn btn-gold" type="button" data-next>Continue <i class="arr fa-solid fa-arrow-right"></i></button></div>
                </div>
                @endif

                <div class="est-pane">
                    <h3>Pick a package</h3>
                    <div class="field" data-need="package">
                        <div class="choice pkg" style="grid-template-columns:repeat(auto-fit,minmax(180px,1fr))">
                            @foreach($packages as $p => $f)<label><input type="radio" name="package" value="{{ $p }}" @checked($mine && old('package') === $p)><span>{{ $p }}<ul>@foreach($f as $x)<li>{{ $x }}</li>@endforeach</ul></span></label>@endforeach
                        </div>
                        <div class="err" hidden>Please choose one.</div>
                    </div>
                    <div class="est-nav"><button class="btn btn-ghost plain" type="button" data-prev>Back</button><button class="btn btn-gold" type="button" data-next>Continue <i class="arr fa-solid fa-arrow-right"></i></button></div>
                </div>

                <div class="est-pane">
                    <h3>Where should we send your estimate?</h3>
                    <div class="form">
                        <div class="field" data-need="name"><label for="e-name">Name</label><input id="e-name" name="name" required value="{{ $mine ? old('name') : '' }}" autocomplete="name"><div class="err" hidden>Required</div></div>
                        <div class="row2">
                            <div class="field" data-need="phone"><label for="e-phone">Phone</label><input id="e-phone" name="phone" type="tel" required value="{{ $mine ? old('phone') : '' }}" autocomplete="tel"><div class="err" hidden>Required</div></div>
                            <div class="field"><label for="e-email">Email</label><input id="e-email" name="email" type="email" value="{{ $mine ? old('email') : '' }}" autocomplete="email"></div>
                        </div>
                        <div class="row2">
                            <div class="field"><label for="e-prop">Property / society name</label><input id="e-prop" name="property" value="{{ $mine ? old('property') : '' }}"></div>
                            <div class="field"><label for="e-city">City</label><input id="e-city" name="city" value="{{ $mine ? old('city') : '' }}"></div>
                        </div>
                    </div>
                    <div class="est-nav"><button class="btn btn-ghost plain" type="button" data-prev>Back</button><button class="btn btn-gold" type="submit">Get my estimate <i class="arr fa-solid fa-arrow-right"></i></button></div>
                    <p class="form-note" style="margin-top:12px">Estimates are approximate; the final price depends on measurements and materials you choose.</p>
                </div>
            </div>
        </form>
        @endif
    </div>
</section>
@endsection
