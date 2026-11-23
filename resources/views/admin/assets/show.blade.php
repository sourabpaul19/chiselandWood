@extends('layouts.admin')
@section('title', $a->asset_code)

@section('content')
@php $u = auth()->user(); $cat = config('assets.categories.' . $a->category); $live = $a->status !== 'disposed'; @endphp
<x-ins.page :title="$a->asset_code . ' · ' . $a->name" :eyebrow="$cat['label'] ?? $a->category" :printable="true"
            :subtitle="($a->make_model ? $a->make_model . ' · ' : '') . ($a->serial_no ? 'SN ' . $a->serial_no . ' · ' : '') . 'bought ' . $a->purchase_date->format('d M Y') . ($a->supplier ? ' from ' . $a->supplier : '')">
    <x-slot:actions>
        <span class="os-pill is-{{ \App\Models\Asset::TONES[$a->status] }}">{{ \App\Models\Asset::STATUSES[$a->status] }}</span>
        <a href="{{ route('admin.assets.index') }}" class="ins-btn">Register</a>
    </x-slot:actions>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Cost" :value="inr($a->cost)" icon="fa-tags" tone="hero"><span>{{ $a->invoice_ref ? 'invoice ' . $a->invoice_ref : '' }}</span></x-ins.kpi>
        <x-ins.kpi label="Book value" :value="$live ? inr($a->bookValue()) : '—'" icon="fa-scale-balanced" tone="info"><span>{{ (float) $a->depreciation_rate }}% WDV · {{ inr($a->depreciation_to_date) }} depreciated since {{ $a->opening_date->format('M Y') }}</span></x-ins.kpi>
        <x-ins.kpi label="Where · with" :value="$a->location()" icon="fa-location-dot"><span>{{ $a->custodian?->name() ?? 'no custodian' }}</span></x-ins.kpi>
        <x-ins.kpi label="Next maintenance" :value="$a->next_maintenance_on?->format('d M Y') ?? '—'" icon="fa-wrench" :tone="$a->maintenanceDue() ? 'warn' : 'pos'"><span>{{ $a->maintenance_interval_days ? 'every ' . $a->maintenance_interval_days . ' days' : 'not scheduled' }}{{ $a->warranty_until ? ' · warranty ' . ($a->inWarranty() ? 'till ' : 'ended ') . $a->warranty_until->format('d M Y') : '' }}</span></x-ins.kpi>
    </div>

    <div class="ins-grid ins-g-main" style="align-items:start">
        <x-ins.panel title="History" :flush="true">
            <table class="ins-table"><tbody>
            @forelse($a->events as $e)
                <tr><td class="text-nowrap">{{ $e->event_date->format('d M Y') }}</td><td><span class="os-pill is-{{ ['transfer' => 'info', 'maintenance' => 'pos', 'repair' => 'warn', 'depreciation' => 'muted', 'disposal' => 'neg', 'note' => 'muted'][$e->type] }}">{{ \App\Models\AssetEvent::TYPES[$e->type] }}</span></td>
                    <td>{{ $e->summary }}{{ $e->vendor ? ' · ' . $e->vendor : '' }}<div class="os-muted" style="font-size:11px">{{ $e->user?->name }}</div></td><td class="text-end">{{ (float) $e->cost ? inr($e->cost) : '' }}</td></tr>
            @empty
                <tr><td><div class="ins-empty">Nothing logged yet.</div></td></tr>
            @endforelse
            </tbody></table>
        </x-ins.panel>
        @if($live)
        <div style="display:grid;gap:12px">
            @if($u->hasPermission('assets.edit'))
                <x-ins.panel title="Move / hand over">
                    <form method="POST" action="{{ route('admin.assets.move', $a) }}" class="d-grid gap-2">@csrf
                        <select name="warehouse_id" class="form-select form-select-sm"><option value="">Store…</option>@foreach($form['warehouses'] as $w)<option value="{{ $w->id }}" @selected($a->warehouse_id === $w->id)>{{ $w->name }}</option>@endforeach</select>
                        <select name="project_id" class="form-select form-select-sm"><option value="">or site…</option>@foreach($form['projects'] as $p)<option value="{{ $p->id }}" @selected($a->project_id === $p->id)>{{ $p->name }}</option>@endforeach</select>
                        <select name="custodian_staff_id" class="form-select form-select-sm"><option value="">Custodian…</option>@foreach($form['staff'] as $s)<option value="{{ $s->id }}" @selected($a->custodian_staff_id === $s->id)>{{ $s->name() }}</option>@endforeach</select>
                        <div class="d-flex gap-2"><input type="date" name="event_date" class="form-control form-control-sm" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}"><input name="note" class="form-control form-control-sm" placeholder="Note"></div>
                        <button class="ins-btn">Move</button></form>
                </x-ins.panel>
                <x-ins.panel title="Log maintenance / repair">
                    <form method="POST" action="{{ route('admin.assets.log', $a) }}" class="d-grid gap-2">@csrf
                        <div class="d-flex gap-2"><select name="type" class="form-select form-select-sm"><option value="maintenance">Maintenance</option><option value="repair">Repair</option><option value="note">Note</option></select>
                            <input type="date" name="event_date" class="form-control form-control-sm" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}"></div>
                        <input name="summary" class="form-control form-control-sm" required placeholder="What was done">
                        <div class="d-flex gap-2"><input type="number" step="0.01" min="0" name="cost" class="form-control form-control-sm" placeholder="Cost ₹"><input name="vendor" class="form-control form-control-sm" placeholder="By (vendor)"></div>
                        <label class="form-check"><input type="checkbox" name="still_under_repair" value="1" class="form-check-input"> Still under repair</label>
                        <button class="ins-btn">Save</button></form>
                </x-ins.panel>
            @endif
            @if($u->hasPermission('assets.approve'))
                <x-ins.panel title="Sell or scrap">
                    <form method="POST" action="{{ route('admin.assets.dispose', $a) }}" class="d-grid gap-2" onsubmit="return confirm('Take {{ $a->asset_code }} off the books?')">@csrf
                        <div class="d-flex gap-2"><input type="date" name="disposed_on" class="form-control form-control-sm" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}">
                            <input type="number" step="0.01" min="0" name="disposal_value" class="form-control form-control-sm" placeholder="Sale value (0 = scrap)" value="0"></div>
                        <select name="bank_account_id" class="form-select form-select-sm">@foreach($form['banks'] as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select>
                        <input name="disposal_note" class="form-control form-control-sm" required placeholder="Reason / buyer">
                        <button class="ins-btn os-btn-danger">Dispose</button></form>
                </x-ins.panel>
            @endif
        </div>
        @else
            <x-ins.panel title="Disposed"><p class="mb-0">{{ $a->disposed_on->format('d M Y') }} · {{ (float) $a->disposal_value ? 'sold for ' . inr($a->disposal_value) : 'scrapped' }} · {{ $a->disposal_note }}</p></x-ins.panel>
        @endif
    </div>
</x-ins.page>
@endsection
