@extends('layouts.admin')
@php
    [$single, $plural, $prefix] = \App\Models\WebEntry::TYPES[$e->type];
    $isPerson = in_array($e->type, ['testimonial', 'team']);
    $titleLabel = ['testimonial' => 'Headline or client name', 'team' => 'Name'][$e->type] ?? 'Title';
@endphp
@section('title', ($e->exists ? 'Edit ' : 'Add ') . strtolower($single))

@section('content')
<x-ins.page :title="($e->exists ? 'Edit ' : 'Add ') . strtolower($single)" eyebrow="Sales · Website" :printable="false"
            :subtitle="$e->exists && $e->url() ? 'Live address: ' . $e->url() : 'Shown on the website as soon as it is saved and marked live.'">
    <x-slot:actions><a class="ins-btn" href="{{ route('admin.website.index', ['type' => $e->type]) }}">Back to {{ strtolower($plural) }}</a></x-slot:actions>

    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $m)<li>{{ $m }}</li>@endforeach</ul></div>@endif

    <form method="POST" action="{{ $e->exists ? route('admin.website.update', $e) : route('admin.website.store') }}" enctype="multipart/form-data">
        @csrf @if($e->exists) @method('PUT') @endif
        <input type="hidden" name="type" value="{{ $e->type }}">
        <div class="ins-grid ins-g-main" style="align-items:start">
            <div class="d-grid gap-3">
                <x-ins.panel title="Content">
                    <div class="d-grid gap-3">
                        <div><label class="form-label">{{ $titleLabel }} *</label><input name="title" class="form-control" required maxlength="200" value="{{ old('title', $e->title) }}"></div>
                        @if($e->url() !== null || ! $e->exists)
                            @if(! $isPerson)
                            <div><label class="form-label">Web address</label>
                                <div class="input-group"><span class="input-group-text small">/{{ $prefix }}/</span><input name="slug" class="form-control" value="{{ old('slug', $e->slug) }}" placeholder="made from the title"></div></div>
                            @endif
                        @endif
                        @if(! $isPerson)
                        <div><label class="form-label">Short summary <span class="os-muted">(shown on cards; optional)</span></label><textarea name="excerpt" class="form-control" rows="2" maxlength="400">{{ old('excerpt', $e->excerpt) }}</textarea></div>
                        @endif
                        <div><label class="form-label">{{ $e->type === 'testimonial' ? 'What the client said' : ($e->type === 'team' ? 'Short bio' : 'Text') }}</label>
                            <textarea name="body" class="form-control" rows="{{ $isPerson ? 5 : 12 }}">{{ old('body', $e->body) }}</textarea>
                            <div class="form-text">Leave a blank line between paragraphs. Simple formatting (&lt;h2&gt;, &lt;b&gt;, lists, links) is kept; anything else is removed.</div></div>
                    </div>
                </x-ins.panel>

                @if(! $isPerson)
                <x-ins.panel title="Photos">
                    <div class="d-grid gap-3">
                        @if($e->gallery)
                            <div><label class="form-label">Gallery - untick to remove</label>
                                <div class="d-flex flex-wrap gap-2">
                                    @foreach($e->gallery as $g)
                                        <label class="position-relative" style="cursor:pointer"><img src="{{ \App\Models\WebEntry::media($g) }}" alt="" style="width:110px;height:82px;object-fit:cover;border-radius:8px">
                                            <input type="checkbox" name="gallery_keep[]" value="{{ $g }}" checked class="form-check-input position-absolute" style="top:6px;left:6px"></label>
                                    @endforeach
                                </div></div>
                        @endif
                        <div><label class="form-label">Add gallery photos</label><input type="file" name="gallery_add[]" class="form-control" accept="image/jpeg,image/png,image/webp" multiple>
                            <div class="form-text">JPG, PNG or WebP, up to 6 MB each.</div></div>
                    </div>
                </x-ins.panel>
                @endif

                @if($e->type === 'catalogue')
                <x-ins.panel title="Catalogue PDF">
                    @if($e->file)<p class="small mb-2"><a href="{{ \App\Models\WebEntry::media($e->file) }}" target="_blank" rel="noopener"><i class="fa-regular fa-file-pdf"></i> Current PDF</a>
                        <label class="ms-3"><input type="checkbox" name="remove_file" value="1"> remove</label></p>@endif
                    <input type="file" name="file" class="form-control" accept="application/pdf"><div class="form-text">Up to 60 MB.</div>
                </x-ins.panel>
                @endif
            </div>

            <div class="d-grid gap-3">
                <x-ins.panel title="Publish">
                    <div class="d-grid gap-2">
                        <label class="form-check"><input type="checkbox" name="is_published" value="1" class="form-check-input" @checked(old('is_published', $e->is_published))> Live on the website</label>
                        <label class="form-check"><input type="checkbox" name="is_featured" value="1" class="form-check-input" @checked(old('is_featured', $e->is_featured))> Featured (shown first)</label>
                        <div><label class="form-label small mb-0">Order (lower shows first)</label><input type="number" name="sort" min="0" class="form-control" value="{{ old('sort', $e->sort ?? 0) }}"></div>
                        @if($e->type === 'post')<div><label class="form-label small mb-0">Publish date</label><input type="datetime-local" name="published_at" class="form-control" value="{{ old('published_at', optional($e->published_at)->format('Y-m-d\TH:i')) }}"></div>@endif
                        <button class="ins-btn ins-btn-primary mt-2">{{ $e->exists ? 'Save changes' : 'Add to website' }}</button>
                    </div>
                </x-ins.panel>
                <x-ins.panel :title="$isPerson ? 'Photo' : 'Cover image'">
                    @if($e->cover)<img src="{{ $e->coverUrl() }}" alt="" class="w-100 mb-2" style="border-radius:8px;max-height:180px;object-fit:cover">
                        <label class="small mb-2 d-block"><input type="checkbox" name="remove_cover" value="1"> remove</label>@endif
                    <input type="file" name="cover" class="form-control" accept="image/jpeg,image/png,image/webp">
                    <div class="form-text">{{ $isPerson ? 'Square works best.' : 'Landscape, at least 1200 px wide. If empty, the first gallery photo is used.' }}</div>
                </x-ins.panel>
                @if($isPerson)
                <x-ins.panel title="Details">
                    <div class="d-grid gap-2">
                        @if($e->type === 'testimonial')<div><label class="form-label small mb-0">Client name (if the title is a headline)</label><input name="meta[name]" class="form-control" value="{{ old('meta.name', $e->meta('name')) }}"></div>@endif
                        <div><label class="form-label small mb-0">{{ $e->type === 'team' ? 'Role' : 'Project / city' }}</label><input name="meta[role]" class="form-control" value="{{ old('meta.role', $e->meta('role')) }}"></div>
                        @if($e->type === 'testimonial')<div><label class="form-label small mb-0">Rating</label><select name="meta[rating]" class="form-select">@for($s = 5; $s >= 1; $s--)<option value="{{ $s }}" @selected((int) old('meta.rating', $e->meta('rating', 5)) === $s)>{{ $s }} ★</option>@endfor</select></div>@endif
                    </div>
                </x-ins.panel>
                @else
                <x-ins.panel title="Category">
                    <input name="category" class="form-control" maxlength="80" value="{{ old('category', $e->category) }}" list="cats" placeholder="optional, e.g. Bedroom">
                    <datalist id="cats">@foreach(\App\Models\WebEntry::where('type', $e->type)->whereNotNull('category')->distinct()->pluck('category') as $c)<option value="{{ $c }}">@endforeach</datalist>
                    <div class="form-text">Visitors can filter by category.</div>
                </x-ins.panel>
                @endif
            </div>
        </div>
    </form>
</x-ins.page>
@endsection
