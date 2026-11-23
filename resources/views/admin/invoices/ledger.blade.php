@extends('layouts.admin')

@section('content')
<div class="section_header">
    <div class="d-flex align-items-center mb-2 justify-content-between">
        <h4>Invoice Ledger · {{ $invoice->invoice_no }}</h4>
        <div class="action_area">
            <a href="{{ route('admin.invoices.show', $invoice->id) }}" class="btn">Back to invoice</a>
        </div>
    </div>
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}">Home</a></li>
            <li class="breadcrumb-item"><a href="{{ route('admin.invoices.index') }}">Invoices</a></li>
            <li class="breadcrumb-item active" aria-current="page">Ledger</li>
        </ol>
    </nav>
</div>

<div class="card">
    <div class="card-header">
        <div class="d-flex flex-wrap gap-4" style="font-size:13.5px;font-weight:500">
            <span>Client: <strong>{{ $invoice->client->company_name ?: optional($invoice->client->user)->name }}</strong></span>
            <span>Invoice amount: <strong>{{ inr($invoice->grand_total, 2) }}</strong></span>
        </div>
    </div>

    <div class="card-body">
        <table class="table table-bordered">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Particulars</th>
                    <th class="text-end">Debit</th>
                    <th class="text-end">Credit</th>
                    <th class="text-end">Balance</th>
                </tr>
            </thead>
            <tbody>
                @foreach($entries as $row)
                    <tr>
                        <td>{{ \Carbon\Carbon::parse($row['date'])->format('d-m-Y') }}</td>
                        <td>{{ $row['particulars'] }}</td>
                        <td class="text-end">
                            {{ $row['debit'] ? number_format($row['debit'], 2) : '-' }}
                        </td>
                        <td class="text-end">
                            {{ $row['credit'] ? number_format($row['credit'], 2) : '-' }}
                        </td>
                        <td class="text-end">
                            {{ number_format($row['balance'], 2) }}
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <div class="mt-3">
            <strong>Status:</strong>
            @if($entries->last()['balance'] == 0)
                <span class="badge bg-success">Settled</span>
            @else
                <span class="badge bg-warning">Due</span>
            @endif
        </div>
    </div>
</div>
@endsection
