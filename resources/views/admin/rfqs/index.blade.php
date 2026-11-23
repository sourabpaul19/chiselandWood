@extends('layouts.admin')
@section('title', 'RFQs')

@section('content')
@php $tone = ['draft' => 'muted', 'sent' => 'info', 'quotes_in' => 'warn', 'awarded' => 'pos', 'cancelled' => 'muted']; @endphp
<x-ins.page title="Requests for quotation" eyebrow="Procurement" :printable="false"
            subtitle="Ask several suppliers, compare rate, GST, freight, delivery, credit and warranty side by side, then award.">
    <x-slot:actions>
        @if(auth()->user()->hasPermission('purchase.create'))<a href="{{ route('admin.rfqs.create') }}" class="ins-btn ins-btn-primary"><i class="fa-solid fa-plus"></i> New RFQ</a>@endif
    </x-slot:actions>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif

    @if($toQuote->isNotEmpty())
        <div class="ins-note mb-3"><i class="fa-solid fa-inbox"></i> <b>Approved indents waiting for quotes:</b>
            @foreach($toQuote as $i)<a href="{{ route('admin.rfqs.create', ['indent' => $i->id]) }}" class="os-pill is-brand ms-1 text-decoration-none">{{ $i->indent_no }} · {{ $i->project?->name ?? 'stock' }} → RFQ</a>@endforeach
        </div>
    @endif

    <nav class="os-tabs">
        <a href="{{ route('admin.rfqs.index') }}" class="{{ !request('status') ? 'is-on' : '' }}">All <b>{{ $counts->sum() }}</b></a>
        @foreach(\App\Models\Rfq::STATUSES as $k => $label)<a href="{{ route('admin.rfqs.index', ['status' => $k]) }}" class="{{ request('status') === $k ? 'is-on' : '' }}">{{ $label }} <b>{{ $counts[$k] ?? 0 }}</b></a>@endforeach
    </nav>

    <x-ins.panel :flush="true">
        <div class="ins-table-wrap">
            <table class="ins-table">
                <thead><tr><th>RFQ</th><th>Project</th><th>Suppliers</th><th>Quotes due</th><th class="text-end">Lowest quote</th><th>Status</th></tr></thead>
                <tbody>
                @forelse($rfqs as $r)
                    @php $l1 = $r->vendors->where('status', 'quoted')->where('landed_total', '>', 0)->sortBy('landed_total')->first(); @endphp
                    <tr>
                        <td><a href="{{ route('admin.rfqs.show', $r) }}" class="fw-semibold">{{ $r->title }}</a><div class="os-muted">{{ $r->rfq_no }}{{ $r->indent ? ' · ' . $r->indent->indent_no : '' }}</div></td>
                        <td>{{ $r->project?->name ?? '—' }}</td>
                        <td>{{ $r->vendors->where('status', 'quoted')->count() }} / {{ $r->vendors->count() }} quoted</td>
                        <td class="{{ $r->quote_due_date?->isPast() && in_array($r->status, ['draft', 'sent']) ? 'ins-neg' : '' }}">{{ $r->quote_due_date?->format('d M Y') ?? '—' }}</td>
                        <td class="text-end">{{ $l1 ? inr($l1->landed_total) : '—' }}</td>
                        <td><span class="os-pill is-{{ $tone[$r->status] }}">{{ \App\Models\Rfq::STATUSES[$r->status] }}</span>@if($r->awardedVendor)<div class="os-muted">{{ $r->awardedVendor->displayName() }}</div>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="6"><div class="ins-empty">No RFQs yet.</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </x-ins.panel>
    <div class="mt-3">{{ $rfqs->links() }}</div>
</x-ins.page>
@endsection
