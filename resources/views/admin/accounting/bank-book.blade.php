@extends('layouts.admin')
@section('title', 'Bank & cash')

@section('content')
@php
    $u = auth()->user();
    $fmt = fn ($v) => inr(abs($v), 2) . ' ' . ($v >= 0 ? 'Dr' : 'Cr');
    $asPerBank = $data['closing'] - $reco['uncleared_in'] + $reco['uncleared_out'];
    $canReco = $account->is_bank && $u->hasPermission('ledger.edit');
@endphp
<x-ins.page title="Bank & cash" eyebrow="Accounts" :printable="true" export="bank-table" subtitle="Bank and cash books, and reconciliation against the bank statement.">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
    @include('admin.accounting._nav', ['active' => 'bank-book.index', 'extra' => '<input type="hidden" name="account" value="' . $account->id . '">'])

    <div class="ins-grid ins-g-{{ min(4, $balances->count()) }}">
        @foreach($balances as $b)
            <a href="{{ route('admin.bank-book.index', ['account' => $b->account->id] + request()->only(['from', 'to', 'company'])) }}" class="text-reset text-decoration-none">
                <x-ins.kpi :label="$b->account->name" :value="inr($b->balance)" :icon="$b->account->is_cash ? 'fa-money-bill-wave' : 'fa-building-columns'" :tone="$b->account->id === $account->id ? 'hero' : null">
                    <span>{{ $b->account->bank_name ? $b->account->bank_name . ' ··' . $b->account->account_last4 : 'cash' }}</span></x-ins.kpi>
            </a>
        @endforeach
    </div>

    @if($account->is_bank)
        <x-ins.panel title="Reconciliation" :sub="'Period ' . $from->format('d M') . ' - ' . $to->format('d M Y')">
            <div class="row g-3 text-center">
                <div class="col-md-3"><div class="os-muted">Balance in our books</div><div class="fs-5 fw-semibold">{{ $fmt($data['closing']) }}</div></div>
                <div class="col-md-3"><div class="os-muted">Receipts not yet in bank</div><div class="fs-5 fw-semibold ins-warn">− {{ inr($reco['uncleared_in'], 2) }}</div></div>
                <div class="col-md-3"><div class="os-muted">Payments not yet cleared</div><div class="fs-5 fw-semibold ins-warn">+ {{ inr($reco['uncleared_out'], 2) }}</div></div>
                <div class="col-md-3"><div class="os-muted">Should match the bank statement</div><div class="fs-5 fw-bold">{{ $fmt($asPerBank) }}</div></div>
            </div>
        </x-ins.panel>
    @endif

    <form method="POST" action="{{ route('admin.bank-book.reconcile') }}" id="reco-form">@csrf
    <x-ins.panel :title="$account->name" :flush="true">
        @if($canReco)
            <x-slot:head><div class="d-flex gap-2 align-items-center">
                <input type="date" name="cleared_on" class="form-control form-control-sm" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" title="Date on the bank statement">
                <button name="action" value="clear" class="ins-btn ins-btn-primary">Mark cleared</button><button name="action" value="unclear" class="ins-btn">Unclear</button></div></x-slot:head>
        @endif
        <div class="ins-table-wrap">
            <table class="ins-table" id="bank-table">
                <thead><tr>@if($canReco)<th style="width:30px"><input type="checkbox" class="form-check-input" onclick="document.querySelectorAll('.rl').forEach(c => c.checked = this.checked)"></th>@endif
                    <th>Date</th><th>Voucher</th><th>Particulars</th><th class="text-end">In</th><th class="text-end">Out</th><th class="text-end">Balance</th>@if($account->is_bank)<th>Bank date</th>@endif</tr></thead>
                <tbody>
                <tr class="os-muted">@if($canReco)<td></td>@endif<td>{{ $from->format('d M Y') }}</td><td></td><td>Opening balance</td><td></td><td></td><td class="text-end">{{ $fmt($data['opening']) }}</td>@if($account->is_bank)<td></td>@endif</tr>
                @foreach($data['rows'] as $r)
                    <tr>@if($canReco)<td><input type="checkbox" name="lines[]" value="{{ $r->id }}" class="form-check-input rl"></td>@endif
                        <td class="text-nowrap">{{ \Carbon\Carbon::parse($r->entry_date)->format('d M Y') }}</td>
                        <td><a href="{{ route('admin.journals.show', $r->entry_id) }}">{{ $r->voucher_no }}</a></td>
                        <td>{{ $r->narration }}</td>
                        <td class="text-end ins-pos">{{ (float) $r->debit ? inr($r->debit, 2) : '' }}</td><td class="text-end">{{ (float) $r->credit ? inr($r->credit, 2) : '' }}</td>
                        <td class="text-end text-nowrap">{{ $fmt($r->balance) }}</td>
                        @if($account->is_bank)<td>@if($r->cleared_on)<span class="os-pill is-pos">{{ \Carbon\Carbon::parse($r->cleared_on)->format('d M') }}</span>@else<span class="os-pill is-warn">pending</span>@endif</td>@endif</tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </x-ins.panel>
    </form>

    <div class="ins-grid ins-g-2" style="align-items:start">
        @if($u->hasPermission('ledger.create'))
            <x-ins.panel title="Move money" sub="Cash withdrawn or deposited, transfer between banks">
                <a href="{{ route('admin.journals.create', ['type' => 'contra']) }}" class="ins-btn"><i class="fa-solid fa-right-left"></i> New contra voucher</a>
            </x-ins.panel>
        @endif
        @if($u->hasPermission('ledger.approve'))
            <x-ins.panel title="Lock the books" sub="After a month is closed and filed, stop entries on or before a date from changing">
                <form method="POST" action="{{ route('admin.books-lock.update') }}" class="d-flex gap-2">@csrf
                    <input type="date" name="books_locked_until" class="form-control" value="{{ setting('books_locked_until') }}" max="{{ today()->toDateString() }}">
                    <button class="ins-btn">Save</button></form>
                <div class="os-muted mt-1" style="font-size:12px">Leave empty to unlock.</div>
            </x-ins.panel>
        @endif
    </div>
</x-ins.page>
@endsection
