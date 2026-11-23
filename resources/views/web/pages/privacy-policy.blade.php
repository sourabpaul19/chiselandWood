@extends('web.layout')
@php use App\Support\Website; $co = setting('company_name') ?: 'Chisel & Wood'; @endphp
@section('title', 'Privacy policy')

@section('content')
<section class="page-hero">
    <div class="wrap">
        <div class="crumbs"><a href="{{ route('home') }}">Home</a> / Privacy policy</div>
        <h1>Privacy policy</h1>
        <p class="lead">How {{ $co }} ("we", "us") collects and uses your information.</p>
    </div>
</section>
<section class="section">
    <div class="wrap prose">
        <h2>What we collect</h2>
        <p>When you send a form on this website we collect what you type: your name, phone number and, if you give them, your email, city, pincode, property details and message. Career applications also include your CV. Our server records basic technical data (IP address, browser and pages visited) to keep the site secure.</p>
        <h2>How we use it</h2>
        <ul>
            <li>To call or write back about your enquiry, prepare designs and estimates, and deliver the work you order.</li>
            <li>To assess job and partner applications.</li>
            <li>To keep records required by law (for example tax invoices).</li>
        </ul>
        <p>We do not sell your information. We share it only with people who help us deliver your project (for example our installation teams) and only as much as they need.</p>
        <h2>How long we keep it</h2>
        <p>Enquiries are kept for as long as we are in touch about them and for up to three years after, unless you become a client. Client and billing records are kept for the period the law requires. CVs are kept for up to one year.</p>
        <h2>Your choices</h2>
        <p>You can ask us to see, correct or delete your information, or to stop contacting you, by writing to <a href="mailto:{{ Website::get('web_email') }}">{{ Website::get('web_email') }}</a>.</p>
        <h2>Cookies</h2>
        <p>This website uses only the cookies it needs to work (for example to protect forms against misuse). We do not use advertising cookies.</p>
        <h2>Contact</h2>
        <p>{{ $co }}@if($a = Website::address()), {{ $a }}@endif. Phone {{ Website::get('web_phone') }}.</p>
        <p class="muted">Last updated {{ \Illuminate\Support\Carbon::parse('2026-11-24')->format('d F Y') }}.</p>
    </div>
</section>
@endsection
