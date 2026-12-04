@extends('webadmin.layout')
@section('title', $job->exists ? 'Edit opening' : 'New opening')
@section('crumb')<a href="{{ route('webadmin.careers.index') }}">Careers</a> / {{ $job->exists ? $job->title : 'New' }}@endsection

@section('content')
<form method="POST" action="{{ $job->exists ? route('webadmin.careers.update', $job) : route('webadmin.careers.store') }}">
    @csrf @if($job->exists) @method('PUT') @endif
    <div class="main-side">
        <div class="card grid">
            <div class="f"><label for="t">Job title</label><input type="text" id="t" name="title" required maxlength="150" value="{{ old('title', $job->title) }}"></div>
            <div class="f"><label for="s">Web address</label><div style="display:flex;align-items:center;gap:6px"><span class="muted small">/careers/</span><input type="text" id="s" name="slug" value="{{ old('slug', $job->slug) }}" placeholder="made from the title"></div></div>
            <div class="f"><label for="su">One-line summary</label><input type="text" id="su" name="summary" maxlength="400" value="{{ old('summary', $job->summary) }}"></div>
            <div class="f"><label for="d">Description</label><textarea id="d" name="description" rows="12">{{ old('description', $job->description) }}</textarea><small>Responsibilities, skills, what we offer. Blank line between paragraphs.</small></div>
        </div>
        <div class="card grid">
            <div class="f"><label for="dp">Department</label><input type="text" id="dp" name="department" value="{{ old('department', $job->department) }}" placeholder="e.g. Design"></div>
            <div class="f"><label for="lo">Location</label><input type="text" id="lo" name="location" value="{{ old('location', $job->location) }}" placeholder="e.g. Kolkata"></div>
            <div class="f"><label for="ty">Type</label><select id="ty" name="employment_type">@foreach(\App\Models\JobOpening::TYPES as $t)<option @selected(old('employment_type', $job->employment_type) === $t)>{{ $t }}</option>@endforeach</select></div>
            <div class="f"><label for="ex">Experience</label><input type="text" id="ex" name="experience" value="{{ old('experience', $job->experience) }}" placeholder="e.g. 2-4 years"></div>
            <div class="f"><label for="so">Order</label><input type="number" id="so" min="0" name="sort" value="{{ old('sort', $job->sort ?? 0) }}"></div>
            <label class="check"><input type="checkbox" name="is_open" value="1" @checked(old('is_open', $job->is_open))> Open - show on the career page</label>
            <button class="b gold" type="submit" style="justify-content:center"><i class="fa-solid fa-floppy-disk"></i> {{ $job->exists ? 'Save' : 'Create opening' }}</button>
        </div>
    </div>
</form>
@if($job->exists)
    <form method="POST" action="{{ route('webadmin.careers.destroy', $job) }}" data-confirm="Remove this opening? Its applications are kept." style="margin-top:16px">@csrf @method('DELETE')<button class="b danger"><i class="fa-regular fa-trash-can"></i> Remove opening</button></form>
@endif
@endsection
