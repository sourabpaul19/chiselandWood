@extends('webadmin.layout')
@section('title', 'SEO')
@section('sub', 'The title shown in the browser tab and Google, and the description under it. Leave blank to use the page’s own. Item pages (a catalogue, an idea …) use their own title and summary.')

@section('content')
<form method="POST" action="{{ route('webadmin.seo.update') }}">
    @csrf @method('PUT')
    <div class="t-wrap">
        <table class="t">
            <thead><tr><th style="width:200px">Page</th><th>Title <span class="muted">(up to 70)</span></th><th>Description <span class="muted">(up to 170)</span></th></tr></thead>
            <tbody>
            @foreach($pages as $route => [$label, $path])
                <tr>
                    <td><b style="color:var(--ink);font-weight:500">{{ $label }}</b><div><a class="muted small" href="{{ url($path) }}" target="_blank" rel="noopener">{{ $path }}</a></div></td>
                    <td><input class="in" name="seo[{{ $route }}][title]" maxlength="70" value="{{ old('seo.' . $route . '.title', $seo[$route]['title'] ?? '') }}" placeholder="e.g. {{ $label }} · Chisel & Wood"></td>
                    <td><textarea class="in" name="seo[{{ $route }}][description]" maxlength="170" rows="2">{{ old('seo.' . $route . '.description', $seo[$route]['description'] ?? '') }}</textarea></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    <div class="savebar"><button class="b gold" type="submit"><i class="fa-solid fa-floppy-disk"></i> Save SEO</button></div>
</form>
@endsection
