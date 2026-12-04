@extends('webadmin.layout')
@section('title', 'Dashboard')
@section('sub', 'Everything the public website shows is managed here. Changes go live as soon as you save.')
@section('actions')<a class="b" href="{{ route('home') }}" target="_blank" rel="noopener"><i class="fa-solid fa-arrow-up-right-from-square"></i> View website</a>@endsection

@section('content')
@php use App\Models\WebEntry; use App\Support\WebsiteEnquiries; @endphp
<div class="grid g4" style="margin-bottom:18px">
    <a class="card stat" href="{{ route('webadmin.enquiries.index') }}"><i class="fa-solid fa-inbox"></i><div><b>{{ $enq30 }}</b><span>Enquiries, last 30 days ({{ $enqToday }} today)</span></div></a>
    <a class="card stat" href="{{ route('webadmin.careers.applications', ['status' => 'new']) }}"><i class="fa-solid fa-file-lines"></i><div><b>{{ $newApps }}</b><span>New job applications</span></div></a>
    <a class="card stat" href="{{ route('webadmin.careers.index') }}"><i class="fa-solid fa-briefcase"></i><div><b>{{ $openJobs }}</b><span>Open positions</span></div></a>
    <a class="card stat" href="{{ route('webadmin.content.index') }}"><i class="fa-solid fa-images"></i><div><b>{{ $counts->sum('live') }}</b><span>Live content items</span></div></a>
</div>

<div class="main-side">
    <div class="grid">
        <div class="card">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px"><h2 style="margin:0">Latest enquiries</h2><a class="b sm" href="{{ route('webadmin.enquiries.index') }}">All enquiries</a></div>
            @if($recent->count())
                <ul class="list-plain">
                    @foreach($recent as $l)
                        <li><a href="{{ route('webadmin.enquiries.show', $l) }}"><b style="color:var(--ink);font-weight:500">{{ $l->name }}</b> <span class="muted small">· {{ WebsiteEnquiries::formOf($l->notes) }}</span></a><span class="muted small">{{ $l->created_at->diffForHumans() }}</span></li>
                    @endforeach
                </ul>
            @else<div class="empty">No website enquiries yet.</div>@endif
        </div>
        <div class="card">
            <h2>Content on the website</h2>
            <div class="grid g4">
                @foreach(WebEntry::TYPES as $k => $t)
                    <a class="sec-card" href="{{ route('webadmin.content.index', ['type' => $k]) }}" style="padding:12px 14px"><div><b>{{ $t[1] }}</b><small>{{ $counts[$k]->live ?? 0 }} live · {{ $counts[$k]->n ?? 0 }} total</small></div><i class="fa-solid {{ $t[3] }}"></i></a>
                @endforeach
            </div>
        </div>
    </div>
    <div class="grid">
        <div class="card">
            <h2>Quick links</h2>
            <div class="grid" style="gap:8px">
                <a class="b" href="{{ route('webadmin.sections.edit', 'home-banner') }}"><i class="fa-solid fa-image"></i> Home banner slides</a>
                <a class="b" href="{{ route('webadmin.sections.edit', 'home-faq') }}"><i class="fa-solid fa-circle-question"></i> Home FAQ</a>
                <a class="b" href="{{ route('webadmin.content.create', ['type' => 'post']) }}"><i class="fa-solid fa-pen"></i> Write a blog post</a>
                <a class="b" href="{{ route('webadmin.settings.edit') }}"><i class="fa-solid fa-phone"></i> Phone, email &amp; socials</a>
            </div>
        </div>
        <div class="card">
            <h2>Recently edited</h2>
            <ul class="list-plain">
                @forelse($updated as $e)
                    <li><a href="{{ route('webadmin.content.edit', $e) }}">{{ $e->title }}</a><span class="muted small">{{ $e->updated_at->diffForHumans() }}</span></li>
                @empty<li class="muted">Nothing yet.</li>@endforelse
            </ul>
        </div>
    </div>
</div>
@endsection
