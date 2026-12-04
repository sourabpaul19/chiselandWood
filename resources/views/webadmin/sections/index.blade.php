@extends('webadmin.layout')
@section('title', 'Page sections')
@section('sub', 'Banner slides, headings, texts, photos, FAQs, counters and logos of every page. Lists of items (services, ideas, testimonials ...) live under Content.')

@section('content')
@foreach($groups as $page => $sections)
    <div class="sec-group">
        <h2>{{ $page }}</h2>
        <div class="grid g3">
            @foreach($sections as $s)
                <a class="sec-card" href="{{ route('webadmin.sections.edit', $s['key']) }}">
                    <div><b>{{ $s['label'] }}</b><small>{{ count($s['fields']) }} {{ \Illuminate\Support\Str::plural('field', count($s['fields'])) }}{{ ! empty($s['note']) ? ' · ' . $s['note'] : '' }}</small></div>
                    <i class="fa-solid fa-pen"></i>
                </a>
            @endforeach
        </div>
    </div>
@endforeach
@endsection
