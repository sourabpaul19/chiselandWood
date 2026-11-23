@extends('layouts.admin')
@section('title', 'GST summary')

@section('content')
<x-ins.page title="GST summary" eyebrow="Tax" :printable="true" export="gst-table" :subtitle="'Output tax on invoices less input credit on bills, from the ledger · ' . $from->format('d M Y') . ' to ' . $to->format('d M Y')">
    <x-slot:actions>
        <form method="GET" class="d-flex gap-2 m-0"><input type="date" name="from" value="{{ $from->toDateString() }}" class="form-control form-control-sm"><input type="date" name="to" value="{{ $to->toDateString() }}" class="form-control form-control-sm"><button class="ins-btn">Apply</button></form>
        @if(\Illuminate\Support\Facades\Route::has('admin.reports.gstr1'))<a href="{{ route('admin.reports.gstr1') }}" class="ins-btn">GSTR-1 detail</a>@endif
    </x-slot:actions>
    <div class="ins-grid ins-g-3">
        <x-ins.kpi label="Output GST" :value="inr($rows->sum('output'))" icon="fa-file-invoice" tone="hero" />
        <x-ins.kpi label="Input credit" :value="inr($rows->sum('input'))" icon="fa-receipt" tone="info" />
        <x-ins.kpi label="Net payable" :value="inr($rows->sum('net'))" icon="fa-building-columns" :tone="$rows->sum('net') > 0 ? 'warn' : 'pos'" />
    </div>
    <x-ins.panel :flush="true">
        <table class="ins-table" id="gst-table">
            <thead><tr><th>Month</th><th class="text-end">Output</th><th class="text-end">Input credit</th><th class="text-end">CGST net</th><th class="text-end">SGST net</th><th class="text-end">IGST net</th><th class="text-end">Net payable</th><th>GSTR-3B due</th></tr></thead>
            <tbody>
            @forelse($rows as $r)
                @php $due = \Carbon\Carbon::parse($r->month . '-01')->addMonthNoOverflow()->day(20); @endphp
                <tr><td class="fw-semibold">{{ \Carbon\Carbon::parse($r->month . '-01')->format('M Y') }}</td>
                    <td class="text-end">{{ inr($r->output, 2) }}</td><td class="text-end">{{ inr($r->input, 2) }}</td>
                    <td class="text-end os-muted">{{ inr($r->cgst, 2) }}</td><td class="text-end os-muted">{{ inr($r->sgst, 2) }}</td><td class="text-end os-muted">{{ inr($r->igst, 2) }}</td>
                    <td class="text-end fw-semibold {{ $r->net < 0 ? 'ins-pos' : '' }}">{{ $r->net < 0 ? inr(-$r->net, 2) . ' credit c/f' : inr($r->net, 2) }}</td>
                    <td class="{{ $due->isPast() ? 'os-muted' : 'ins-warn' }}">{{ $due->format('d M Y') }}</td></tr>
            @empty
                <tr><td colspan="8"><div class="ins-empty">No GST in this period.</div></td></tr>
            @endforelse
            </tbody>
        </table>
    </x-ins.panel>
    <p class="ins-foot-note">Shown month by month; carried-forward credit is not netted across months here. GST payment and filing are not posted from this screen.</p>
</x-ins.page>
@endsection
