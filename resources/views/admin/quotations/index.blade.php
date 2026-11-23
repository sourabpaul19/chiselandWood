@extends('layouts.admin')
@section('title', 'Quotations')

@section('content')
@php $tone = ['draft' => 'muted', 'sent' => 'info', 'accepted' => 'pos', 'rejected' => 'neg', 'expired' => 'warn']; @endphp
<x-ins.page title="Quotations" eyebrow="Pre-sales" :printable="false" export="quotes-table"
            subtitle="Offers sent to clients, built from approved estimates - with validity, response and hit rate.">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif

    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Awaiting client" :value="inr_short($stats['sent_value'])" icon="fa-paper-plane" tone="hero" :href="route('admin.quotations.index', ['status' => 'sent'])"><span>{{ $stats['sent'] }} sent</span></x-ins.kpi>
        <x-ins.kpi label="Won" :value="inr_short($stats['won_value'])" icon="fa-trophy" tone="pos"><span>accepted, incl. GST</span></x-ins.kpi>
        <x-ins.kpi label="Hit rate" :value="$stats['hit_rate'] === null ? '–' : $stats['hit_rate'] . '%'" icon="fa-bullseye" tone="info"><span>accepted vs rejected</span></x-ins.kpi>
        <x-ins.kpi label="Expiring in 7 days" :value="$stats['expiring']" icon="fa-hourglass-end" :tone="$stats['expiring'] ? 'warn' : null"><span>follow up now</span></x-ins.kpi>
    </div>

    <nav class="os-tabs">
        <a href="{{ route('admin.quotations.index') }}" class="{{ !request('status') ? 'is-on' : '' }}">All <b>{{ $counts->sum() }}</b></a>
        @foreach(['draft', 'sent', 'accepted', 'rejected'] as $s)
            <a href="{{ route('admin.quotations.index', ['status' => $s]) }}" class="{{ request('status') === $s ? 'is-on' : '' }}">{{ ucfirst($s) }} <b>{{ $counts[$s] ?? 0 }}</b></a>
        @endforeach
        <a href="{{ route('admin.quotations.index', ['status' => 'expired']) }}" class="{{ request('status') === 'expired' ? 'is-on' : '' }}">Expired</a>
    </nav>

    <x-ins.panel :flush="true">
        <x-slot:head>
            <form method="GET" class="os-filters">
                @if(request('status'))<input type="hidden" name="status" value="{{ request('status') }}">@endif
                <input type="search" name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Number, subject, client">
                <button class="ins-btn"><i class="fa-solid fa-magnifying-glass"></i></button>
            </form>
        </x-slot:head>
        <div class="ins-table-wrap">
            <table class="ins-table" id="quotes-table">
                <thead><tr><th>Quotation</th><th>To</th><th>Estimate</th><th>Date</th><th>Valid until</th><th class="text-end">Total</th><th>Status</th></tr></thead>
                <tbody>
                @forelse($quotes as $q)
                    <tr>
                        <td><a href="{{ route('admin.quotations.show', $q) }}" class="fw-semibold">{{ $q->quotation_no }}</a><div class="os-muted">{{ \Illuminate\Support\Str::limit($q->subject, 50) }}</div></td>
                        <td>{{ $q->to_name }}<div class="os-muted">{{ $q->to_company }}</div></td>
                        <td><a href="{{ route('admin.estimates.show', $q->estimate_id) }}">{{ $q->estimate?->estimate_no }}</a> <span class="os-muted">V{{ $q->version?->version_no }}</span></td>
                        <td>{{ $q->quotation_date->format('d M Y') }}</td>
                        <td class="{{ $q->isExpired() ? 'ins-neg' : '' }}">{{ $q->valid_until->format('d M Y') }}</td>
                        <td class="text-end fw-semibold">{{ inr($q->grand_total) }}</td>
                        <td><span class="os-pill is-{{ $q->isExpired() ? 'warn' : ($tone[$q->status] ?? 'muted') }}">{{ $q->isExpired() ? 'Expired' : ucfirst($q->status) }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="7"><div class="ins-empty">No quotations yet. Quotations are made from an approved estimate.</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </x-ins.panel>
    <div class="mt-3">{{ $quotes->links() }}</div>
</x-ins.page>
@endsection
