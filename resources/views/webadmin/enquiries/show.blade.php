@extends('webadmin.layout')
@php use App\Support\WebsiteEnquiries; @endphp
@section('title', $lead->name)
@section('sub', WebsiteEnquiries::formOf($lead->notes) . ' · received ' . $lead->created_at->format('d M Y, h:i A'))
@section('crumb')<a href="{{ route('webadmin.enquiries.index') }}">Enquiries</a> / {{ $lead->lead_id }}@endsection
@section('actions')
    <a class="b" href="tel:{{ $lead->phone }}"><i class="fa-solid fa-phone"></i> Call</a>
    @if($lead->email)<a class="b" href="mailto:{{ $lead->email }}"><i class="fa-regular fa-envelope"></i> Email</a>@endif
@endsection

@section('content')
<div class="main-side">
    <div class="card">
        <h2>Requirements</h2>
        <div style="white-space:pre-line;color:var(--ink)">{{ $lead->requirements ?: '—' }}</div>
        @if($page = WebsiteEnquiries::pageOf($lead->notes))
            {{-- the page comes from the visitor's browser: only link it when it is on this website --}}
            <p class="muted small" style="margin-top:16px">Sent from
                @if(str_starts_with($page, url('/')))<a href="{{ $page }}" target="_blank" rel="noopener noreferrer" style="color:var(--gold-2)">{{ $page }}</a>@else{{ $page }}@endif</p>
        @endif
    </div>
    <div class="card">
        <h2>Contact</h2>
        <ul class="list-plain">
            <li><span class="muted">Lead no</span><b style="font-weight:500">{{ $lead->lead_id }}</b></li>
            <li><span class="muted">Phone</span><a href="tel:{{ $lead->phone }}">{{ $lead->phone }}</a></li>
            <li><span class="muted">Email</span><span>{{ $lead->email ?: '—' }}</span></li>
            <li><span class="muted">City</span><span>{{ $lead->city ?: '—' }}</span></li>
            <li><span class="muted">Pincode</span><span>{{ $lead->pincode ?: '—' }}</span></li>
            <li><span class="muted">Property</span><span>{{ $lead->project_name ?: '—' }}</span></li>
            <li><span class="muted">Status</span><span class="pill">{{ $lead->status_name ?? 'New' }}</span></li>
        </ul>
        <p class="muted small" style="margin:14px 0 0">The sales team updates this lead in the portal.</p>
    </div>
</div>
@endsection
