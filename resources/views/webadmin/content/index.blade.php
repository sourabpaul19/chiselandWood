@extends('webadmin.layout')
@php [$single, $plural, $prefix, $icon] = \App\Models\WebEntry::TYPES[$type]; @endphp
@section('title', 'Content')
@section('sub', 'Items the website lists and gives their own page. Hidden items stay saved but do not show.')
@section('actions')<a class="b gold" href="{{ route('webadmin.content.create', ['type' => $type]) }}"><i class="fa-solid fa-plus"></i> Add {{ strtolower($single) }}</a>@endsection

@section('content')
<div class="tabs">
    @foreach(\App\Models\WebEntry::TYPES as $k => $t)
        <a class="{{ $k === $type ? 'on' : '' }}" href="{{ route('webadmin.content.index', ['type' => $k]) }}"><i class="fa-solid {{ $t[3] }}"></i> {{ $t[1] }} <span>{{ $counts[$k] ?? 0 }}</span></a>
    @endforeach
</div>
<form class="filters" method="GET">
    <input type="hidden" name="type" value="{{ $type }}">
    <input class="in" name="q" value="{{ request('q') }}" placeholder="Search title">
    <select class="in" name="status" onchange="this.form.submit()"><option value="">Live and hidden</option><option value="live" @selected(request('status') === 'live')>Live only</option><option value="hidden" @selected(request('status') === 'hidden')>Hidden only</option></select>
    <button class="b sm">Search</button>
</form>
<div class="t-wrap">
    <table class="t">
        <thead><tr><th style="width:80px"></th><th>Title</th><th>Category</th><th>Status</th><th>Order</th><th>Updated</th><th></th></tr></thead>
        <tbody>
        @forelse($items as $e)
            <tr>
                <td>@if($src = $e->coverUrl())<img class="thumb" src="{{ $src }}" alt="" loading="lazy">@else<span class="thumb"></span>@endif</td>
                <td><a href="{{ route('webadmin.content.edit', $e) }}"><b style="color:var(--ink);font-weight:500">{{ $e->title }}</b></a>
                    <div class="muted small">@if($e->url())/{{ $prefix }}/{{ $e->slug }}@endif @if($e->gallery) · {{ count($e->gallery) }} photos @endif @if($e->file) · PDF @endif</div></td>
                <td>{{ $e->category ?: '—' }}</td>
                <td>@if($e->is_published)<span class="pill live">Live</span>@else<span class="pill">Hidden</span>@endif @if($e->is_featured)<span class="pill gold">Featured</span>@endif</td>
                <td>{{ $e->sort }}</td>
                <td class="muted small">{{ $e->updated_at->diffForHumans() }}</td>
                <td style="text-align:right;white-space:nowrap">
                    @if($e->is_published && $e->url())<a class="b sm" href="{{ $e->url() }}" target="_blank" rel="noopener" title="Open on the website"><i class="fa-solid fa-arrow-up-right-from-square"></i></a>@endif
                    <a class="b sm" href="{{ route('webadmin.content.edit', $e) }}">Edit</a>
                </td>
            </tr>
        @empty
            <tr><td colspan="7"><div class="empty">No {{ strtolower($plural) }} yet. <a style="color:var(--gold-2)" href="{{ route('webadmin.content.create', ['type' => $type]) }}">Add the first one</a>.</div></td></tr>
        @endforelse
        </tbody>
    </table>
</div>
@if($items->hasPages())<div class="pager">{{ $items->links() }}</div>@endif
@endsection
