@extends('layouts.admin')
@section('title', $m->movement_no)

@section('content')
@php $fmt = fn ($n) => rtrim(rtrim(number_format((float) $n, 3), '0'), '.'); @endphp
<x-ins.page :title="$m->movement_no . ' · ' . \App\Models\MaterialMovement::TYPES[$m->type]" eyebrow="Stock movements" :printable="true"
            :subtitle="$m->movement_date->format('d M Y') . ' · by ' . ($m->creator?->name ?? '—') . ($m->project ? ' · ' . $m->project->name : '')">
    <x-slot:actions>
        <a href="{{ route('admin.stock.movements') }}" class="ins-btn"><i class="fa-solid fa-arrow-left"></i> Movements</a>
        @if($m->project)<a href="{{ route('admin.stock.project', $m->project) }}" class="ins-btn">Project material</a>@endif
    </x-slot:actions>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif

    <div class="ins-grid ins-g-main" style="align-items:start">
        <x-ins.panel title="Items" :flush="true">
            <div class="ins-table-wrap">
                <table class="ins-table">
                    <thead><tr><th>Item</th><th class="text-end">Qty</th><th class="text-end">Rate</th><th class="text-end">Value</th><th>Note</th></tr></thead>
                    <tbody>
                    @foreach($m->items as $it)
                        <tr><td><a href="{{ route('admin.stock.ledger', $it->inventory_item_id) }}">{{ $it->item?->name }}</a></td>
                            <td class="text-end fw-semibold">{{ $fmt($it->quantity) }} {{ $it->item?->unit?->short_name }}</td>
                            <td class="text-end">{{ inr($it->rate) }}</td><td class="text-end">{{ inr($it->value) }}</td><td class="os-muted">{{ $it->note }}</td></tr>
                    @endforeach
                    </tbody>
                    <tfoot><tr class="fw-semibold"><td colspan="3" class="text-end">Total</td><td class="text-end">{{ inr($m->total_value) }}</td><td></td></tr></tfoot>
                </table>
            </div>
        </x-ins.panel>
        <x-ins.panel title="Details">
            <dl class="os-kv">
                <dt>Type</dt><dd>{{ \App\Models\MaterialMovement::TYPES[$m->type] }}</dd>
                <dt>From</dt><dd>{{ $m->fromWarehouse?->name ?? '—' }}</dd>
                <dt>To</dt><dd>{{ $m->toWarehouse?->name ?? ($m->type === 'issue' ? 'Consumed at site' : '—') }}</dd>
                <dt>Project</dt><dd>{{ $m->project?->name ?? '—' }}</dd>
                <dt>WBS</dt><dd>{{ $m->wbs ? $m->wbs->code . ' · ' . $m->wbs->name : '—' }}</dd>
                <dt>Cost code</dt><dd>{{ $m->costCode?->label() ?? '—' }}</dd>
                @if($m->received_by)<dt>Received by</dt><dd>{{ $m->received_by }}</dd>@endif
                <dt>{{ in_array($m->type, ['wastage', 'adjustment']) ? 'Reason' : 'Purpose' }}</dt><dd>{{ $m->purpose ?: '—' }}</dd>
                @if($m->indent)<dt>Indent</dt><dd><a href="{{ route('admin.indents.show', $m->indent) }}">{{ $m->indent->indent_no }}</a></dd>@endif
            </dl>
        </x-ins.panel>
    </div>
</x-ins.page>
@endsection
