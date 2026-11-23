@extends('layouts.admin')
@section('title', 'Sales register')

@section('content')
@php
    $sum = fn ($k) => $rows->sum($k);
    $intra = $rows->sum('cgst') + $rows->sum('sgst');
@endphp
<x-ins.page title="Sales register" eyebrow="Reports · GST" :period="$period" export="sales-reg"
            subtitle="Every tax invoice, credit note and retail return in the period, with the GST split - project bills, product invoices and retail together.">
    <x-slot:actions>
        <form method="GET" class="m-0">@foreach(request()->except('kind') as $k => $v)@if(!is_array($v))<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif @endforeach
            <select name="kind" class="form-select" onchange="this.form.submit()"><option value="">All documents</option>@foreach($kinds as $k)<option @selected(request('kind') === $k)>{{ $k }}</option>@endforeach</select></form>
    </x-slot:actions>

    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Taxable value" :value="inr_short($sum('taxable'))" icon="fa-file-invoice" tone="hero"><span>{{ $rows->where('total', '>', 0)->count() }} invoices · {{ $rows->where('total', '<', 0)->count() }} credits</span></x-ins.kpi>
        <x-ins.kpi label="CGST + SGST" :value="inr_short($intra)" icon="fa-building-columns" tone="info"><span>within the state</span></x-ins.kpi>
        <x-ins.kpi label="IGST" :value="inr_short($sum('igst'))" icon="fa-route" tone="info"><span>out of state</span></x-ins.kpi>
        <x-ins.kpi label="Invoice value" :value="inr_short($sum('total'))" icon="fa-indian-rupee-sign" tone="pos"><span>{{ $rows->whereNull('gstin')->count() }} to unregistered buyers (B2C)</span></x-ins.kpi>
    </div>

    <x-ins.panel :flush="true">
        <div class="ins-table-wrap"><table class="ins-table" id="sales-reg">
            <thead><tr><th>Date</th><th>Document</th><th>Type</th><th>Party</th><th>GSTIN</th><th class="text-end">Taxable</th><th class="text-end">CGST</th><th class="text-end">SGST</th><th class="text-end">IGST</th><th class="text-end">Total</th><th>IRN</th></tr></thead>
            <tbody>
            @forelse($rows as $x)
                <tr class="{{ $x->total < 0 ? 'ins-neg' : '' }}">
                    <td class="text-nowrap">{{ \Carbon\Carbon::parse($x->d)->format('d M Y') }}</td>
                    <td class="fw-semibold text-nowrap">{{ $x->no }}</td><td>{{ $x->kind }}</td><td>{{ $x->party ?: '—' }}</td><td class="os-muted">{{ $x->gstin ?: 'B2C' }}</td>
                    <td class="text-end">{{ inr($x->taxable) }}</td><td class="text-end">{{ inr($x->cgst) }}</td><td class="text-end">{{ inr($x->sgst) }}</td><td class="text-end">{{ inr($x->igst) }}</td>
                    <td class="text-end fw-semibold">{{ inr($x->total) }}</td><td class="os-muted">{{ $x->irn ? 'yes' : '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="11"><div class="ins-empty">No invoices in this period.</div></td></tr>
            @endforelse
            </tbody>
            @if($rows->isNotEmpty())
            <tfoot><tr class="fw-semibold"><td colspan="5">Total</td><td class="text-end">{{ inr($sum('taxable')) }}</td><td class="text-end">{{ inr($sum('cgst')) }}</td><td class="text-end">{{ inr($sum('sgst')) }}</td><td class="text-end">{{ inr($sum('igst')) }}</td><td class="text-end">{{ inr($sum('total')) }}</td><td></td></tr></tfoot>
            @endif
        </table></div>
    </x-ins.panel>
    @unless(request()->filled('kind'))
        <p class="os-muted small">Taxable value {{ inr($rows->sum('taxable')) }} = revenue in the books {{ inr($tie['revenue']) }}
            + advance bills {{ inr($tie['advances']) }} (held as client advances until the work is billed){{ abs($tie['post_tax_discounts']) > 0.5 ? ' + discounts given after tax ' . inr($tie['post_tax_discounts']) : '' }}.
            GST here equals output GST in the books.</p>
    @endunless
</x-ins.page>
@endsection
