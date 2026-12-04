@extends('webadmin.layout')
@section('title', $section['label'])
@section('sub', ($section['note'] ?? '') . ' Wrap words in *asterisks* in a heading to show them in gold.')
@section('crumb')<a href="{{ route('webadmin.sections.index') }}">Page sections</a> / {{ $section['page'] }}@endsection
@section('actions')<a class="b" href="{{ route('home') }}" target="_blank" rel="noopener"><i class="fa-solid fa-arrow-up-right-from-square"></i> View website</a>@endsection

@section('content')
<form method="POST" action="{{ route('webadmin.sections.update', $key) }}" enctype="multipart/form-data" data-section-form>
    @csrf @method('PUT')
    <div class="card">
        @foreach($section['fields'] as $path => $f)
            <div class="field-block">
                @include('webadmin.sections.field', ['f' => $f, 'value' => $values[$path], 'name' => 'f[' . $path . ']', 'file' => 'files[' . $path . ']', 'rm' => 'remove[' . $path . ']'])
            </div>
        @endforeach
    </div>
    <div class="savebar">
        <button class="b gold" type="submit"><i class="fa-solid fa-floppy-disk"></i> Save section</button>
        <a class="b" href="{{ route('webadmin.sections.index') }}">Back</a>
        <span class="muted small">Saved changes show on the website straight away.</span>
    </div>
</form>
@endsection
