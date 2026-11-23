@extends('layouts.admin')
@section('title', 'Walk-ins')

@section('content')
@php
    $u = auth()->user();
    $stages = \App\Models\WalkIn::STAGES;
    $sources = \App\Models\WalkIn::SOURCES;
    $tone = ['visited' => 'muted', 'requirement' => 'info', 'selection' => 'info', 'quotation' => 'warn', 'order' => 'pos', 'payment' => 'pos', 'delivery' => 'pos', 'installation' => 'pos', 'feedback' => 'pos', 'lost' => 'neg'];
@endphp
<x-ins.page title="Walk-ins" eyebrow="Experience centre" export="walkin-table"
            subtitle="Every visitor from the door to feedback: what they want, who is looking after them and the next follow-up.">
    <x-slot:actions>
        <a href="{{ route('admin.retail.index') }}" class="ins-btn"><i class="fa-solid fa-chart-simple"></i> Dashboard</a>
        @if($u->hasPermission('retail.create'))<button class="ins-btn ins-btn-primary" data-bs-toggle="modal" data-bs-target="#walkModal" id="newWalkBtn"><i class="fa-solid fa-plus"></i> Walk-in</button>@endif
    </x-slot:actions>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    <div class="d-flex flex-wrap gap-1 mb-3">
        <a href="{{ route('admin.retail.walk-ins') }}" class="os-pill {{ request('stage') ? '' : 'is-brand' }}">Open</a>
        @foreach($stages as $k => $l)<a href="{{ route('admin.retail.walk-ins', ['stage' => $k]) }}" class="os-pill {{ request('stage') === $k ? 'is-brand' : '' }}">{{ $l }} · {{ $counts[$k] ?? 0 }}</a>@endforeach
    </div>

    <x-ins.panel :flush="true">
        <div class="ins-table-wrap">
            <table class="ins-table" id="walkin-table">
                <thead><tr><th>Visitor</th><th>Looking for</th><th>Source</th><th>With</th><th>Stage</th><th>Follow-up</th><th></th></tr></thead>
                <tbody>
                @forelse($walkIns as $w)
                    <tr>
                        <td><b>{{ $w->name }}</b> <span class="os-muted">{{ $w->visit_no }}</span><div class="os-muted">{{ $w->visit_date->format('d M') }} · {{ $w->phone }}{{ $w->city ? ' · ' . $w->city : '' }}</div></td>
                        <td style="max-width:280px">{{ \Illuminate\Support\Str::limit($w->requirement, 90) ?: '—' }}<div class="os-muted">{{ implode(', ', $w->categories ?? []) }}{{ $w->budget ? ' · budget ' . inr_short($w->budget) : '' }}</div></td>
                        <td>{{ $sources[$w->source] ?? $w->source }}<div class="os-muted">{{ $w->partner?->label() ?? $w->referral_name }}</div></td>
                        <td>{{ $w->salesperson?->name ?? '—' }}</td>
                        <td><span class="os-pill is-{{ $tone[$w->stage] }}">{{ $stages[$w->stage] }}</span>
                            @if($w->order)<div><a href="{{ route('admin.retail.orders.show', $w->order) }}" class="os-muted">{{ $w->order->order_no }} · {{ inr_short($w->order->grand_total) }}</a></div>@endif
                            @if($w->stage === 'lost')<div class="os-muted">{{ $w->lost_reason }}</div>@endif
                            @if($w->feedback_rating)<div class="ins-warn">{{ str_repeat('★', $w->feedback_rating) }}</div>@endif</td>
                        <td class="text-nowrap {{ $w->next_follow_up && $w->next_follow_up->isPast() && !$w->next_follow_up->isToday() ? 'ins-neg fw-semibold' : '' }}">{{ $w->next_follow_up?->format('d M') ?? '—' }}</td>
                        <td class="text-end text-nowrap">
                            @if($u->hasPermission('retail.edit') && !in_array($w->stage, ['lost', 'feedback'], true))
                                @if(!$w->retail_order_id)<a href="{{ route('admin.retail.pos', ['walk_in' => $w->id]) }}" class="ins-btn ins-btn-sm">Quote / sell</a>@endif
                                <button class="ins-btn ins-btn-sm" data-bs-toggle="modal" data-bs-target="#upd{{ $w->id }}">Update</button>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7"><div class="ins-empty">No walk-ins here.</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </x-ins.panel>
</x-ins.page>

@foreach($walkIns as $w)
    @if($u->hasPermission('retail.edit') && !in_array($w->stage, ['lost', 'feedback'], true))
    <div class="modal fade" id="upd{{ $w->id }}" tabindex="-1" aria-hidden="true"><div class="modal-dialog">
        <form method="POST" action="{{ route('admin.retail.walk-ins.update', $w) }}" class="modal-content">@csrf
            <div class="modal-header"><h5 class="modal-title">{{ $w->visit_no }} · {{ $w->name }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body d-grid gap-2">
                <div><label class="form-label">Stage</label><select name="stage" class="form-select">@foreach($stages as $k => $l)<option value="{{ $k }}" @selected($w->stage === $k)>{{ $l }}</option>@endforeach</select></div>
                <div><label class="form-label">If lost, why</label><input name="lost_reason" class="form-control" placeholder="e.g. price, bought elsewhere, delivery time"></div>
                <div><label class="form-label">Requirement</label><textarea name="requirement" class="form-control" rows="2">{{ $w->requirement }}</textarea></div>
                <div><label class="form-label">Next follow-up</label><input type="date" name="next_follow_up" class="form-control" value="{{ $w->next_follow_up?->toDateString() }}"></div>
                @if($w->converted())
                    <div class="row g-2"><div class="col-4"><label class="form-label">Feedback</label><select name="feedback_rating" class="form-select"><option value="">—</option>@for($i = 5; $i >= 1; $i--)<option value="{{ $i }}">{{ $i }} ★</option>@endfor</select></div>
                        <div class="col-8"><label class="form-label">Comment</label><input name="feedback_comment" class="form-control"></div></div>
                @endif
            </div>
            <div class="modal-footer"><button type="button" class="ins-btn" data-bs-dismiss="modal">Cancel</button><button class="ins-btn ins-btn-primary">Save</button></div>
        </form></div></div>
    @endif
@endforeach

@if($u->hasPermission('retail.create'))
<div class="modal fade" id="walkModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-lg">
    <form method="POST" action="{{ route('admin.retail.walk-ins.store') }}" class="modal-content">@csrf
        <div class="modal-header"><h5 class="modal-title">New walk-in</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body"><div class="row g-2">
            <div class="col-md-5"><label class="form-label">Name *</label><input name="name" class="form-control" required value="{{ old('name') }}"></div>
            <div class="col-md-4"><label class="form-label">Phone</label><input name="phone" class="form-control" value="{{ old('phone') }}"></div>
            <div class="col-md-3"><label class="form-label">Visited on *</label><input type="date" name="visit_date" class="form-control" required value="{{ old('visit_date', today()->toDateString()) }}" max="{{ today()->toDateString() }}"></div>
            <div class="col-md-5"><label class="form-label">Email</label><input type="email" name="email" class="form-control" value="{{ old('email') }}"></div>
            <div class="col-md-4"><label class="form-label">City / area</label><input name="city" class="form-control" value="{{ old('city') }}"></div>
            <div class="col-md-3"><label class="form-label">Budget (₹)</label><input type="number" min="0" name="budget" class="form-control" value="{{ old('budget') }}"></div>
            <div class="col-md-4"><label class="form-label">How they found us *</label><select name="source" class="form-select">@foreach($sources as $k => $l)<option value="{{ $k }}" @selected(old('source') === $k)>{{ $l }}</option>@endforeach</select></div>
            <div class="col-md-4"><label class="form-label">Referred by (partner)</label><select name="partner_id" class="form-select"><option value="">—</option>@foreach($partners as $p)<option value="{{ $p->id }}">{{ $p->label() }}</option>@endforeach</select></div>
            <div class="col-md-4"><label class="form-label">or referrer name</label><input name="referral_name" class="form-control" value="{{ old('referral_name') }}"></div>
            <div class="col-md-6"><label class="form-label">Interested in</label><select name="categories[]" class="form-select" multiple size="4">@foreach($categories as $c)<option value="{{ $c }}">{{ $c }}</option>@endforeach</select></div>
            <div class="col-md-6"><label class="form-label">Requirement</label><textarea name="requirement" class="form-control" rows="4" placeholder="e.g. 3-seater teak sofa + coffee table for a 2BHK, delivery in 3 weeks">{{ old('requirement') }}</textarea></div>
            <div class="col-md-6"><label class="form-label">Salesperson</label><select name="salesperson_id" class="form-select">@foreach($sales as $s)<option value="{{ $s->id }}" @selected($s->id === $u->id)>{{ $s->name }}</option>@endforeach</select></div>
            <div class="col-md-6"><label class="form-label">Next follow-up</label><input type="date" name="next_follow_up" class="form-control" value="{{ old('next_follow_up', today()->addDays(2)->toDateString()) }}"></div>
        </div></div>
        <div class="modal-footer"><button type="button" class="ins-btn" data-bs-dismiss="modal">Cancel</button><button class="ins-btn ins-btn-primary">Add walk-in</button></div>
    </form></div></div>
@push('scripts')
<script>document.addEventListener('DOMContentLoaded', () => { if (location.hash === '#new' || {{ $errors->any() ? 'true' : 'false' }}) document.getElementById('newWalkBtn')?.click(); });</script>
@endpush
@endif
@endsection
