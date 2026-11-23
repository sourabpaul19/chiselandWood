@extends('layouts.admin')
@section('title', 'Good morning')

@section('content')
@php
    $h = (int) now()->timezone('Asia/Kolkata')->format('G');
    $greet = $h < 12 ? 'Good morning' : ($h < 17 ? 'Good afternoon' : 'Good evening');
    $cr = fn ($v) => abs($v) >= 10000000 ? '₹' . number_format($v / 10000000, 2) . ' Cr' : (abs($v) >= 100000 ? '₹' . number_format($v / 100000, 1) . ' L' : inr($v));
    $red = $projects->where('rag', 'red');
    $amber = $projects->where('rag', 'amber');
    $sev = [3 => 'neg', 2 => 'warn', 1 => 'info'];
@endphp
<x-ins.page :title="$greet . ', ' . \Illuminate\Support\Str::before(auth()->user()->name, ' ')" :eyebrow="now()->timezone('Asia/Kolkata')->format('l, d F Y')" :printable="true"
            subtitle="Where the business stands this morning, and what needs your decision today.">
    <x-slot:actions>
        <a href="{{ route('admin.control-tower.index') }}" class="ins-btn"><i class="fa-solid fa-tower-observation"></i> Control tower</a>
        <a href="{{ route('admin.dashboard', ['classic' => 1]) }}" class="ins-btn">Classic dashboard</a>
    </x-slot:actions>

    <div class="mrn-grid">
        <a href="{{ route('admin.financials.profit-loss') }}" class="mrn-tile is-hero"><span>Revenue this year</span><b>{{ $cr($b['revenue']) }}</b><em>gross profit {{ $cr($b['gross_profit']) }}</em></a>
        <a href="{{ route('admin.control-tower.index') }}#business" class="mrn-tile"><span>Order book</span><b>{{ $cr($b['order_book']) }}</b><em>contracted, not yet billed</em></a>
        <a href="{{ route('admin.leads.index') }}" class="mrn-tile"><span>Pipeline</span><b>{{ $cr($b['pipeline']) }}</b><em>weighted · {{ $b['pipeline_count'] }} open leads</em></a>
        <a href="{{ route('admin.collections.index') }}" class="mrn-tile"><span>Receivable</span><b>{{ $cr($cash['receivable']) }}</b><em class="{{ $cash['overdue'] ? 'ins-neg' : '' }}">{{ $cr($cash['overdue']) }} overdue</em></a>
        <a href="{{ route('admin.control-tower.index') }}#cash" class="mrn-tile"><span>Payable</span><b>{{ $cr($cash['payable']) }}</b><em>+ {{ $cr($cash['statutory']) }} taxes & dues</em></a>
        <a href="{{ route('admin.cash-flow.index') }}" class="mrn-tile"><span>Cash</span><b class="{{ $cash['bank'] < 0 ? 'ins-neg' : '' }}">{{ $cr($cash['bank']) }}</b><em>bank + cash today</em></a>
        <a href="{{ route('admin.project-pl.index') }}" class="mrn-tile"><span>Project margin</span><b class="{{ $margin !== null && $margin < 10 ? 'ins-warn' : '' }}">{{ $margin !== null ? $margin . '%' : '—' }}</b><em>forecast, live projects</em></a>
        <a href="#projects" class="mrn-tile {{ $red->count() ? 'is-alert' : '' }}"><span>Red projects</span><b>{{ $red->count() }}</b><em>{{ $amber->count() }} amber · {{ $projects->where('rag', 'green')->count() }} green</em></a>
    </div>

    <div class="ins-grid ins-g-main" style="align-items:start">
        <x-ins.panel title="Critical alerts" :sub="$alerts->count() ? $alerts->count() . ' things need attention' : 'Nothing critical'">
            @forelse($alerts->take(8) as $i => $a)
                <a href="{{ $a->url }}" class="mrn-alert text-reset text-decoration-none">
                    <span class="mrn-n is-{{ $sev[$a->severity] }}">{{ $i + 1 }}</span>
                    <div><div>{{ $a->text }}</div><div class="os-muted" style="font-size:11.5px">{{ $a->area }}</div></div>
                    <i class="fa-solid fa-chevron-right os-muted ms-auto"></i>
                </a>
            @empty
                <div class="ins-empty">All clear.</div>
            @endforelse
        </x-ins.panel>
        <div style="display:grid;gap:12px">
            <x-ins.panel title="Waiting for you">
                @php $tot = array_sum($approvals); @endphp
                <div class="d-flex align-items-baseline gap-2 mb-2"><b style="font-size:30px">{{ $tot }}</b><span class="os-muted">approvals</span></div>
                @foreach($approvals as $k => $n)<div class="d-flex justify-content-between py-1" style="border-top:1px solid var(--ins-line)"><span>{{ $k }}</span><b>{{ $n }}</b></div>@endforeach
                @if($tot)<a href="{{ route('admin.approvals.index') }}" class="ins-btn w-100 mt-2">Open approvals</a>@endif
            </x-ins.panel>
            <x-ins.panel title="Collections due today">
                <div class="d-flex align-items-baseline gap-2"><b style="font-size:26px">{{ $cr($cash['due_today']) }}</b><span class="os-muted">{{ $cash['due_today_count'] }} invoices due or overdue</span></div>
                @foreach($cash['open']->filter(fn ($r) => $r->due_date->lte(today()))->sortByDesc('due')->take(4) as $r)
                    <div class="d-flex justify-content-between py-1" style="border-top:1px solid var(--ins-line);font-size:13px"><span>{{ $r->client }}</span><span>{{ inr_short($r->due) }} <span class="os-muted">{{ $r->days }}d</span></span></div>
                @endforeach
                <a href="{{ route('admin.collections.index') }}" class="ins-btn w-100 mt-2">Collections desk</a>
            </x-ins.panel>
        </div>
    </div>

    <x-ins.panel title="Projects needing attention" id="projects" :flush="true">
        <table class="ins-table">
            <thead><tr><th>Project</th><th>Status</th><th>Why</th><th class="text-end">Progress</th><th class="text-end">Forecast margin</th><th class="text-end">Receivable</th></tr></thead>
            <tbody>
            @forelse($projects->whereIn('rag', ['red', 'amber']) as $p)
                <tr><td><a href="{{ route('admin.project-pl.show', $p->project) }}" class="fw-semibold">{{ $p->project->name }}</a><div class="os-muted">{{ $p->project->projectManager?->name ?? 'no PM' }}</div></td>
                    <td><span class="os-pill is-{{ $p->rag === 'red' ? 'neg' : 'warn' }}">{{ ucfirst($p->rag) }}</span></td>
                    <td style="font-size:12.5px">{{ implode(' · ', $p->why) }}</td>
                    <td class="text-end">{{ $p->progress }}%{{ $p->planned !== null ? ' / ' . $p->planned . '%' : '' }}</td>
                    <td class="text-end {{ $p->margin !== null && $p->margin < $p->expected ? 'ins-neg' : '' }}">{{ $p->margin !== null ? $p->margin . '%' : '—' }}</td>
                    <td class="text-end">{{ $p->receivable ? inr_short($p->receivable) : '—' }}</td></tr>
            @empty
                <tr><td colspan="6"><div class="ins-empty">Every live project is green.</div></td></tr>
            @endforelse
            </tbody>
        </table>
    </x-ins.panel>
</x-ins.page>
@endsection

@push('styles')
<style>
.mrn-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 12px; margin-bottom: 14px; }
.mrn-tile { display: flex; flex-direction: column; gap: 2px; padding: 16px 18px; border-radius: 14px; background: var(--ins-surface, #fff); border: 1px solid var(--ins-line); color: inherit; text-decoration: none; transition: transform .1s; }
.mrn-tile:hover { transform: translateY(-1px); color: inherit; }
.mrn-tile span { font-size: 11.5px; letter-spacing: .06em; text-transform: uppercase; color: var(--ins-muted); }
.mrn-tile b { font-size: 26px; line-height: 1.2; }
.mrn-tile em { font-style: normal; font-size: 12px; color: var(--ins-muted); }
.mrn-tile.is-hero { background: linear-gradient(135deg, #7a3f1d, #a8592a); color: #fff; border: 0; }
.mrn-tile.is-hero span, .mrn-tile.is-hero em { color: rgba(255,255,255,.8); }
.mrn-tile.is-alert { border-color: var(--ins-neg); box-shadow: inset 0 0 0 1px var(--ins-neg); }
.mrn-tile.is-alert b { color: var(--ins-neg); }
.mrn-alert { display: flex; gap: 12px; align-items: center; padding: 10px 4px; border-top: 1px solid var(--ins-line); }
.mrn-alert:first-child { border-top: 0; }
.mrn-alert:hover { background: var(--ins-canvas); }
.mrn-n { flex: none; width: 26px; height: 26px; border-radius: 50%; display: grid; place-items: center; font-weight: 700; font-size: 12px; color: #fff; }
.mrn-n.is-neg { background: var(--ins-neg); } .mrn-n.is-warn { background: var(--ins-warn); } .mrn-n.is-info { background: var(--ins-info); }
@media (max-width: 900px) { .mrn-grid { grid-template-columns: repeat(2, 1fr); } .mrn-tile b { font-size: 21px; } }
</style>
@endpush
