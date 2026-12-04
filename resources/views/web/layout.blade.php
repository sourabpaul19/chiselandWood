@php
    use App\Support\Website;
    $title = trim($__env->yieldContent('title'));
    $desc = trim($__env->yieldContent('description')) ?: 'Chisel & Wood - interior designers and furniture manufacturers. Design, furniture and turnkey execution for homes, offices and hospitality.';
    // SEO set in the website admin wins over the page's built-in title and description
    $seo = Website::seo((string) request()->route()?->getName());
    $seoTitle = $seo['title'] ?? null;
    $desc = $seo['description'] ?? $desc;
    // Same header menu as the WordPress site: single links and two drop-downs (Product = the catalogues, Company)
    $catalogueLinks = rescue(fn () => \App\Models\WebEntry::live('catalogue')->ordered()->get(['id', 'type', 'title', 'slug'])
        ->map(fn ($c) => [trim(preg_replace('/[^\x20-\x7E].*$/u', '', $c->title)) ?: $c->title, $c->url()])->all(), [], false);
    $nav = [
        ['Interior Design Studio', route('web.studio.index'), 'web.studio.*'],
        ['Be a Perfect Partner', route('web.partner-with-us'), 'web.partner-with-us'],
        ['Living Space Ideas', route('web.idea.index'), 'web.idea.*'],
        ['Product', [
            ['All catalogues', route('web.catalogue.index')],
            ...$catalogueLinks,
        ], 'web.catalogue.*', true],
        ['Company', [
            ['About Us', route('web.about')],
            ['Why us', route('web.why-us')],
            ['Blogs', route('web.post.index')],
            ['Career', route('web.careers')],
        ], 'web.about|web.why-us|web.post.*|web.careers*'],
        ['Contact Us', route('web.contact'), 'web.contact'],
    ];
    $navOn = fn ($pat) => collect(explode('|', $pat))->contains(fn ($p) => request()->routeIs($p));
    $wa = Website::whatsappHref();
    $tagline = Website::blocks('tagline.title') ?: 'Luxury that defines you';
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $seoTitle ?: ($title ? $title . ' · Chisel & Wood' : 'Chisel & Wood · ' . $tagline) }}</title>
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
    <div class="topline">
        <div class="wrap">
            <div class="tl-left">
                <a href="{{ Website::telHref() }}"><i class="fa-solid fa-phone"></i> {{ Website::get('web_phone') }}</a>
                <a href="mailto:{{ Website::get('web_email') }}"><i class="fa-regular fa-envelope"></i> {{ Website::get('web_email') }}</a>
                @if($city = Website::blocks('cities.0'))<span class="tl-hide"><i class="fa-solid fa-location-dot"></i> {{ $city }}, India</span>@endif
            </div>
            <div class="tl-right">
                @foreach(Website::socials() as $k => $u)<a href="{{ $u }}" target="_blank" rel="noopener" aria-label="{{ ucfirst($k) }}"><i class="fa-brands fa-{{ $k === 'linkedin' ? 'linkedin-in' : ($k === 'facebook' ? 'facebook-f' : $k) }}"></i></a>@endforeach
                <a href="{{ auth()->check() ? route('dashboard') : route('login') }}"><i class="fa-regular fa-circle-user"></i> {{ auth()->check() ? 'My portal' : 'Portal login' }}</a>
            </div>
        </div>
    </div>
    <div class="wrap mainbar">
        <a class="brand" href="{{ route('home') }}" aria-label="Chisel & Wood home">
            <img class="on-dark" src="{{ asset('build/assets/images/site/logo-white.png') }}" alt="Chisel & Wood" width="110" height="66">
            <img class="on-light" src="{{ asset('build/assets/images/site/logo.png') }}" alt="" width="110" height="66">
        </a>
        <nav class="nav" aria-label="Main">
            <a href="{{ route('home') }}" @if(request()->routeIs('home')) aria-current="page" @endif>Home</a>
            @foreach($nav as $item)
                @if(is_array($item[1]))
                    <div class="dd{{ !empty($item[3]) ? ' dd-wide' : '' }}{{ $navOn($item[2]) ? ' is-on' : '' }}">
                        <button type="button" aria-expanded="false">{{ $item[0] }} <i class="fa-solid fa-chevron-down"></i></button>
                        <div class="dd-menu">@foreach($item[1] as [$l, $u])<a href="{{ $u }}">{{ $l }}</a>@endforeach</div>
                    </div>
                @else
                    <a href="{{ $item[1] }}" @if($navOn($item[2])) aria-current="page" @endif>{{ $item[0] }}</a>
                @endif
            @endforeach
        </nav>
        <div class="head-right">
            <a class="call" href="{{ Website::telHref() }}"><i class="fa-solid fa-phone-volume"></i><span><small>Call us</small><b>{{ Website::get('web_phone') }}</b></span></a>
            <a class="btn btn-gold" href="{{ route('web.get-a-quote') }}" data-consult="Get a quote">Get A Quote <i class="arr fa-solid fa-arrow-right"></i></a>
            <button class="icon-btn menu-btn" type="button" data-panel aria-label="Open menu" aria-controls="panel"><span></span><span></span><span></span></button>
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
            @foreach($nav as $item)
                @if(is_array($item[1]))
                    <details class="grp-dd"><summary class="grp">{{ $item[0] }} <i class="fa-solid fa-chevron-down"></i></summary>
                        @foreach($item[1] as [$l, $u])<a href="{{ $u }}">{{ $l }} <i class="fa-solid fa-arrow-right"></i></a>@endforeach
                    </details>
                @else
                    <a href="{{ $item[1] }}">{{ $item[0] }} <i class="fa-solid fa-arrow-right"></i></a>
                @endif
            @endforeach
            <a href="{{ route('web.get-a-quote') }}">Get a quote <i class="fa-solid fa-arrow-right"></i></a>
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
                @php($addr = Website::address())
                <p>Interior designers and furniture makers - design, furniture and turnkey execution for homes, offices and hospitality.</p>
                @if($s = Website::socials())
                    <div class="socials">@foreach($s as $k => $u)<a href="{{ $u }}" target="_blank" rel="noopener" aria-label="{{ ucfirst($k) }}"><i class="fa-brands fa-{{ $k === 'linkedin' ? 'linkedin-in' : ($k === 'facebook' ? 'facebook-f' : $k) }}"></i></a>@endforeach</div>
                @endif
            </div>
            {{-- same footer menus as the WordPress site: Quick Links, About Us, Company, Visit Us At --}}
            <div>
                <h4>Quick Links</h4>
                <ul>
                    <li><a href="{{ route('web.idea.index') }}">Living Space Ideas</a></li>
                    <li><a href="{{ route('web.studio.index') }}">Interior Design Studio</a></li>
                    <li><a href="{{ route('web.project.index') }}">Portfolio</a></li>
                    <li><a href="{{ route('web.estimator', 'home') }}">Price Calculator</a></li>
                    <li><a href="{{ route('web.privacy-policy') }}">Privacy Policy</a></li>
                </ul>
            </div>
            <div>
                <h4>About Us</h4>
                <ul>
                    <li><a href="{{ route('web.about') }}">About Us</a></li>
                    <li><a href="{{ route('web.catalogue.index') }}">Our Catalogues</a></li>
                    <li><a href="{{ route('web.post.index') }}">Blogs</a></li>
                    <li><a href="{{ route('web.why-us') }}">Why us</a></li>
                </ul>
            </div>
            <div>
                <h4>Company</h4>
                <ul>
                    <li><a href="{{ route('web.careers') }}">Career</a></li>
                    <li><a href="{{ route('web.partner-with-us') }}">Be a Perfect Partner</a></li>
                    <li><a href="{{ route('web.get-a-quote') }}">Get a Quote</a></li>
                    <li><a href="{{ route('web.contact') }}">Contact Us</a></li>
                </ul>
            </div>
            <div>
                <h4>Visit Us At</h4>
                @if($addr)<p style="margin-bottom:14px">{{ $addr }}</p>@endif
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
