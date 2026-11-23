@extends('layouts.admin')
@section('title', $job->exists ? 'Edit opening' : 'New opening')

@section('content')
<x-ins.page :title="$job->exists ? 'Edit opening' : 'New opening'" eyebrow="People · HR · Careers" :printable="false">
    <x-slot:actions><a class="ins-btn" href="{{ route('admin.careers.index') }}">Back to careers</a></x-slot:actions>
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $m)<li>{{ $m }}</li>@endforeach</ul></div>@endif

    <form method="POST" action="{{ $job->exists ? route('admin.careers.update', $job) : route('admin.careers.store') }}">
        @csrf @if($job->exists) @method('PUT') @endif
        <div class="ins-grid ins-g-main" style="align-items:start">
            <x-ins.panel title="Role">
                <div class="d-grid gap-3">
                    <div><label class="form-label">Job title *</label><input name="title" class="form-control" required maxlength="150" value="{{ old('title', $job->title) }}"></div>
                    <div><label class="form-label">Web address</label><div class="input-group"><span class="input-group-text small">/careers/</span><input name="slug" class="form-control" value="{{ old('slug', $job->slug) }}" placeholder="made from the title"></div></div>
                    <div><label class="form-label">One-line summary</label><input name="summary" class="form-control" maxlength="400" value="{{ old('summary', $job->summary) }}"></div>
                    <div><label class="form-label">Description</label><textarea name="description" class="form-control" rows="12">{{ old('description', $job->description) }}</textarea>
                        <div class="form-text">Responsibilities, skills, what we offer. Leave a blank line between paragraphs; simple lists and headings are kept.</div></div>
                </div>
            </x-ins.panel>
            <div class="d-grid gap-3">
                <x-ins.panel title="Details">
                    <div class="d-grid gap-2">
                        <div><label class="form-label small mb-0">Department</label><input name="department" class="form-control" value="{{ old('department', $job->department) }}" placeholder="e.g. Design"></div>
                        <div><label class="form-label small mb-0">Location</label><input name="location" class="form-control" value="{{ old('location', $job->location) }}" placeholder="e.g. Kolkata"></div>
                        <div><label class="form-label small mb-0">Type</label><select name="employment_type" class="form-select">@foreach(\App\Models\JobOpening::TYPES as $t)<option @selected(old('employment_type', $job->employment_type) === $t)>{{ $t }}</option>@endforeach</select></div>
                        <div><label class="form-label small mb-0">Experience</label><input name="experience" class="form-control" value="{{ old('experience', $job->experience) }}" placeholder="e.g. 2-4 years"></div>
                        <div><label class="form-label small mb-0">Order</label><input type="number" min="0" name="sort" class="form-control" value="{{ old('sort', $job->sort ?? 0) }}"></div>
                        <label class="form-check mt-1"><input type="checkbox" name="is_open" value="1" class="form-check-input" @checked(old('is_open', $job->is_open))> Open - show on the career page</label>
                        <button class="ins-btn ins-btn-primary mt-2">{{ $job->exists ? 'Save' : 'Create opening' }}</button>
                    </div>
                </x-ins.panel>
            </div>
        </div>
    </form>
</x-ins.page>
@endsection
