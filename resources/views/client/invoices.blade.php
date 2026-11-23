@extends('layouts.client')
@section('title', 'Invoices & payments')

@section('content')
@php
    $due = $bills->sum('due');
    $paid = $bills->sum('paid');
@endphp
<x-ins.page title="Invoices & payments" eyebrow="Billing" export="client-bills"
            subtitle="All invoices issued to you, what you've paid and what's still due. Download any invoice or receipt as a PDF.">

    <div class="ins-grid ins-g-3">
        <x-ins.kpi label="Total invoiced" :value="inr($bills->sum('total'))" icon="fa-file-invoice" tone="hero">
            <span>{{ $bills->count() }} {{ \Illuminate\Support\Str::plural('invoice', $bills->count()) }}</span>
        </x-ins.kpi>
        <x-ins.kpi label="Paid" :value="inr($paid + $bills->sum('credited'))" icon="fa-circle-check" tone="pos" />
        <x-ins.kpi label="Amount due" :value="inr($due)" icon="fa-hourglass-half" :tone="$due > 0 ? 'warn' : 'pos'">
            <span>{{ $due > 0 ? 'Please pay by bank transfer or UPI' : 'Nothing due - thank you!' }}</span>
        </x-ins.kpi>
    </div>

    <x-ins.panel title="Your invoices" flush>
        <div class="ins-table-wrap">
            <table class="ins-table" id="client-bills" data-export="my-invoices">
                <thead><tr><th>Invoice</th><th>Date</th><th class="num">Amount</th><th class="num">Paid</th><th class="num">Due</th><th>Status</th><th class="no-export">Download</th></tr></thead>
                <tbody>
                    @forelse($bills as $b)
                        @php $status = $b->due <= 0.009 ? ['Paid', 'is-pos'] : ($b->paid + $b->credited > 0 ? ['Part paid', 'is-warn'] : ['Unpaid', 'is-neg']); @endphp
                        <tr>
                            <td class="name"><strong>{{ $b->no }}</strong><small>{{ $b->type === 'service' ? 'Design & services' : 'Materials & fittings' }}</small></td>
                            <td class="muted">{{ \Carbon\Carbon::parse($b->date)->format('d M Y') }}</td>
                            <td class="num strong">{{ inr($b->total, 2) }}</td>
                            <td class="num">{{ inr($b->paid + $b->credited, 2) }}</td>
                            <td class="num strong {{ $b->due > 0 ? 'ins-neg' : '' }}">{{ inr($b->due, 2) }}</td>
                            <td><span class="ins-pill {{ $status[1] }}">{{ $status[0] }}</span></td>
                            <td>
                                <div class="d-flex gap-2 flex-wrap">
                                    <a class="ins-btn" style="height:30px" href="{{ $b->type === 'service' ? route('client.service-invoice.pdf', $b->id) : route('client.invoice.pdf', $b->id) }}"><i class="fa-solid fa-file-pdf"></i> Invoice</a>
                                    @foreach($b->payments as $pay)
                                        <a class="ins-btn" style="height:30px" href="{{ route('client.receipt.download', $pay->id) }}" title="Receipt {{ $pay->receipt_no }} · {{ inr($pay->amount) }}"><i class="fa-solid fa-receipt"></i> {{ inr_short($pay->amount) }}</a>
                                    @endforeach
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7"><div class="ins-empty"><strong>No invoices yet</strong></div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ins.panel>
    <p class="ins-foot-note">Questions about a bill? Message the team from any project, or write to {{ setting('admin_email') }}.</p>
</x-ins.page>
@endsection
