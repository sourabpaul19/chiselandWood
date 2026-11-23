@extends('layouts.admin')
@section('title', 'Trial balance')

@section('content')
@php
    $side = fn ($v) => [$v > 0 ? $v : 0, $v < 0 ? -$v : 0];
    $tot = ['od' => 0, 'oc' => 0, 'd' => 0, 'c' => 0, 'cd' => 0, 'cc' => 0];
    foreach ($rows as $r) {
        [$a, $b] = $side($r->opening); $tot['od'] += $a; $tot['oc'] += $b;
        $tot['d'] += $r->debit; $tot['c'] += $r->credit;
        [$a, $b] = $side($r->closing); $tot['cd'] += $a; $tot['cc'] += $b;
    }
    $ok = abs($tot['cd'] - $tot['cc']) < 0.05;
@endphp
<x-ins.page title="Trial balance" eyebrow="Accounts" :printable="true" export="tb-table" :subtitle="$from->format('d M Y') . ' to ' . $to->format('d M Y') . ($companyScope === null ? ' · all entities' : '')">
    @include('admin.accounting._nav', ['active' => 'financials.trial-balance'])
    <div class="alert {{ $ok ? 'alert-success' : 'alert-danger' }} py-2"><i class="fa-solid {{ $ok ? 'fa-circle-check' : 'fa-triangle-exclamation' }}"></i>
        {{ $ok ? 'Debits equal credits - the books are in balance.' : 'Out of balance by ' . inr(abs($tot['cd'] - $tot['cc']), 2) . '.' }}</div>
    <x-ins.panel :flush="true">
        <div class="ins-table-wrap">
            <table class="ins-table" id="tb-table">
                <thead><tr><th>Account</th><th>Group</th><th class="text-end">Opening Dr</th><th class="text-end">Opening Cr</th><th class="text-end">Debit</th><th class="text-end">Credit</th><th class="text-end">Closing Dr</th><th class="text-end">Closing Cr</th></tr></thead>
                <tbody>
                @foreach($rows->groupBy(fn ($r) => $r->account->type) as $type => $g)
                    <tr class="table-light"><td colspan="8" class="fw-semibold">{{ \App\Models\Account::TYPES[$type] }}</td></tr>
                    @foreach($g as $r)
                        @php [$od, $oc] = $side($r->opening); [$cd, $cc] = $side($r->closing); @endphp
                        <tr><td><a href="{{ route('admin.ledger.index', ['account' => $r->account->id] + request()->only(['from', 'to', 'company'])) }}">{{ $r->account->label() }}</a></td><td class="os-muted">{{ $r->account->group }}</td>
                            <td class="text-end">{{ $od ? inr($od, 2) : '' }}</td><td class="text-end">{{ $oc ? inr($oc, 2) : '' }}</td>
                            <td class="text-end">{{ $r->debit ? inr($r->debit, 2) : '' }}</td><td class="text-end">{{ $r->credit ? inr($r->credit, 2) : '' }}</td>
                            <td class="text-end fw-semibold">{{ $cd ? inr($cd, 2) : '' }}</td><td class="text-end fw-semibold">{{ $cc ? inr($cc, 2) : '' }}</td></tr>
                    @endforeach
                @endforeach
                </tbody>
                <tfoot><tr><th colspan="2" class="text-end">Total</th>@foreach($tot as $v)<th class="text-end">{{ inr($v, 2) }}</th>@endforeach</tr></tfoot>
            </table>
        </div>
    </x-ins.panel>
    <p class="ins-foot-note">Income and expense accounts start each financial year at zero; earlier years' profit sits in Reserves &amp; surplus.</p>
</x-ins.page>
@endsection
