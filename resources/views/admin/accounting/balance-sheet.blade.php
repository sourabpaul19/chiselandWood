@extends('layouts.admin')
@section('title', 'Balance sheet')

@section('content')
@php $ok = abs($bs['total_assets'] - $bs['total_liabilities']) < 0.05; @endphp
<x-ins.page title="Balance sheet" eyebrow="Accounts" :printable="true" :subtitle="'As at ' . $to->format('d M Y') . ($companyScope === null ? ' · all entities' : '')">
    @include('admin.accounting._nav', ['active' => 'financials.balance-sheet', 'asOf' => true])
    <div class="alert {{ $ok ? 'alert-success' : 'alert-danger' }} py-2">{{ $ok ? 'Assets equal liabilities + equity.' : 'Difference of ' . inr(abs($bs['total_assets'] - $bs['total_liabilities']), 2) . ' - check opening balances.' }}</div>
    <div class="ins-grid ins-g-2" style="align-items:start">
        <x-ins.panel title="Liabilities & equity" :flush="true">
            <table class="ins-table"><tbody>
                <tr class="table-light"><td colspan="2" class="fw-semibold">Capital & reserves</td></tr>
                @foreach($bs['equity'] as $r)<tr><td class="ps-4">{{ $r->account->name }}</td><td class="text-end">{{ inr($r->amount, 2) }}</td></tr>@endforeach
                <tr><td class="ps-4">Profit / (loss) this year</td><td class="text-end {{ $bs['profit'] < 0 ? 'ins-neg' : '' }}">{{ inr($bs['profit'], 2) }}</td></tr>
                @foreach($bs['liabilities'] as $group => $rows)
                    <tr class="table-light"><td colspan="2" class="fw-semibold">{{ $group }}</td></tr>
                    @foreach($rows as $r)<tr><td class="ps-4"><a href="{{ route('admin.ledger.index', ['account' => $r->account->id, 'to' => $to->toDateString()]) }}">{{ $r->account->name }}</a></td><td class="text-end">{{ inr($r->amount, 2) }}</td></tr>@endforeach
                @endforeach
            </tbody><tfoot><tr><th>Total</th><th class="text-end">{{ inr($bs['total_liabilities'], 2) }}</th></tr></tfoot></table>
        </x-ins.panel>
        <x-ins.panel title="Assets" :flush="true">
            <table class="ins-table"><tbody>
                @foreach($bs['assets'] as $group => $rows)
                    <tr class="table-light"><td colspan="2" class="fw-semibold">{{ $group }}</td></tr>
                    @foreach($rows as $r)<tr><td class="ps-4"><a href="{{ route('admin.ledger.index', ['account' => $r->account->id, 'to' => $to->toDateString()]) }}">{{ $r->account->name }}</a></td><td class="text-end {{ $r->amount < 0 ? 'ins-neg' : '' }}">{{ inr($r->amount, 2) }}</td></tr>@endforeach
                @endforeach
            </tbody><tfoot><tr><th>Total</th><th class="text-end">{{ inr($bs['total_assets'], 2) }}</th></tr></tfoot></table>
        </x-ins.panel>
    </div>
</x-ins.page>
@endsection
