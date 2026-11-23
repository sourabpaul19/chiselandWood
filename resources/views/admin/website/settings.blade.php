@extends('layouts.admin')
@section('title', 'Website details')

@section('content')
<x-ins.page title="Website details" eyebrow="Sales · Website" :printable="false" subtitle="Contact details, headline and numbers shown on the public website. Blank fields use the default shown.">
    <x-slot:actions><a class="ins-btn" href="{{ route('admin.website.index') }}">Website content</a><a class="ins-btn" href="{{ route('home') }}" target="_blank" rel="noopener">View website</a></x-slot:actions>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $m)<li>{{ $m }}</li>@endforeach</ul></div>@endif

    <form method="POST" action="{{ route('admin.website.settings.update') }}">
        @csrf @method('PUT')
        @php $groups = ['Contact' => ['web_phone', 'web_whatsapp', 'web_email', 'web_address', 'web_hours'], 'Home page' => ['web_hero_title', 'web_hero_text', 'web_stat_homes', 'web_stat_designers', 'web_stat_cities', 'web_stat_years'], 'Social media' => ['web_facebook', 'web_instagram', 'web_linkedin', 'web_youtube']]; @endphp
        <div class="ins-grid" style="grid-template-columns:repeat(auto-fit,minmax(320px,1fr));align-items:start">
            @foreach($groups as $g => $keys)
                <x-ins.panel :title="$g">
                    <div class="d-grid gap-3">
                        @foreach($keys as $k)
                            @php [$label, $kind] = \App\Support\Website::FIELDS[$k]; $def = \App\Support\Website::DEFAULTS[$k] ?? ($k === 'web_address' ? \App\Support\Website::address() : null); @endphp
                            <div><label class="form-label small mb-1">{{ $label }}</label>
                                @if($kind === 'textarea')
                                    <textarea name="{{ $k }}" class="form-control" rows="3" placeholder="{{ $def }}">{{ old($k, $values[$k]) }}</textarea>
                                @else
                                    <input name="{{ $k }}" type="{{ $kind === 'email' ? 'email' : ($kind === 'url' ? 'url' : 'text') }}" class="form-control" value="{{ old($k, $values[$k]) }}" placeholder="{{ $def }}">
                                @endif
                            </div>
                        @endforeach
                    </div>
                </x-ins.panel>
            @endforeach
        </div>
        <div class="mt-3"><button class="ins-btn ins-btn-primary">Save website details</button></div>
    </form>
</x-ins.page>
@endsection
