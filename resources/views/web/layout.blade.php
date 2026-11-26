@php
    use App\Support\Website;
    $title = trim($__env->yieldContent('title'));
    $desc = trim($__env->yieldContent('description')) ?: 'Chisel & Wood - interior designers and furniture manufacturers. Design, furniture and turnkey execution for homes, offices and hospitality.';
    $nav = [
        ['Studio', [
            ['Interior design studio', route('web.studio.index')],
            ['Living space ideas', route('web.idea.index')],
            ['Portfolio', route('web.project.index')],
        ]],
        ['Products', [
            ['Furniture', route('web.product.index')],
            ['Catalogues', route('web.catalogue.index')],
            ['Home price estimator', route('web.estimator', 'home')],
            ['Kitchen price estimator', route('web.estimator', 'kitchen')],
        ]],
        ['Company', [
            ['About us', route('web.about')],
            ['Why us', route('web.why-us')],
            ['Partner with us', route('web.partner-with-us')],
            ['Careers', route('web.careers')],
            ['Blog', route('web.post.index')],
        ]],
    ];
    $wa = Website::whatsappHref();
    $tagline = Website::blocks('tagline.title') ?: 'Luxury that defines you';
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ? $title . ' · Chisel & Wood' : 'Chisel & Wood · ' . $tagline }}</title>
    <meta name="description" content="{{ $desc }}">
    <link rel="canonical" href="{{ url()->current() }}">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="Chisel & Wood">
    <meta property="og:title" content="{{ $title ?: 'Chisel & Wood' }}">
    <meta property="og:description" content="{{ $desc }}">
    <meta property="og:image" content="{{ trim($__env->yieldContent('og_image')) ?: asset('build/assets/images/site/hero-1.jpg') }}">
    <meta name="theme-color" content="#1c1c1d">
    <link rel="icon" href="{{ setting('favicon') ? asset('storage/' . setting('favicon')) : asset('build/assets/images/favicon.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cal+Sans&family=Golos+Text:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link rel="stylesheet" href="{{ asset('build/assets/css/site.css') }}?v={{ filemtime(public_path('build/assets/css/site.css')) }}">
    <script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@type' => 'HomeAndConstructionBusiness', 'name' => 'Chisel & Wood', 'url' => url('/'),
        'logo' => asset('build/assets/images/site/logo.png'), 'telephone' => Website::get('web_phone'), 'email' => Website::get('web_email'), 'address' => Website::address()], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
    @stack('head')
</head>
<body class="@yield('body_class')">
<a class="skip" href="#main">Skip to content</a>

<header class="site-header">
    <div class="wrap">
        <a class="brand" href="{{ route('home') }}" aria-label="Chisel & Wood home">
            <img class="on-dark" src="{{ asset('build/assets/images/site/logo-white.png') }}" alt="Chisel & Wood" width="93" height="56">
            <img class="on-light" src="{{ asset('build/assets/images/site/logo.png') }}" alt="" width="93" height="56">
        </a>
        <nav class="nav" aria-label="Main">
            <a href="{{ route('home') }}" @if(request()->routeIs('home')) aria-current="page" @endif>Home</a>
            @foreach($nav as [$group, $links])
                <div class="dd">
                    <button type="button" aria-expanded="false">{{ $group }} <i class="fa-solid fa-chevron-down"></i></button>
                    <div class="dd-menu">@foreach($links as [$l, $u])<a href="{{ $u }}">{{ $l }}</a>@endforeach</div>
                </div>
            @endforeach
            <a href="{{ route('web.contact') }}" @if(request()->routeIs('web.contact')) aria-current="page" @endif>Contact Us</a>
        </nav>
        <div class="head-right">
            <a class="call" href="{{ Website::telHref() }}"><i class="fa-solid fa-phone-volume"></i><span><small>Call us</small><b>{{ Website::get('web_phone') }}</b></span></a>
            <a class="btn btn-gold plain" href="{{ route('web.get-a-quote') }}" data-consult="Get a quote">Get A Quote</a>
            <a class="icon-btn" href="{{ auth()->check() ? route('dashboard') : route('login') }}" title="{{ auth()->check() ? 'My portal' : 'Portal login' }}" aria-label="{{ auth()->check() ? 'My portal' : 'Portal login' }}"><i class="fa-regular fa-user"></i></a>
            <button class="icon-btn" type="button" data-panel aria-label="Open menu" aria-controls="panel"><i class="fa-solid fa-grip"></i></button>
        </div>
    </div>
</header>

<div class="panel" id="panel" aria-hidden="true">
    <div class="panel-bg"></div>
    <div class="panel-in" role="dialog" aria-label="Menu">
        <div class="panel-top">
            <img src="{{ asset('build/assets/images/site/logo.png') }}" alt="Chisel & Wood">
            <button class="circle panel-close" type="button" data-panel aria-label="Close menu"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <nav aria-label="Menu">
            <a href="{{ route('home') }}">Home <i class="fa-solid fa-arrow-right"></i></a>
            @foreach($nav as [$group, $links])
                <div class="grp">{{ $group }}</div>
                @foreach($links as [$l, $u])<a href="{{ $u }}">{{ $l }} <i class="fa-solid fa-arrow-right"></i></a>@endforeach
            @endforeach
            <div class="grp">Talk to us</div>
            <a href="{{ route('web.contact') }}">Contact us <i class="fa-solid fa-arrow-right"></i></a>
            <a href="{{ auth()->check() ? route('dashboard') : route('login') }}">{{ auth()->check() ? 'My portal' : 'Portal login' }} <i class="fa-regular fa-user"></i></a>
        </nav>
        <div class="info">
            <p class="muted">Call us</p><b><a href="{{ Website::telHref() }}">{{ Website::get('web_phone') }}</a></b>
            @if(Website::get('web_phone2'))<b><a href="tel:{{ preg_replace('/[^0-9+]/', '', Website::get('web_phone2')) }}">{{ Website::get('web_phone2') }}</a></b>@endif
            <p class="muted" style="margin-top:14px">Email</p><b><a href="mailto:{{ Website::get('web_email') }}">{{ Website::get('web_email') }}</a></b>
            @if($addr = Website::address())<p class="muted" style="margin-top:14px">Office</p><p>{{ $addr }}</p>@endif
        </div>
        <a class="btn btn-gold btn-block" href="{{ route('web.get-a-quote') }}" data-consult="Free consultation">Book a free consultation <i class="arr fa-solid fa-arrow-right"></i></a>
    </div>
</div>

<main id="main">
    @yield('content')
</main>

<footer class="site-footer">
    <img class="bgimg" src="{{ asset('build/assets/images/site/hero-2.jpg') }}" alt="" loading="lazy">
    <div class="wrap">
        <div class="foot-top" data-anim="up">
            <h2>{{ Website::blocks('tagline.sub') ?: 'Create a living world exactly as you like it' }}</h2>
            <a class="btn btn-gold" href="{{ route('web.get-a-quote') }}" data-consult="Footer">Book a free consultation <i class="arr fa-solid fa-arrow-right"></i></a>
        </div>
        <div class="foot-cols">
            <div>
                <img class="logo" src="{{ asset('build/assets/images/site/logo-white.png') }}" alt="Chisel & Wood" width="110" height="66" loading="lazy">
                <p style="color:#fff;font-family:var(--display);font-size:18px;margin-bottom:10px">{{ $tagline }}</p>
                @if($addr = Website::address())<p>{{ $addr }}</p>@endif
                @if($s = Website::socials())
                    <div class="socials">@foreach($s as $k => $u)<a href="{{ $u }}" target="_blank" rel="noopener" aria-label="{{ ucfirst($k) }}"><i class="fa-brands fa-{{ $k === 'linkedin' ? 'linkedin-in' : ($k === 'facebook' ? 'facebook-f' : $k) }}"></i></a>@endforeach</div>
                @endif
            </div>
            <div>
                <h4>Explore</h4>
                <ul>
                    <li><a href="{{ route('web.studio.index') }}">Design studio</a></li>
                    <li><a href="{{ route('web.idea.index') }}">Living space ideas</a></li>
                    <li><a href="{{ route('web.project.index') }}">Portfolio</a></li>
                    <li><a href="{{ route('web.product.index') }}">Furniture</a></li>
                    <li><a href="{{ route('web.catalogue.index') }}">Catalogues</a></li>
                    <li><a href="{{ route('web.estimator', 'home') }}">Price estimator</a></li>
                </ul>
            </div>
            <div>
                <h4>Company</h4>
                <ul>
                    <li><a href="{{ route('web.about') }}">About us</a></li>
                    <li><a href="{{ route('web.why-us') }}">Why us</a></li>
                    <li><a href="{{ route('web.partner-with-us') }}">Partner with us</a></li>
                    <li><a href="{{ route('web.careers') }}">Careers</a></li>
                    <li><a href="{{ route('web.post.index') }}">Blog</a></li>
                    <li><a href="{{ route('web.contact') }}">Contact us</a></li>
                </ul>
            </div>
            <div>
                <h4>Get in touch</h4>
                <a class="big gold" href="{{ Website::telHref() }}">{{ Website::get('web_phone') }}</a>
                @if(Website::get('web_phone2'))<a class="big" style="font-size:20px;margin-top:4px" href="tel:{{ preg_replace('/[^0-9+]/', '', Website::get('web_phone2')) }}">{{ Website::get('web_phone2') }}</a>@endif
                <a class="big" style="margin-top:14px" href="mailto:{{ Website::get('web_email') }}">{{ Website::get('web_email') }}</a>
                @if(Website::get('web_hours'))<p style="margin-top:14px">{{ Website::get('web_hours') }}</p>@endif
            </div>
        </div>
        <div class="foot-bottom">
            <span>&copy; {{ date('Y') }} {{ setting('company_name') ?: 'Chisel & Wood' }}. All rights reserved.</span>
            <span><a href="{{ route('web.privacy-policy') }}">Privacy policy</a> &nbsp;·&nbsp; <a href="{{ route('login') }}">Portal login</a></span>
        </div>
    </div>
    <div class="foot-wm" aria-hidden="true">chisel&amp;wood</div>
</footer>

@if($wa)<a class="wa" href="{{ $wa }}" target="_blank" rel="noopener" aria-label="Chat on WhatsApp"><i class="fa-brands fa-whatsapp"></i></a>@endif
<button class="to-top" type="button" aria-label="Back to top"><i class="fa-solid fa-arrow-up"></i></button>

<dialog class="modal" id="consult" aria-labelledby="consult-t">
    <div class="modal-in">
        <button class="circle modal-x" type="button" onclick="this.closest('dialog').close()" aria-label="Close"><i class="fa-solid fa-xmark"></i></button>
        <span class="tag">Free consultation</span>
        <h3 id="consult-t" style="font-size:32px;margin-top:16px">Talk to a designer</h3>
        <p style="font-size:15px">Share a few details and we will call you back - no obligation.</p>
        @include('web.partials.form', ['form' => 'consultation', 'button' => 'Request a call back', 'id' => 'dlg'])
    </div>
</dialog>

<div class="lb" id="lb" role="dialog" aria-label="Image viewer">
    <img alt="">
    <button class="x" type="button" aria-label="Close"><i class="fa-solid fa-xmark"></i></button>
    <button class="prev" type="button" aria-label="Previous"><i class="fa-solid fa-chevron-left"></i></button>
    <button class="next" type="button" aria-label="Next"><i class="fa-solid fa-chevron-right"></i></button>
</div>

<script src="{{ asset('build/assets/js/site.js') }}?v={{ filemtime(public_path('build/assets/js/site.js')) }}" defer></script>
@if((session('enquiry_sent') && session('enquiry_form') === 'consultation') || (old('form') === 'consultation' && $errors->any()))
<script>document.addEventListener('DOMContentLoaded', function () { var d = document.getElementById('consult'); if (d && d.showModal) d.showModal(); });</script>
@endif
@stack('scripts')
</body>
</html>
