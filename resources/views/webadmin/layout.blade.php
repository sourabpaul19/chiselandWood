@php
    $me = auth('webadmin')->user();
    $nav = [
        ['Dashboard', 'fa-gauge-high', 'webadmin.dashboard', 'webadmin.dashboard'],
        ['Page sections', 'fa-layer-group', 'webadmin.sections.index', 'webadmin.sections.*'],
        ['Content', 'fa-images', 'webadmin.content.index', 'webadmin.content.*'],
        ['Enquiries', 'fa-inbox', 'webadmin.enquiries.index', 'webadmin.enquiries.*'],
        ['Careers', 'fa-briefcase', 'webadmin.careers.index', 'webadmin.careers.*'],
        ['Site details', 'fa-address-card', 'webadmin.settings.edit', 'webadmin.settings.*'],
        ['SEO', 'fa-magnifying-glass', 'webadmin.seo.edit', 'webadmin.seo.*'],
    ];
    if ($me?->isAdmin()) $nav[] = ['Admin users', 'fa-user-shield', 'webadmin.users.index', 'webadmin.users.*'];
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title', 'Website admin') · Chisel &amp; Wood</title>
    <link rel="icon" href="{{ setting('favicon') ? asset('storage/' . setting('favicon')) : asset('build/assets/images/favicon.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cal+Sans&family=Golos+Text:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link rel="stylesheet" href="{{ asset('build/assets/css/webadmin.css') }}?v={{ filemtime(public_path('build/assets/css/webadmin.css')) }}">
</head>
<body>
<div class="wa">
    <aside class="wa-side" id="wa-side">
        <a class="wa-brand" href="{{ route('webadmin.dashboard') }}"><img src="{{ asset('build/assets/images/site/logo-white.png') }}" alt="Chisel & Wood"><span>Website admin</span></a>
        <nav>
            @foreach($nav as [$label, $icon, $route, $match])
                <a href="{{ route($route) }}" class="{{ request()->routeIs($match) ? 'on' : '' }}"><i class="fa-solid {{ $icon }}"></i> {{ $label }}</a>
            @endforeach
        </nav>
        <div class="wa-side-foot">
            <a href="{{ route('home') }}" target="_blank" rel="noopener"><i class="fa-solid fa-arrow-up-right-from-square"></i> View website</a>
        </div>
    </aside>
    <div class="wa-main">
        <header class="wa-top">
            <button class="wa-burger" type="button" onclick="document.getElementById('wa-side').classList.toggle('open')" aria-label="Menu"><i class="fa-solid fa-bars"></i></button>
            <div class="wa-crumb">@yield('crumb')</div>
            <div class="wa-user">
                <a href="{{ route('webadmin.account.edit') }}" class="wa-me"><span>{{ mb_substr($me->name, 0, 1) }}</span><b>{{ $me->name }}</b><small>{{ \App\Models\WebAdmin::ROLES[$me->role] ?? $me->role }}</small></a>
                <form method="POST" action="{{ route('webadmin.logout') }}">@csrf<button class="wa-icon" title="Sign out" aria-label="Sign out"><i class="fa-solid fa-arrow-right-from-bracket"></i></button></form>
            </div>
        </header>
        <main class="wa-content">
            <div class="wa-head">
                <div><h1>@yield('title', 'Website admin')</h1>@hasSection('sub')<p>@yield('sub')</p>@endif</div>
                <div class="wa-actions">@yield('actions')</div>
            </div>
            @if(session('success'))<div class="wa-alert ok" role="status"><i class="fa-solid fa-circle-check"></i> {{ session('success') }}</div>@endif
            @if($errors->any())<div class="wa-alert err" role="alert"><i class="fa-solid fa-triangle-exclamation"></i><ul>@foreach($errors->all() as $m)<li>{{ $m }}</li>@endforeach</ul></div>@endif
            @yield('content')
        </main>
    </div>
</div>
<script src="{{ asset('build/assets/js/webadmin.js') }}?v={{ filemtime(public_path('build/assets/js/webadmin.js')) }}" defer></script>
</body>
</html>
