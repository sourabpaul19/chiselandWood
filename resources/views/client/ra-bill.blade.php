@extends('layouts.client')
@section('title', $b->ra_no)

@section('content')
@php $inv = $b->invoice; @endphp
<x-ins.page :title="$b->ra_no" :eyebrow="$b->project?->name" :printable="true"
            :subtitle="'Work ' . ($b->period_from ? 'from ' . $b->period_from->format('d M') . ' ' : '') . 'up to ' . $b->period_to->format('d M Y') . ' · contract ' . $b->contract?->contract_no">
    <x-slot:actions><a href="{{ route('client.ra-bills') }}" class="ins-btn">All bills</a></x-slot:actions>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    <div class="ins-grid ins-g-main" style="align-items:start">
        <x-ins.panel title="Measurement" sub="% of each part of the work complete - this bill is the increase since the last one" :flush="true">
            <table class="ins-table">
                <thead><tr><th>Work</th><th class="text-end">Value</th><th class="text-end">Last bill</th><th class="text-end">Now</th><th class="text-end">This bill</th></tr></thead>
                <tbody>
                @foreach($b->items->filter(fn ($i) => (float) $i->cumulative_pct > 0) as $it)
                    <tr><td>{{ \Illuminate\Support\Str::after($it->description, ' · ') ?: $it->description }}</td><td class="text-end">{{ inr($it->contract_amount) }}</td>
                        <td class="text-end os-muted">{{ (float) $it->previous_pct }}%</td>
                        <td class="text-end"><div class="d-flex align-items-center gap-2 justify-content-end"><div class="progress" style="width:60px;height:6px"><div class="progress-bar" style="width:{{ $it->cumulative_pct }}%"></div></div><b>{{ (float) $it->cumulative_pct }}%</b></div></td>
                        <td class="text-end">{{ abs($it->amount) >= 0.01 ? inr($it->amount) : '—' }}</td></tr>
                @endforeach
                </tbody>
            </table>
        </x-ins.panel>
        <div style="display:grid;gap:12px">
            <x-ins.panel title="Amount">
                <table class="table table-sm mb-0">
                    <tr><td>Work done this bill</td><td class="text-end fw-semibold">{{ inr($b->gross_amount) }}</td></tr>
                    <tr><td>+ GST {{ (float) $b->gst_rate }}%</td><td class="text-end">{{ inr($b->gst_amount) }}</td></tr>
                    @if((float) $b->advance_recovery)<tr><td>− From your advance</td><td class="text-end">{{ inr($b->advance_recovery) }}</td></tr>@endif
                    @if((float) $b->retention_amount)<tr><td>− Retention (returned later)</td><td class="text-end">{{ inr($b->retention_amount) }}</td></tr>@endif
                    <tr class="fw-bold"><td>To pay</td><td class="text-end">{{ inr($b->net_receivable) }}</td></tr>
                    @if((float) $b->tds_amount)<tr><td class="os-muted" colspan="2" style="font-size:12px">If you deduct TDS ({{ (float) $b->tds_rate }}% ≈ {{ inr($b->tds_amount) }}), pay the balance and share Form 16A.</td></tr>@endif
                </table>
            </x-ins.panel>
            @if($b->status === 'submitted')
                <x-ins.panel title="Your decision">
                    <form method="POST" action="{{ route('client.ra-bills.decide', $b) }}" class="d-grid gap-2">@csrf
                        <textarea name="comment" rows="2" class="form-control" placeholder="Comment (required if you disagree with any line)"></textarea>
                        <button name="decision" value="certify" class="ins-btn ins-btn-primary"><i class="fa-solid fa-check"></i> Certify this bill</button>
                        <button name="decision" value="dispute" class="ins-btn os-btn-danger">I don't agree - review with me</button>
                    </form>
                </x-ins.panel>
            @elseif($b->status === 'disputed')
                <div class="alert alert-warning mb-0">You asked us to review: “{{ $b->client_comment }}”. Our project manager will revise the bill.</div>
            @else
                <div class="alert alert-success mb-0"><i class="fa-solid fa-stamp"></i> Certified {{ $b->certified_at?->timezone('Asia/Kolkata')->format('d M Y') }}.
                    @if($inv) Tax invoice {{ $inv->invoice_no }} · due now {{ inr($inv->balanceDue()) }}{{ $inv->due_date ? ' by ' . $inv->due_date->format('d M Y') : '' }}.@endif</div>
            @endif
        </div>
    </div>
</x-ins.page>
@endsection
