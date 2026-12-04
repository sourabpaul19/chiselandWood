@extends('webadmin.layout')
@php
    use App\Models\WebEntry;
    [$single, $plural, $prefix] = WebEntry::TYPES[$e->type];
    $person = in_array($e->type, ['testimonial', 'team'], true);
@endphp
@section('title', ($e->exists ? 'Edit ' : 'Add ') . strtolower($single))
@section('sub', $e->exists && $e->url() ? 'Live address: ' . $e->url() : 'Shown on the website once saved and marked live.')
@section('crumb')<a href="{{ route('webadmin.content.index', ['type' => $e->type]) }}">{{ $plural }}</a> / {{ $e->exists ? $e->title : 'New' }}@endsection
@section('actions')@if($e->exists && $e->is_published && $e->url())<a class="b" href="{{ $e->url() }}" target="_blank" rel="noopener"><i class="fa-solid fa-arrow-up-right-from-square"></i> View on website</a>@endif @endsection

@section('content')
<form method="POST" action="{{ $e->exists ? route('webadmin.content.update', $e) : route('webadmin.content.store') }}" enctype="multipart/form-data">
    @csrf @if($e->exists) @method('PUT') @endif
    <input type="hidden" name="type" value="{{ $e->type }}">
    <div class="main-side">
        <div class="grid">
            <div class="card grid">
                <div class="f"><label for="title">{{ ['testimonial' => 'Headline or client name', 'team' => 'Name'][$e->type] ?? 'Title' }}</label><input type="text" id="title" name="title" required maxlength="200" value="{{ old('title', $e->title) }}"></div>
                @unless($person)
                    <div class="f"><label for="slug">Web address</label><div style="display:flex;align-items:center;gap:6px"><span class="muted small">/{{ $prefix }}/</span><input type="text" id="slug" name="slug" value="{{ old('slug', $e->slug) }}" placeholder="made from the title"></div></div>
                    <div class="f"><label for="excerpt">Short summary <span class="muted">(shown on cards)</span></label><textarea id="excerpt" name="excerpt" rows="2" maxlength="400">{{ old('excerpt', $e->excerpt) }}</textarea></div>
                @endunless
                <div class="f"><label for="body">{{ $e->type === 'testimonial' ? 'What the client said' : ($e->type === 'team' ? 'Short bio' : 'Text') }}</label>
                    <textarea id="body" name="body" rows="{{ $person ? 5 : 12 }}">{{ old('body', $e->body) }}</textarea>
                    <small>Leave a blank line between paragraphs. Simple formatting (&lt;h2&gt;, &lt;b&gt;, lists, links) is kept.</small></div>
            </div>
            @unless($person)
            <div class="card">
                <h2>Photo gallery</h2>
                @if($e->gallery)
                    <div class="imgs">@foreach($e->gallery as $g)<label class="it" title="Untick to remove"><img src="{{ WebEntry::media($g) }}" alt=""><input type="checkbox" name="gallery_keep[]" value="{{ $g }}" checked style="position:absolute;top:6px;left:6px;accent-color:var(--gold)"></label>@endforeach</div>
                    <small class="hint">Untick a photo to remove it.</small>
                @endif
                <div class="f" style="margin-top:10px"><label for="gallery_add">Add photos</label><input type="file" id="gallery_add" name="gallery_add[]" accept="image/jpeg,image/png,image/webp" multiple><small>JPG, PNG or WebP, up to 6 MB each.</small></div>
            </div>
            @endunless
            @if($e->type === 'catalogue')
            <div class="card">
                <h2>Catalogue PDF</h2>
                @if($e->file)<p class="small"><a style="color:var(--gold-2)" href="{{ WebEntry::media($e->file) }}" target="_blank" rel="noopener"><i class="fa-regular fa-file-pdf"></i> Current PDF</a> <label class="check small" style="margin-left:12px"><input type="checkbox" name="remove_file" value="1"> remove</label></p>@endif
                <input type="file" name="file" accept="application/pdf"><small class="hint" style="display:block">Up to 60 MB.</small>
            </div>
            @endif
        </div>

        <div class="grid">
            <div class="card grid">
                <h2 style="margin:0">Publish</h2>
                <label class="check"><input type="checkbox" name="is_published" value="1" @checked(old('is_published', $e->is_published))> Live on the website</label>
                <label class="check"><input type="checkbox" name="is_featured" value="1" @checked(old('is_featured', $e->is_featured))> Featured (shown first)</label>
                <div class="f"><label for="sort">Order (lower first)</label><input type="number" id="sort" name="sort" min="0" value="{{ old('sort', $e->sort ?? 0) }}"></div>
                @if($e->type === 'post')<div class="f"><label for="pub">Publish date</label><input type="datetime-local" id="pub" name="published_at" value="{{ old('published_at', optional($e->published_at)->format('Y-m-d\TH:i')) }}"></div>@endif
                <button class="b gold" type="submit" style="justify-content:center"><i class="fa-solid fa-floppy-disk"></i> {{ $e->exists ? 'Save changes' : 'Add to website' }}</button>
            </div>
            <div class="card grid">
                <h2 style="margin:0">{{ $person ? 'Photo' : 'Cover image' }}</h2>
                @if($e->cover)<img src="{{ $e->coverUrl() }}" alt="" style="width:100%;max-height:180px;object-fit:cover;border-radius:10px"><label class="check small"><input type="checkbox" name="remove_cover" value="1"> remove</label>@endif
                <input type="file" name="cover" accept="image/jpeg,image/png,image/webp">
                <small class="hint">{{ $person ? 'Square works best.' : 'Landscape, 1200px+ wide. Empty = first gallery photo.' }}</small>
            </div>
            @if($person)
                <div class="card grid">
                    <h2 style="margin:0">Details</h2>
                    @if($e->type === 'testimonial')<div class="f"><label for="mn">Client name (if the title is a headline)</label><input type="text" id="mn" name="meta[name]" value="{{ old('meta.name', $e->meta('name')) }}"></div>@endif
                    <div class="f"><label for="mr">{{ $e->type === 'team' ? 'Role' : 'Project / city' }}</label><input type="text" id="mr" name="meta[role]" value="{{ old('meta.role', $e->meta('role')) }}"></div>
                    @if($e->type === 'testimonial')<div class="f"><label for="ms">Rating</label><select id="ms" name="meta[rating]">@for($s = 5; $s >= 1; $s--)<option value="{{ $s }}" @selected((int) old('meta.rating', $e->meta('rating', 5)) === $s)>{{ $s }} ★</option>@endfor</select></div>@endif
                </div>
            @else
                <div class="card f">
                    <label for="cat">Category</label>
                    <input type="text" id="cat" name="category" maxlength="80" value="{{ old('category', $e->category) }}" list="cats" placeholder="optional, e.g. Bedroom">
                    <datalist id="cats">@foreach(WebEntry::where('type', $e->type)->whereNotNull('category')->distinct()->pluck('category') as $c)<option value="{{ $c }}">@endforeach</datalist>
                    <small>Visitors can filter by category.</small>
                </div>
            @endif
        </div>
    </div>
</form>
@if($e->exists)
    <form method="POST" action="{{ route('webadmin.content.destroy', $e) }}" data-confirm="Remove “{{ $e->title }}” from the website?" style="margin-top:16px">@csrf @method('DELETE')<button class="b danger"><i class="fa-regular fa-trash-can"></i> Remove from website</button></form>
@endif
@endsection
