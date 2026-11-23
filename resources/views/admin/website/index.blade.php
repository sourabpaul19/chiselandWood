@extends('layouts.admin')
@section('title', 'Website content')

@section('content')
@php [$single, $plural, $prefix, $icon] = \App\Models\WebEntry::TYPES[$type]; $u = auth()->user(); @endphp
<x-ins.page title="Website content" eyebrow="Sales · Website" :printable="false"
            subtitle="Everything the public website shows. Changes go live as soon as you save.">
    <x-slot:actions>
        <a class="ins-btn" href="{{ route('home') }}" target="_blank" rel="noopener"><i class="fa-solid fa-arrow-up-right-from-square"></i> View website</a>
        @if($u->hasPermission('website.edit'))<a class="ins-btn" href="{{ route('admin.website.settings') }}"><i class="fa-solid fa-sliders"></i> Site details</a>@endif
        @if($u->hasPermission('website.create'))<a class="ins-btn ins-btn-primary" href="{{ route('admin.website.create', ['type' => $type]) }}"><i class="fa-solid fa-plus"></i> Add {{ strtolower($single) }}</a>@endif
    </x-slot:actions>

    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif

    <div class="ins-grid ins-g-main" style="align-items:start">
        <div>
            <div class="ins-chips mb-3">
                @foreach(\App\Models\WebEntry::TYPES as $k => $t)
                    <a class="ins-chip {{ $k === $type ? 'is-active' : '' }}" style="display:inline-flex;align-items:center;gap:6px" href="{{ route('admin.website.index', ['type' => $k]) }}"><i class="fa-solid {{ $t[3] }}"></i><span>{{ $t[1] }}</span><span style="opacity:.65">{{ $counts[$k] ?? 0 }}</span></a>
                @endforeach
            </div>
            <x-ins.panel :title="$plural" :flush="true">
                <x-slot:head>
                    <form method="GET" class="d-flex gap-2"><input type="hidden" name="type" value="{{ $type }}"><input name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Search title"><button class="ins-btn ins-btn-sm">Search</button></form>
                </x-slot:head>
                <table class="ins-table">
                    <thead><tr><th style="width:70px"></th><th>Title</th><th>Category</th><th>Status</th><th class="text-end">Order</th><th></th></tr></thead>
                    <tbody>
                    @forelse($items as $e)
                        <tr>
                            <td>@if($src = $e->coverUrl())<img src="{{ $src }}" alt="" style="width:56px;height:42px;object-fit:cover;border-radius:6px">@else<span class="os-muted"><i class="fa-regular fa-image"></i></span>@endif</td>
                            <td><b>{{ $e->title }}</b>
                                <div class="os-muted small">@if($e->url()){{ '/' . $prefix . '/' . $e->slug }}@endif @if($e->file) · <i class="fa-regular fa-file-pdf"></i> PDF @endif @if($e->gallery) · {{ count($e->gallery) }} photos @endif</div></td>
                            <td>{{ $e->category ?: '—' }}</td>
                            <td>@if($e->is_published)<span class="os-pill is-pos">live</span>@else<span class="os-pill is-muted">hidden</span>@endif
                                @if($e->is_featured)<span class="os-pill is-info">featured</span>@endif</td>
                            <td class="text-end">{{ $e->sort }}</td>
                            <td class="text-end text-nowrap">
                                @if($e->is_published && $e->url())<a class="ins-btn ins-btn-sm" href="{{ $e->url() }}" target="_blank" rel="noopener" title="Open on the website"><i class="fa-solid fa-arrow-up-right-from-square"></i></a>@endif
                                @if($u->hasPermission('website.edit'))<a class="ins-btn ins-btn-sm" href="{{ route('admin.website.edit', $e) }}">Edit</a>@endif
                                @if($u->hasPermission('website.delete'))
                                    <form method="POST" action="{{ route('admin.website.destroy', $e) }}" class="d-inline" onsubmit="return confirm('Remove {{ addslashes($e->title) }} from the website?')">@csrf @method('DELETE')<button class="ins-btn ins-btn-sm" title="Remove"><i class="fa-regular fa-trash-can"></i></button></form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><div class="ins-empty">No {{ strtolower($plural) }} yet.</div></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </x-ins.panel>
            @if($items->hasPages())<div class="mt-3">{{ $items->links() }}</div>@endif
        </div>
        <div class="d-grid gap-3">
            <x-ins.panel title="Website enquiries">
                <div class="small">
                    <p class="mb-2">Every form on the website (contact, quote, estimators, catalogue and partner forms) creates a <b>Lead</b> with source <b>Website</b>, and the sales team gets a notification.</p>
                    <p class="mb-2"><b style="font-size:20px">{{ $webLeads }}</b> website leads in the last 30 days.</p>
                    @if($u->hasPermission('leads.view'))<a class="ins-btn ins-btn-sm" href="{{ route('admin.leads.index', $leadSource ? ['lead_source_id' => $leadSource] : []) }}">Open leads</a>@endif
                </div>
            </x-ins.panel>
            <x-ins.panel title="Where this shows">
                <div class="small">
                    @switch($type)
                        @case('studio')<p class="mb-0">Interior design studio page and the home page. Each item has its own page with an enquiry form.</p>@break
                        @case('idea')<p class="mb-0">Living space ideas page and the home page. Add a gallery - visitors can open photos full screen.</p>@break
                        @case('project')<p class="mb-0">Portfolio page and the home page. Upload a cover and a gallery of the finished space.</p>@break
                        @case('catalogue')<p class="mb-0">Catalogues page. Attach the PDF; visitors open it and can ask for prices.</p>@break
                        @case('post')<p class="mb-0">Blog. Write in plain text - leave a blank line between paragraphs.</p>@break
                        @case('testimonial')<p class="mb-0">Home and Why-us pages. Put the quote in the text, the client's name and role below.</p>@break
                        @case('team')<p class="mb-0">About us page. Add a square photo, name and role.</p>@break
                    @endswitch
                </div>
            </x-ins.panel>
        </div>
    </div>
</x-ins.page>
@endsection
