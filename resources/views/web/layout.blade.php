@php
    use App\Support\Website;
    $title = trim($__env->yieldContent('title'));
    $desc = trim($__env->yieldContent('description')) ?: 'Chisel & Wood - interior design studio, designer furniture and turnkey execution. Plan your home with our designers and get a free estimate.';
    $nav = [
        ['Studio', [
            ['Interior design studio', 'Design services for every room', route('web.studio.index')],
            ['Living space ideas', 'Room-by-room inspiration', route('web.idea.index')],
            ['Portfolio', 'Homes and spaces we have delivered', route('web.project.index')],
        ]],
        ['Products', [
            ['Catalogues', 'Furniture collections to browse', route('web.catalogue.index')],
            ['Home price estimator', 'Approximate cost for your full home', route('web.estimator', 'home')],
            ['Kitchen price estimator', 'Approximate cost for a modular kitchen', route('web.estimator', 'kitchen')],
        ]],
        ['Company', [
            ['About us', 'Who we are', route('web.about')],
            ['Why Chisel & Wood', 'Warranty, timelines and service', route('web.why-us')],
            ['Partner with us', 'Suppliers, contractors and architects', route('web.partner-with-us')],
            ['Careers', 'Join our team', route('web.careers')],
            ['Blog', 'Ideas and guides', route('web.post.index')],
        ]],
    ];
    $wa = Website::whatsappHref();
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ? $title . ' · Chisel & Wood' : 'Chisel & Wood · Interior design, furniture & turnkey execution' }}</title>
    <meta name="description" content="{{ $desc }}">
    <link rel="canonical" href="{{ url()->current() }}">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="Chisel & Wood">
    <meta property="og:title" content="{{ $title ?: 'Chisel & Wood' }}">
    <meta property="og:description" content="{{ $desc }}">
    <meta property="og:image" content="{{ trim($__env->yieldContent('og_image')) ?: asset('build/assets/images/site/hero-1.jpg') }}">
    <meta name="theme-color" content="#1c1714">
    <link rel="icon" href="{{ setting('favicon') ? asset('storage/' . setting('favicon')) : asset('build/assets/images/favicon.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,400;9..144,500;9..144,600&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link rel="stylesheet" href="{{ asset('build/assets/css/site.css') }}?v={{ filemtime(public_path('build/assets/css/site.css')) }}">
    <script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@type' => 'HomeAndConstructionBusiness', 'name' => 'Chisel & Wood', 'url' => url('/'),
        'logo' => asset('build/assets/images/site/logo.png'), 'telephone' => Website::get('web_phone'), 'email' => Website::get('web_email'), 'address' => Website::address()], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
    @stack('head')
</head>
<body>
<a class="skip" href="#main">Skip to content</a>

<div class="topbar">
    <div class="wrap">
        <div><span class="hide-sm"><i class="fa-regular fa-clock"></i> {{ Website::get('web_hours') }}</span></div>
        <div>
            <span><a href="{{ Website::telHref() }}"><i class="fa-solid fa-phone"></i> {{ Website::get('web_phone') }}</a></span>
            <span class="hide-sm"><a href="mailto:{{ Website::get('web_email') }}"><i class="fa-regular fa-envelope"></i> {{ Website::get('web_email') }}</a></span>
        </div>
    </div>
</div>

<header class="site-header">
    <div class="wrap">
        <a class="brand" href="{{ route('home') }}" aria-label="Chisel & Wood home"><img src="{{ asset('build/assets/images/site/logo.png') }}" alt="Chisel & Wood" width="87" height="52"></a>
        <nav class="nav" aria-label="Main">
            @foreach($nav as [$group, $links])
                <div class="dd">
                    <button type="button" aria-expanded="false">{{ $group }} <i class="fa-solid fa-chevron-down" style="font-size:10px"></i></button>
                    <div class="dd-menu">
                        @foreach($links as [$l, $s, $u])<a href="{{ $u }}">{{ $l }}<small>{{ $s }}</small></a>@endforeach
                    </div>
                </div>
            @endforeach
            <a href="{{ route('web.contact') }}" @if(request()->routeIs('web.contact')) aria-current="page" @endif>Contact</a>
        </nav>
        <div class="header-cta">
            <a class="portal-link" href="{{ auth()->check() ? route('dashboard') : route('login') }}"><i class="fa-regular fa-circle-user"></i> {{ auth()->check() ? 'My portal' : 'Portal login' }}</a>
            <a class="btn btn-primary btn-sm" href="{{ route('web.get-a-quote') }}" data-consult="Free consultation">Free consultation</a>
        </div>
        <button class="burger" type="button" data-drawer aria-label="Open menu" aria-controls="drawer"><span></span><span></span><span></span></button>
    </div>
</header>

<div class="drawer" id="drawer" aria-hidden="true">
    <div class="drawer-panel" role="dialog" aria-label="Menu">
        <button class="drawer-close" type="button" data-drawer aria-label="Close menu">&times;</button>
        @foreach($nav as [$group, $links])
            <div class="group">{{ $group }}</div>
            @foreach($links as [$l, $s, $u])<a href="{{ $u }}">{{ $l }}</a>@endforeach
        @endforeach
        <div class="group">Talk to us</div>
        <a href="{{ route('web.contact') }}">Contact</a>
        <a href="{{ auth()->check() ? route('dashboard') : route('login') }}"><i class="fa-regular fa-circle-user"></i> {{ auth()->check() ? 'My portal' : 'Portal login' }}</a>
        <a class="btn btn-primary" style="margin-top:18px;border:0" href="{{ route('web.get-a-quote') }}">Book a free consultation</a>
    </div>
</div>

<main id="main">
    @yield('content')
</main>

<footer class="site-footer">
    <div class="wrap">
        <div class="cols">
            <div>
                <img class="logo-f" src="{{ asset('build/assets/images/site/logo.png') }}" alt="Chisel & Wood" width="107" height="64">
                <p>Interior design, designer furniture and complete design-to-execution services - planned with you and built by our own team.</p>
                @if($s = Website::socials())
                    <div class="socials">
                        @foreach($s as $k => $u)<a href="{{ $u }}" target="_blank" rel="noopener" aria-label="{{ ucfirst($k) }}"><i class="fa-brands fa-{{ $k === 'linkedin' ? 'linkedin-in' : ($k === 'facebook' ? 'facebook-f' : $k) }}"></i></a>@endforeach
                    </div>
                @endif
            </div>
            <div>
                <h4>Explore</h4>
                <ul>
                    <li><a href="{{ route('web.studio.index') }}">Interior design studio</a></li>
                    <li><a href="{{ route('web.idea.index') }}">Living space ideas</a></li>
                    <li><a href="{{ route('web.project.index') }}">Portfolio</a></li>
                    <li><a href="{{ route('web.catalogue.index') }}">Catalogues</a></li>
                    <li><a href="{{ route('web.estimator', 'home') }}">Price estimator</a></li>
                </ul>
            </div>
            <div>
                <h4>Company</h4>
                <ul>
                    <li><a href="{{ route('web.about') }}">About us</a></li>
                    <li><a href="{{ route('web.why-us') }}">Why Chisel & Wood</a></li>
                    <li><a href="{{ route('web.partner-with-us') }}">Partner with us</a></li>
                    <li><a href="{{ route('web.careers') }}">Careers</a></li>
                    <li><a href="{{ route('web.post.index') }}">Blog</a></li>
                </ul>
            </div>
            <div>
                <h4>Visit or call</h4>
                <ul>
                    @if($addr = Website::address())<li><i class="fa-solid fa-location-dot"></i> {{ $addr }}</li>@endif
                    <li><a href="{{ Website::telHref() }}"><i class="fa-solid fa-phone"></i> {{ Website::get('web_phone') }}</a></li>
                    <li><a href="mailto:{{ Website::get('web_email') }}"><i class="fa-regular fa-envelope"></i> {{ Website::get('web_email') }}</a></li>
                    <li><i class="fa-regular fa-clock"></i> {{ Website::get('web_hours') }}</li>
                </ul>
            </div>
        </div>
        <div class="foot-bottom">
            <span>&copy; {{ date('Y') }} {{ setting('company_name') ?: 'Chisel & Wood' }}. All rights reserved.</span>
            <span><a href="{{ route('web.privacy-policy') }}">Privacy policy</a> &nbsp;·&nbsp; <a href="{{ route('login') }}">Portal login</a></span>
        </div>
    </div>
</footer>

@if($wa)<a class="wa" href="{{ $wa }}" target="_blank" rel="noopener" aria-label="Chat on WhatsApp"><i class="fa-brands fa-whatsapp"></i></a>@endif

<dialog class="modal" id="consult" aria-labelledby="consult-t">
    <div class="modal-in">
        <button class="modal-x" type="button" onclick="this.closest('dialog').close()" aria-label="Close">&times;</button>
        <span class="eyebrow">Free consultation</span>
        <h3 id="consult-t" style="font-size:28px">Talk to a designer</h3>
        <p class="muted" style="font-size:15px">Share a few details and we will call you within one working day - no obligation.</p>
        @include('web.partials.form', ['form' => 'consultation', 'button' => 'Request a call back', 'id' => 'dlg'])
    </div>
</dialog>

<div class="lb" id="lb" role="dialog" aria-label="Image viewer">
    <img alt="">
    <button class="x" type="button" aria-label="Close">&times;</button>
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
