@extends('webadmin.layout')
@php use App\Support\Website; @endphp
@section('title', 'Site details')
@section('sub', 'Contact details and social links shown across the website (header, footer, contact page, WhatsApp button). Blank fields use the value shown in grey.')

@section('content')
<form method="POST" action="{{ route('webadmin.settings.update') }}">
    @csrf @method('PUT')
    <div class="grid g2">
        @foreach(['Contact' => ['web_phone', 'web_phone2', 'web_whatsapp', 'web_email', 'web_address', 'web_hours'], 'Social media' => ['web_facebook', 'web_instagram', 'web_linkedin', 'web_youtube']] as $group => $keys)
            <div class="card grid">
                <h2 style="margin:0">{{ $group }}</h2>
                @foreach($keys as $k)
                    @php [$label, $kind] = Website::FIELDS[$k]; $def = Website::DEFAULTS[$k] ?? ($k === 'web_address' ? Website::address() : null); @endphp
                    <div class="f"><label for="{{ $k }}">{{ $label }}</label>
                        @if($kind === 'textarea')
                            <textarea id="{{ $k }}" name="{{ $k }}" rows="3" placeholder="{{ $def }}">{{ old($k, $values[$k]) }}</textarea>
                        @else
                            <input id="{{ $k }}" name="{{ $k }}" type="{{ $kind === 'email' ? 'email' : ($kind === 'url' ? 'url' : 'text') }}" value="{{ old($k, $values[$k]) }}" placeholder="{{ $def }}">
                        @endif
                    </div>
                @endforeach
            </div>
        @endforeach
    </div>
    <div class="savebar"><button class="b gold" type="submit"><i class="fa-solid fa-floppy-disk"></i> Save site details</button></div>
</form>
@endsection
