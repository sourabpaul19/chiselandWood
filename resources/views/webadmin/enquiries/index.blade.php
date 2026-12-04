@extends('webadmin.layout')
@php use App\Support\WebsiteEnquiries; @endphp
@section('title', 'Enquiries')
@section('sub', 'Every form sent on the website. Each one is also a Lead in the portal, where the sales team follows it up.')
@section('actions')<a class="b" href="{{ route('webadmin.enquiries.export', request()->query()) }}"><i class="fa-solid fa-file-csv"></i> Export CSV</a>@endsection

@section('content')
<form class="filters" method="GET">
    <input class="in" name="q" value="{{ request('q') }}" placeholder="Name, phone or email">
    <select class="in" name="form"><option value="">All forms</option>@foreach($forms as $f)<option @selected(request('form') === $f)>{{ $f }}</option>@endforeach</select>
    <input class="in" type="date" name="from" value="{{ request('from') }}" aria-label="From date">
    <input class="in" type="date" name="to" value="{{ request('to') }}" aria-label="To date">
    <button class="b sm">Filter</button>
    @if(request()->hasAny(['q', 'form', 'from', 'to']))<a class="b sm" href="{{ route('webadmin.enquiries.index') }}">Clear</a>@endif
</form>
<div class="t-wrap">
    <table class="t">
        <thead><tr><th>Received</th><th>Name</th><th>Contact</th><th>Form</th><th>Status</th><th></th></tr></thead>
        <tbody>
        @forelse($items as $l)
            <tr>
                <td class="small">{{ $l->created_at->format('d M Y, h:i A') }}<div class="muted">{{ $l->created_at->diffForHumans() }}</div></td>
                <td><b style="color:var(--ink);font-weight:500">{{ $l->name }}</b>@if($l->city)<div class="muted small">{{ $l->city }}{{ $l->pincode ? ' · ' . $l->pincode : '' }}</div>@endif</td>
                <td class="small"><a href="tel:{{ $l->phone }}">{{ $l->phone }}</a>@if($l->email)<div><a class="muted" href="mailto:{{ $l->email }}">{{ $l->email }}</a></div>@endif</td>
                <td><span class="pill gold">{{ WebsiteEnquiries::formOf($l->notes) }}</span></td>
                <td><span class="pill {{ in_array($l->status_name, ['New', null], true) ? 'warn' : '' }}">{{ $l->status_name ?? 'New' }}</span></td>
                <td style="text-align:right"><a class="b sm" href="{{ route('webadmin.enquiries.show', $l) }}">Open</a></td>
            </tr>
        @empty
            <tr><td colspan="6"><div class="empty">No enquiries match.</div></td></tr>
        @endforelse
        </tbody>
    </table>
</div>
@if($items->hasPages())<div class="pager">{{ $items->links() }}</div>@endif
@endsection
