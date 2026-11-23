@extends('layouts.admin')
@section('title', $t->ticket_no)

@section('content')
@php $u = auth()->user(); $covTone = ['warranty' => 'pos', 'amc' => 'info', 'chargeable' => 'warn']; @endphp
<x-ins.page :title="$t->ticket_no . ' · ' . $t->title" :eyebrow="($t->client?->user?->name ?? '') . ($t->project ? ' · ' . $t->project->name : '')" :printable="true"
            :subtitle="\App\Models\ServiceTicket::CATEGORIES[$t->category] . ' · ' . $t->priority . ' priority · via ' . $t->source . ' · logged ' . $t->created_at->timezone('Asia/Kolkata')->format('d M, h:i A')">
    <x-slot:actions>
        <span class="os-pill is-{{ $covTone[$t->coverage] }}">{{ $t->coverage === 'amc' ? 'AMC ' . $t->amc?->amc_no : ($t->coverage === 'warranty' ? 'Warranty till ' . $t->warranty?->ends_on->format('d M Y') : 'Chargeable') }}</span>
        <span class="os-pill is-{{ \App\Models\ServiceTicket::TONES[$t->status] }}">{{ \App\Models\ServiceTicket::STATUSES[$t->status] }}</span>
        <a href="{{ route('admin.service.index') }}" class="ins-btn">Service desk</a>
    </x-slot:actions>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
    @if($t->slaBreached())<div class="alert alert-warning py-2">Response time was {{ $t->sla_due_at->timezone('Asia/Kolkata')->format('d M, h:i A') }} - {{ $t->resolved_at ? 'resolved late' : 'now overdue' }}.</div>@endif

    <div class="ins-grid ins-g-main" style="align-items:start">
        <div style="display:grid;gap:12px">
            <x-ins.panel title="Problem">
                <div style="white-space:pre-line">{{ $t->description }}</div>
                @if($t->photos->isNotEmpty())<div class="d-flex gap-2 mt-2">@foreach($t->photos as $ph)<a href="{{ route('tech.photo', $ph) }}" target="_blank"><img src="{{ route('tech.photo', $ph) }}" style="width:110px;height:80px;object-fit:cover;border-radius:8px" alt="photo"></a>@endforeach</div>@endif
            </x-ins.panel>
            <x-ins.panel title="Visits" :flush="true">
                <table class="ins-table"><tbody>
                @forelse($t->visits as $v)
                    <tr><td class="text-nowrap">{{ $v->visit_date->format('d M') }}</td><td>{{ $v->staff?->name() }} · {{ (float) $v->hours }}h</td><td>{{ $v->notes }}</td>
                        <td><span class="os-pill is-{{ ['resolved' => 'pos', 'in_progress' => 'info', 'revisit' => 'warn'][$v->outcome] }}">{{ str_replace('_', ' ', $v->outcome) }}</span></td></tr>
                @empty<tr><td><div class="ins-empty">No visit yet.</div></td></tr>@endforelse
                </tbody></table>
            </x-ins.panel>
            <x-ins.panel title="Parts & cost" :flush="true">
                <table class="ins-table"><tbody>
                @foreach($t->parts as $p)<tr><td>{{ $p->item?->name }}</td><td class="os-muted">{{ (float) $p->quantity }} from {{ $p->warehouse?->name }}</td><td class="text-end">{{ inr($p->value, 2) }}</td></tr>@endforeach
                <tr><td>Labour</td><td class="os-muted">{{ (float) $t->visits->sum('hours') }} h × {{ inr(\App\Services\ServiceDesk::LABOUR_RATE) }}</td><td class="text-end">{{ inr($t->labour_cost, 2) }}</td></tr>
                </tbody><tfoot><tr><th colspan="2">Cost to us</th><th class="text-end">{{ inr($t->totalCost(), 2) }}</th></tr>
                @if($t->invoice)<tr><th colspan="2">Charged · <a href="{{ route('admin.service-invoices.show', $t->invoice) }}">{{ $t->invoice->invoice_no }}</a></th><th class="text-end">{{ inr($t->charge_amount, 2) }} + GST</th></tr>@endif</tfoot></table>
            </x-ins.panel>
            @if($t->resolution || $t->feedback_rating || $t->feedback_comment)
                <x-ins.panel title="Outcome">
                    @if($t->resolution)<div><b>Resolution:</b> {{ $t->resolution }}</div>@endif
                    @if($t->feedback_rating)<div class="mt-1"><b>Client rating:</b> <span class="ins-warn">{{ str_repeat('★', $t->feedback_rating) }}{{ str_repeat('☆', 5 - $t->feedback_rating) }}</span></div>@endif
                    @if($t->feedback_comment)<div class="os-step-comment mt-1">{{ $t->feedback_comment }}</div>@endif
                </x-ins.panel>
            @endif
        </div>
        <div style="display:grid;gap:12px">
            @if($t->isOpen() && $u->hasPermission('service.edit'))
                <x-ins.panel title="Technician">
                    <form method="POST" action="{{ route('admin.service.assign', $t) }}" class="d-grid gap-2">@csrf
                        <select name="technician_staff_id" class="form-select form-select-sm">@foreach($techs as $s)<option value="{{ $s->id }}" @selected($t->technician_staff_id === $s->id)>{{ $s->name() }} · {{ $s->designation }}</option>@endforeach</select>
                        <input type="date" name="scheduled_for" class="form-control form-control-sm" min="{{ today()->toDateString() }}" value="{{ $t->scheduled_for?->toDateString() }}">
                        <button class="ins-btn">{{ $t->technician ? 'Reassign / reschedule' : 'Assign' }}</button></form>
                </x-ins.panel>
                <x-ins.panel title="Record a visit">@include('service._visit-form', ['action' => route('admin.service.visit', $t)])</x-ins.panel>
            @endif
            @if($t->coverage === 'chargeable' && !$t->invoice && in_array($t->status, ['resolved', 'closed'], true) && $u->hasPermission('service.approve'))
                <x-ins.panel title="Charge the client" sub="Outside warranty / AMC - raises a GST service invoice">
                    <form method="POST" action="{{ route('admin.service.charge', $t) }}" class="d-flex gap-2">@csrf
                        <input type="number" step="0.01" min="1" name="charge_amount" class="form-control" value="{{ round($t->totalCost() * 1.25, -1) }}"><button class="ins-btn ins-btn-primary">Invoice</button></form>
                    <div class="os-muted mt-1" style="font-size:12px">Suggested: cost + 25%.</div>
                </x-ins.panel>
            @endif
            @if($u->hasPermission('service.edit') && ($t->status === 'resolved' || $t->isOpen()))
                <x-ins.panel title="{{ $t->status === 'resolved' ? 'Close without feedback' : 'Cancel request' }}">
                    <form method="POST" action="{{ route('admin.service.close', $t) }}" class="d-flex gap-2">@csrf
                        <input name="note" class="form-control form-control-sm" placeholder="Note"><button name="action" value="{{ $t->status === 'resolved' ? 'close' : 'cancel' }}" class="ins-btn">{{ $t->status === 'resolved' ? 'Close' : 'Cancel' }}</button></form>
                </x-ins.panel>
            @endif
        </div>
    </div>
</x-ins.page>
@endsection
