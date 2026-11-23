@extends('layouts.admin')
@section('title', 'Day book')

@section('content')
@php $typeTone = ['sales' => 'pos', 'receipt' => 'info', 'purchase' => 'warn', 'payment' => 'neg', 'journal' => 'muted', 'contra' => 'muted', 'expense' => 'warn', 'credit_note' => 'neg', 'subcontract' => 'warn']; @endphp
<x-ins.page title="Day book" eyebrow="Accounts" :printable="true"
            subtitle="Every voucher in the general ledger. Entries made from invoices, bills, receipts and payments update themselves when the document changes.">
    <x-slot:actions>
        @if(auth()->user()->hasPermission('ledger.create'))
            <a href="{{ route('admin.journals.create', ['type' => 'contra']) }}" class="ins-btn"><i class="fa-solid fa-right-left"></i> Contra</a>
            <a href="{{ route('admin.journals.create') }}" class="ins-btn ins-btn-primary"><i class="fa-solid fa-plus"></i> Journal voucher</a>
        @endif
    </x-slot:actions>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @include('admin.accounting._nav', ['active' => 'journals.index', 'extra' =>
        '<div><label class="form-label mb-0 os-muted" style="font-size:12px">Type</label><select name="type" class="form-select form-select-sm"><option value="">All vouchers</option>'
        . collect(\App\Models\JournalEntry::TYPES)->map(fn ($l, $k) => '<option value="' . $k . '"' . (request('type') === $k ? ' selected' : '') . '>' . e($l) . '</option>')->implode('')
        . '</select></div><div><label class="form-label mb-0 os-muted" style="font-size:12px">Search</label><input name="q" value="' . e(request('q')) . '" class="form-control form-control-sm" placeholder="Voucher / narration"></div>'])

    <div class="d-flex gap-2 flex-wrap mb-3">
        @foreach($totals as $t => $x)<span class="os-pill is-{{ $typeTone[$t] ?? 'muted' }}">{{ \App\Models\JournalEntry::TYPES[$t] ?? $t }} · {{ $x->n }} · {{ inr_short($x->a) }}</span>@endforeach
    </div>

    <x-ins.panel :flush="true">
        <div class="ins-table-wrap">
            <table class="ins-table">
                <thead><tr><th>Date</th><th>Voucher</th><th>Narration</th><th>Accounts</th><th class="text-end">Amount</th></tr></thead>
                <tbody>
                @forelse($entries as $e)
                    <tr>
                        <td class="text-nowrap">{{ $e->entry_date->format('d M Y') }}</td>
                        <td class="text-nowrap"><a href="{{ route('admin.journals.show', $e) }}" class="fw-semibold">{{ $e->voucher_no }}</a><div><span class="os-pill is-{{ $typeTone[$e->voucher_type] ?? 'muted' }}">{{ \App\Models\JournalEntry::TYPES[$e->voucher_type] ?? $e->voucher_type }}</span>@if($e->is_manual) <span class="os-pill is-muted">manual</span>@endif</div></td>
                        <td>{{ $e->narration }}@if($e->project)<div class="os-muted">{{ $e->project->name }}</div>@endif</td>
                        <td style="font-size:12px">
                            @foreach($e->lines->sortByDesc('debit') as $l)
                                <div class="d-flex justify-content-between gap-3"><span class="{{ (float) $l->credit ? 'ps-3' : '' }}">{{ (float) $l->debit ? 'Dr' : 'Cr' }} {{ $l->account->name }}</span><span class="text-nowrap">{{ inr((float) $l->debit ?: (float) $l->credit, 2) }}</span></div>
                            @endforeach
                        </td>
                        <td class="text-end fw-semibold text-nowrap">{{ inr($e->amount, 2) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5"><div class="ins-empty">No vouchers in this period.</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </x-ins.panel>
    {{ $entries->links() }}
</x-ins.page>
@endsection
