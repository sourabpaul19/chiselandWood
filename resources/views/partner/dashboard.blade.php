@extends('layouts.portal')
@section('title', 'Dashboard · ' . setting('company_name'))

@section('content')
@php
    $dealer = $p->type === 'dealer';
    $S = \App\Models\RetailOrder::STATUSES; $T = \App\Models\RetailOrder::TONES;
    $RS = \App\Models\PartnerRequest::STATUSES; $RT = \App\Models\PartnerRequest::TONES; $RTY = \App\Models\PartnerRequest::TYPES;
    $first = \Illuminate\Support\Str::of(auth()->user()->name)->before(' ');
@endphp
<x-ins.page :title="'Welcome, ' . $first" :eyebrow="$p->label()" :printable="false"
            :subtitle="$dealer ? 'Your prices, credit, orders and dispatches.' : 'Products, specs, your BOQs and the commission you have earned.'">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($overdue->isNotEmpty())
        <div class="ins-note is-warn"><i class="fa-solid fa-clock"></i><div><strong>{{ inr($overdue->sum(fn ($o) => $o->balance())) }} is past due</strong> on {{ $overdue->count() }} {{ \Illuminate\Support\Str::plural('invoice', $overdue->count()) }}. Please arrange payment so new orders can be confirmed.</div></div>
    @endif

    <div class="ins-grid ins-g-4">
        @if($dealer)
            <x-ins.kpi label="Credit available" :value="inr_short($available)" icon="fa-wallet" tone="hero"><span>of {{ inr_short($p->credit_limit) }} · {{ $p->credit_days }} days</span></x-ins.kpi>
            <x-ins.kpi label="Outstanding" :value="inr_short($outstanding)" icon="fa-file-invoice" :tone="$overdue->isNotEmpty() ? 'neg' : 'info'"><span>{{ $overdue->isNotEmpty() ? 'part overdue' : 'nothing overdue' }}</span></x-ins.kpi>
            <x-ins.kpi label="Your discount" :value="(float) $p->discount_pct . '%'" icon="fa-tags" tone="pos" :href="route('partner.catalogue')"><span>off MRP on every product</span></x-ins.kpi>
            <x-ins.kpi label="In your cart" :value="$listCount" icon="fa-cart-shopping" tone="warn" :href="route('partner.list')"><span>products</span></x-ins.kpi>
        @else
            <x-ins.kpi label="Commission due" :value="inr_short($due)" icon="fa-hand-holding-dollar" tone="hero"><span>{{ (float) $p->commission_pct }}% on referred sales</span></x-ins.kpi>
            <x-ins.kpi label="Earned to date" :value="inr_short($earned)" icon="fa-coins" tone="pos"><span>{{ inr_short($payouts->sum('amount')) }} paid recently</span></x-ins.kpi>
            <x-ins.kpi label="Referred sales" :value="$orders->whereIn('status', \App\Models\RetailOrder::INVOICED)->count()" icon="fa-handshake" tone="info" :href="route('partner.requests')"><span>{{ inr_short($orders->whereIn('status', \App\Models\RetailOrder::INVOICED)->sum('taxable_amount')) }} before GST</span></x-ins.kpi>
            <x-ins.kpi label="BOQ / saved" :value="$listCount" icon="fa-list-check" tone="warn" :href="route('partner.list')"><span>products</span></x-ins.kpi>
        @endif
    </div>

    @foreach($schemes as $s)
        <x-ins.panel :title="$s['s']->name" :sub="$s['s']->starts_on->format('d M') . ' - ' . $s['s']->ends_on->format('d M Y') . ' · reach ' . inr_short($s['s']->target_value) . ' for a ' . (float) $s['s']->bonus_pct . '% bonus'">
            <div class="d-flex justify-content-between small mb-1"><span>{{ inr($s['achieved']) }} {{ $dealer ? 'bought' : 'referred' }}</span><b>{{ $s['pct'] }}%</b></div>
            <div style="background:var(--ins-line);border-radius:6px;height:12px"><div style="width:{{ $s['pct'] }}%;height:12px;border-radius:6px;background:{{ $s['pct'] >= 100 ? 'var(--ins-pos,#2f7d4f)' : 'var(--ins-brand,#8a5a3b)' }}"></div></div>
            <div class="os-muted small mt-1">{{ $s['pct'] >= 100 ? 'Target reached - the bonus will be credited after the scheme closes.' : inr($s['s']->target_value - $s['achieved']) . ' to go.' }} {{ $s['s']->description }}</div>
        </x-ins.panel>
    @endforeach

    <div class="ins-grid ins-g-main" style="align-items:start">
        <x-ins.panel :title="$dealer ? 'Your orders' : 'Sales you referred'" :link="$dealer ? route('partner.orders') : route('partner.requests')" :flush="true">
            <table class="ins-table"><tbody>
            @forelse($orders->take(8) as $o)
                <tr><td><b>{{ $o->order_no }}</b> <span class="os-muted">{{ $o->order_date->format('d M') }}</span><div class="os-muted">{{ $dealer ? $o->items()->count() . ' products' : $o->customer_name }}</div></td>
                    <td class="text-end">{{ inr($dealer ? $o->grand_total : $o->taxable_amount) }}@if(!$dealer && $o->commission_amount > 0)<div class="os-muted">commission {{ inr($o->commission_amount) }}</div>@endif</td>
                    <td><span class="os-pill is-{{ $T[$o->status] }}">{{ $S[$o->status] }}</span></td></tr>
            @empty
                <tr><td><div class="ins-empty">{{ $dealer ? 'No orders yet - browse the catalogue to start.' : 'No referred sales yet.' }}</div></td></tr>
            @endforelse
            </tbody></table>
        </x-ins.panel>
        <div class="d-grid gap-3">
            @if(!$dealer)
                <x-ins.panel title="Commission paid" :flush="true">
                    <table class="ins-table"><tbody>
                    @forelse($payouts as $x)<tr><td>{{ $x->payout_date->format('d M Y') }}<div class="os-muted">{{ $x->mode }} {{ $x->reference }}</div></td><td class="text-end fw-semibold">{{ inr($x->amount) }}</td></tr>
                    @empty<tr><td><div class="ins-empty">No payouts yet.</div></td></tr>@endforelse
                    </tbody></table>
                </x-ins.panel>
            @endif
            <x-ins.panel title="Your requests" :link="route('partner.requests')" :flush="true">
                <table class="ins-table"><tbody>
                @forelse($requests as $q)<tr><td><b>{{ $q->request_no }}</b> {{ $RTY[$q->type] }}<div class="os-muted">{{ $q->response ?: $q->project_name }}</div></td><td><span class="os-pill is-{{ $RT[$q->status] }}">{{ $RS[$q->status] }}</span></td></tr>
                @empty<tr><td><div class="ins-empty">Need a quotation, samples or design help? <a href="{{ route('partner.requests') }}">Ask us</a>.</div></td></tr>@endforelse
                </tbody></table>
            </x-ins.panel>
        </div>
    </div>
</x-ins.page>
@endsection
