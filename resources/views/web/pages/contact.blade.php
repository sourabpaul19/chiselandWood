@extends('web.layout')
@php use App\Support\Website; $cities = Website::blocks('cities'); @endphp
@section('title', 'Contact us')
@section('description', 'Call, WhatsApp, email or visit Chisel & Wood - or send us your requirements and we will call you back.')

@section('content')
@include('web.partials.banner', ['title' => "Let's connect", 'text' => "We'd be delighted to hear from you. Fill in the form or mail us your requirements.", 'image' => asset('build/assets/images/site/consult.jpg'), 'current' => 'Contact us'])

<section class="section sk sk-house">
    <div class="wrap split" style="align-items:start">
        <div>
            @include('web.partials.shead', ['tag' => 'Contact us', 'title' => 'Talk to *our team*', 'center' => false])
            <div class="grid" data-stagger="up">
                <a class="info-card" href="{{ Website::telHref() }}"><i class="fa-solid fa-phone"></i><div><h3>Call us</h3><p>{{ Website::get('web_phone') }}@if(Website::get('web_phone2'))<br>{{ Website::get('web_phone2') }}@endif</p></div></a>
                @if($wa = Website::whatsappHref())<a class="info-card" href="{{ $wa }}" target="_blank" rel="noopener"><i class="fa-brands fa-whatsapp"></i><div><h3>WhatsApp</h3><p>Chat with our team</p></div></a>@endif
                <a class="info-card" href="mailto:{{ Website::get('web_email') }}"><i class="fa-regular fa-envelope"></i><div><h3>Email</h3><p>{{ Website::get('web_email') }}</p></div></a>
                @if($addr = Website::address())<a class="info-card" href="https://www.google.com/maps/search/?api=1&query={{ urlencode($addr) }}" target="_blank" rel="noopener"><i class="fa-solid fa-location-dot"></i><div><h3>Office</h3><p>{{ $addr }}@if(Website::get('web_hours'))<br>{{ Website::get('web_hours') }}@endif</p></div></a>@endif
            </div>
        </div>
        <div class="box" data-anim="right">
            <h3>Send us your requirements</h3>
            @include('web.partials.form', ['form' => 'contact', 'button' => 'Submit', 'message' => true, 'id' => 'contact'])
        </div>
    </div>
</section>

@if($cities)
<section class="section tight bg-2 sk sk-city">
    <div class="wrap">
        @include('web.partials.shead', ['tag' => 'Where we work', 'title' => 'Visit us in *these cities*', 'center' => true])
        <div class="cities" style="justify-content:center" data-stagger="zoom">@foreach($cities as $c)<span><i class="fa-solid fa-location-dot" style="color:var(--gold)"></i> {{ $c }}</span>@endforeach</div>
    </div>
</section>
@endif
@endsection
