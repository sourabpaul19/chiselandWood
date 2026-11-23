@extends('layouts.admin')
@section('title', 'E-invoice')

@section('content')
@php
    $u = auth()->user();
    $tone = ['pending' => 'warn', 'blocked' => 'neg', 'generated' => 'pos', 'not_applicable' => 'muted'];
    $label = ['pending' => 'IRN needed', 'blocked' => 'Fix first', 'generated' => 'IRN recorded', 'not_applicable' => 'B2C - not needed'];
    $b2b = $rows->where('b2b', true);
@endphp
<x-ins.page title="E-invoice (IRN)" eyebrow="Tax" :printable="true"
            subtitle="B2B tax invoices must be reported to the Invoice Registration Portal within 30 days. Download the JSON, upload it on the IRP, and record the IRN it returns.">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
    @unless($gsp)
        <div class="alert alert-info"><i class="fa-solid fa-plug"></i> <b>Direct IRN generation is not connected.</b> It needs a GSP account (e.g. via your GST software provider). Until then, upload the JSON on
            the e-invoice portal (bulk upload / offline tool) and record the IRN here. Seller: {{ $seller['LglNm'] }} · GSTIN {{ $seller['Gstin'] ?? 'not set' }}.</div>
    @endunless
    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="B2B invoices" :value="$b2b->count()" icon="fa-building" tone="hero" />
        <x-ins.kpi label="IRN recorded" :value="$rows->where('status', 'generated')->count()" icon="fa-qrcode" tone="pos" />
        <x-ins.kpi label="IRN needed" :value="$rows->where('status', 'pending')->count()" icon="fa-hourglass-half" :tone="$rows->where('status', 'pending')->count() ? 'warn' : 'pos'" />
        <x-ins.kpi label="Blocked" :value="$rows->where('status', 'blocked')->count()" icon="fa-circle-exclamation" :tone="$rows->where('status', 'blocked')->count() ? 'neg' : 'pos'"><span>missing data or past 30 days</span></x-ins.kpi>
    </div>
    <x-ins.panel :flush="true">
        <div class="ins-table-wrap">
            <table class="ins-table">
                <thead><tr><th>Invoice</th><th>Date</th><th>Client</th><th class="text-end">Value</th><th>Status</th><th style="min-width:340px"></th></tr></thead>
                <tbody>
                @foreach($rows as $r)
                    @php $i = $r->inv; @endphp
                    <tr>
                        <td><a href="{{ $r->kind === 'service' ? route('admin.service-invoices.show', $i->id) : route('admin.invoices.show', $i->id) }}" class="fw-semibold">{{ $i->invoice_no }}</a><div class="os-muted">{{ $r->kind === 'service' ? 'Service / RA' : 'Goods' }}</div></td>
                        <td>{{ \Carbon\Carbon::parse($i->invoice_date)->format('d M Y') }}</td>
                        <td>{{ $i->client?->user?->name }}<div class="os-muted">{{ $i->client?->gstin ?: 'unregistered' }}</div></td>
                        <td class="text-end">{{ inr($i->grand_total) }}</td>
                        <td><span class="os-pill is-{{ $tone[$r->status] }}">{{ $label[$r->status] }}</span></td>
                        <td>
                            @if($r->status === 'generated')
                                <div class="os-muted" style="font-size:11px;word-break:break-all">IRN {{ $i->irn }}<br>Ack {{ $i->ack_no }} · {{ $i->ack_date?->timezone('Asia/Kolkata')->format('d M Y H:i') }}</div>
                            @elseif($r->status === 'blocked')
                                <ul class="mb-0 ps-3 ins-neg" style="font-size:12px">@foreach($r->issues as $x)<li>{{ $x }}</li>@endforeach</ul>
                            @elseif($r->status === 'pending')
                                <div class="d-flex gap-2 flex-wrap">
                                    <a href="{{ route('admin.e-invoice.json', [$r->kind, $i->id]) }}" class="ins-btn"><i class="fa-solid fa-download"></i> JSON</a>
                                    @if($u->hasPermission('tax.edit'))<button class="ins-btn" data-bs-toggle="collapse" data-bs-target="#irn{{ $r->kind }}{{ $i->id }}">Record IRN</button>@endif
                                </div>
                                <form method="POST" action="{{ route('admin.e-invoice.irn', [$r->kind, $i->id]) }}" class="collapse mt-2" id="irn{{ $r->kind }}{{ $i->id }}">@csrf
                                    <input name="irn" class="form-control form-control-sm mb-1" placeholder="IRN (64 characters)" maxlength="64">
                                    <div class="d-flex gap-1"><input name="ack_no" class="form-control form-control-sm" placeholder="Ack no."><input type="datetime-local" name="ack_date" class="form-control form-control-sm"><button class="ins-btn">Save</button></div>
                                </form>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </x-ins.panel>
</x-ins.page>
@endsection
