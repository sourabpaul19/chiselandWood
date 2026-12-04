<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Sign in · Website admin · Chisel &amp; Wood</title>
    <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cal+Sans&family=Golos+Text:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link rel="stylesheet" href="{{ asset('build/assets/css/webadmin.css') }}?v={{ filemtime(public_path('build/assets/css/webadmin.css')) }}">
</head>
<body>
<div class="login">
    <div class="login-art" style="background-image:url('{{ asset('build/assets/images/site/hero-1.jpg') }}')">
        <img src="{{ asset('build/assets/images/site/logo-white.png') }}" alt="Chisel & Wood">
        <h2>Manage the <span>Chisel &amp; Wood</span> website</h2>
        <p style="margin:0;opacity:.75">Pages, content, enquiries and careers - in one place.</p>
    </div>
    <div class="login-form">
        <form method="POST" action="{{ route('webadmin.login.store') }}">
            @csrf
            <div><h1>Website admin</h1><p>Sign in with your website-admin account.</p></div>
            @if(session('status'))<div class="wa-alert ok">{{ session('status') }}</div>@endif
            @if($errors->any())<div class="wa-alert err" role="alert">{{ $errors->first() }}</div>@endif
            <div class="f"><label for="email">Email</label><input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username"></div>
            <div class="f"><label for="password">Password</label><input id="password" type="password" name="password" required autocomplete="current-password"></div>
            <label class="check"><input type="checkbox" name="remember" value="1"> Keep me signed in</label>
            <button class="b gold" type="submit" style="justify-content:center;padding:13px">Sign in <i class="fa-solid fa-arrow-right"></i></button>
            <p class="small"><a href="{{ route('home') }}" style="color:var(--gold-2)">← Back to the website</a></p>
        </form>
    </div>
</div>
</body>
</html>
