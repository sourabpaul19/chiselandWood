@extends('layouts.admin')
@section('title', 'Warranties & AMC')

@section('content')
@php $u = auth()->user(); @endphp
<x-ins.page title="Warranties & AMC" eyebrow="Service desk" :printable="true" subtitle="Workmanship warranty on every completed project (from handover, for the contract's warranty months) and paid annual maintenance contracts.">
    <x-slot:actions><a href="{{ route('admin.service.index') }}" class="ins-btn">Service desk</a></x-slot:actions>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    <div class="ins-grid ins-g-main" style="align-items:start">
        <x-ins.panel title="Warranty register" :flush="true">
            <table class="ins-table"><thead><tr><th>Client · project</th><th>From</th><th>Until</th><th>Status</th></tr></thead><tbody>
            @forelse($warranties as $w)
                <tr><td><b>{{ $w->client?->user?->name }}</b><div class="os-muted">{{ $w->project?->name ?? $w->title }}</div></td><td>{{ $w->starts_on->format('d M Y') }}</td><td>{{ $w->ends_on->format('d M Y') }}</td>
                    <td><span class="os-pill is-{{ $w->isActive() ? ($w->ends_on->lte(today()->addDays(60)) ? 'warn' : 'pos') : 'muted' }}">{{ $w->isActive() ? ($w->ends_on->lte(today()->addDays(60)) ? 'ends soon - offer AMC' : 'active') : 'ended' }}</span></td></tr>
            @empty<tr><td colspan="4"><div class="ins-empty">No completed projects yet.</div></td></tr>@endforelse
            </tbody></table>
        </x-ins.panel>
        @if($u->hasPermission('service.create'))
            <x-ins.panel title="New AMC">
                <form method="POST" action="{{ route('admin.service.amc.store') }}" class="d-grid gap-2">@csrf
                    <select name="client_id" class="form-select">@foreach($clients as $c)<option value="{{ $c->id }}">{{ $c->user?->name }}</option>@endforeach</select>
                    <select name="project_id" class="form-select"><option value="">All their work</option>@foreach($projects as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select>
                    <div class="d-flex gap-2"><input type="date" name="starts_on" class="form-control" value="{{ today()->toDateString() }}"><input type="date" name="ends_on" class="form-control" value="{{ today()->addYear()->subDay()->toDateString() }}"></div>
                    <div class="d-flex gap-2"><input type="number" min="0" name="value" class="form-control" placeholder="Annual value ₹"><input type="number" min="0" max="24" name="visits_included" class="form-control" value="2" title="Preventive visits"></div>
                    <textarea name="scope" rows="2" class="form-control" placeholder="Scope - e.g. hardware adjustment, polish touch-up, electrical check"></textarea>
                    <button class="ins-btn ins-btn-primary">Create AMC</button>
                </form>
            </x-ins.panel>
        @endif
    </div>
    <x-ins.panel title="AMC contracts" :flush="true">
        <table class="ins-table"><thead><tr><th>AMC</th><th>Client · project</th><th>Period</th><th class="text-end">Value</th><th class="text-end">Visits used</th><th>Status</th></tr></thead><tbody>
        @forelse($amcs as $a)
            <tr><td class="fw-semibold">{{ $a->amc_no }}</td><td>{{ $a->client?->user?->name }}<div class="os-muted">{{ $a->project?->name ?? 'all work' }}</div></td>
                <td>{{ $a->starts_on->format('d M Y') }} - {{ $a->ends_on->format('d M Y') }}</td><td class="text-end">{{ inr($a->value) }}</td>
                <td class="text-end">{{ $a->visitsUsed() }} / {{ $a->visits_included }}</td><td><span class="os-pill is-{{ $a->isActive() ? 'pos' : 'muted' }}">{{ $a->isActive() ? 'active' : $a->status }}</span></td></tr>
        @empty<tr><td colspan="6"><div class="ins-empty">No AMC contracts yet.</div></td></tr>@endforelse
        </tbody></table>
    </x-ins.panel>
</x-ins.page>
@endsection
