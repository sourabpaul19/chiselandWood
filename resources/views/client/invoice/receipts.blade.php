@extends('layouts.client')
@section('title', 'Receipts · ' . $invoice->invoice_no)

@section('content')
<x-ins.page :title="'Receipts for ' . $invoice->invoice_no" eyebrow="Billing" :printable="false"
            :subtitle="'Invoice dated ' . \Carbon\Carbon::parse($invoice->invoice_date)->format('d M Y') . ' for ' . inr($invoice->grand_total, 2) . '.'">
    <x-slot:actions>
        <a href="{{ route('client.invoices') }}" class="ins-btn"><i class="fa-solid fa-arrow-left"></i> All invoices</a>
        <a href="{{ route('client.invoice.pdf', $invoice->id) }}" class="ins-btn ins-btn-primary"><i class="fa-solid fa-file-pdf"></i> Invoice PDF</a>
    </x-slot:actions>

    <x-ins.panel title="Payments received" flush>
        <div class="ins-table-wrap">
            <table class="ins-table">
                <thead><tr><th>Receipt</th><th>Date</th><th>Method</th><th class="num">Amount</th><th></th></tr></thead>
                <tbody>
                    @forelse($receipts as $r)
                        <tr>
                            <td class="strong">{{ $r->receipt_no }}</td>
                            <td class="muted">{{ \Carbon\Carbon::parse($r->payment_date)->format('d M Y') }}</td>
                            <td>{{ $r->payment_method }}</td>
                            <td class="num strong">{{ inr($r->amount, 2) }}</td>
                            <td class="num"><a href="{{ route('client.receipt.download', $r->id) }}" class="ins-btn" style="height:30px"><i class="fa-solid fa-download"></i> PDF</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><div class="ins-empty"><strong>No payments recorded yet</strong></div></td></tr>
                    @endforelse
                </tbody>
                @if($receipts->isNotEmpty())
                    <tfoot><tr><td colspan="3">Total paid</td><td class="num">{{ inr($receipts->sum('amount'), 2) }}</td><td></td></tr></tfoot>
                @endif
            </table>
        </div>
    </x-ins.panel>
</x-ins.page>
@endsection
