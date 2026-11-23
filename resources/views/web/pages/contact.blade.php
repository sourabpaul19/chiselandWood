@extends('web.layout')
@php use App\Support\Website; @endphp
@section('title', 'Contact us')
@section('description', 'Call, WhatsApp, email or visit the Chisel & Wood studio - or send us your requirements and we will call you back.')

@section('content')
<section class="page-hero">
    <div class="wrap">
        <div class="crumbs"><a href="{{ route('home') }}">Home</a> / Contact</div>
        <span class="eyebrow">Let's connect</span>
        <h1>We'd be delighted to hear from you</h1>
        <p class="lead">Fill in the form or reach us directly - we reply within one working day.</p>
    </div>
</section>

<section class="section">
    <div class="wrap split" style="align-items:start">
        <div class="grid">
            <a class="tile" href="{{ Website::telHref() }}" style="text-decoration:none"><i class="fa-solid fa-phone"></i><h3>Call us</h3><p>{{ Website::get('web_phone') }}</p></a>
            @if($wa = Website::whatsappHref())<a class="tile" href="{{ $wa }}" target="_blank" rel="noopener" style="text-decoration:none"><i class="fa-brands fa-whatsapp"></i><h3>WhatsApp</h3><p>Chat with our team</p></a>@endif
            <a class="tile" href="mailto:{{ Website::get('web_email') }}" style="text-decoration:none"><i class="fa-regular fa-envelope"></i><h3>Email</h3><p>{{ Website::get('web_email') }}</p></a>
            @if($addr = Website::address())<div class="tile"><i class="fa-solid fa-location-dot"></i><h3>Visit the studio</h3><p>{{ $addr }}<br>{{ Website::get('web_hours') }}</p>
                <a class="link" style="margin-top:10px" href="https://www.google.com/maps/search/?api=1&query={{ urlencode('Chisel & Wood ' . $addr) }}" target="_blank" rel="noopener">Get directions <i class="fa-solid fa-arrow-right"></i></a></div>@endif
        </div>
        <div class="form-card">
            <h3>Send us your requirements</h3>
            @include('web.partials.form', ['form' => 'contact', 'button' => 'Send message', 'message' => true, 'id' => 'contact'])
        </div>
    </div>
</section>
@endsection
