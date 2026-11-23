@extends('layouts.admin')
@section('title', 'Leave & holidays')

@section('content')
@php $u = auth()->user(); $canDecide = $u->hasPermission('hr.approve'); @endphp
<x-ins.page title="Leave & holidays" eyebrow="HR" :printable="true" subtitle="Leave requests (decided by the reporting manager or HR) and the holiday calendar.">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
    @include('admin.hr._nav', ['active' => 'hr.leave'])

    <nav class="os-tabs">
        @foreach(\App\Models\LeaveRequest::STATUSES as $k => $l)<a href="{{ route('admin.hr.leave', ['status' => $k]) }}" class="{{ request('status', 'pending') === $k ? 'is-on' : '' }}">{{ $l }} <b>{{ $counts[$k] ?? 0 }}</b></a>@endforeach
    </nav>

    <div class="ins-grid ins-g-main" style="align-items:start">
        <x-ins.panel :flush="true">
            <table class="ins-table">
                <thead><tr><th>Employee</th><th>Leave</th><th>Dates</th><th class="text-end">Days</th><th>Reason</th><th></th></tr></thead>
                <tbody>
                @forelse($requests as $l)
                    <tr>
                        <td class="fw-semibold">{{ $l->staff->name() }}<div class="os-muted fw-normal">to {{ $l->staff->manager?->name() ?? 'HR' }}</div></td>
                        <td><span class="os-pill is-{{ $l->type->paid ? 'info' : 'neg' }}">{{ $l->type->code }}</span> {{ $l->type->name }}</td>
                        <td class="text-nowrap">{{ $l->from_date->format('d M') }}{{ $l->from_date->ne($l->to_date) ? ' - ' . $l->to_date->format('d M') : '' }}{{ $l->half_day ? ' (½)' : '' }}</td>
                        <td class="text-end">{{ (float) $l->days }}</td>
                        <td>{{ $l->reason }}@if($l->decision_note)<div class="os-step-comment">{{ $l->decider?->name }}: {{ $l->decision_note }}</div>@endif</td>
                        <td class="text-end">@if($l->status === 'pending' && $canDecide && $l->staff->user_id !== $u->id)
                            <form method="POST" action="{{ route('admin.hr.leave.decide', $l) }}" class="d-flex gap-1">@csrf
                                <input name="note" class="form-control form-control-sm" style="width:120px" placeholder="Note">
                                <button name="decision" value="approved" class="ins-btn ins-btn-primary">Approve</button><button name="decision" value="rejected" class="ins-btn os-btn-danger">Reject</button></form>
                            @else<span class="os-pill is-{{ \App\Models\LeaveRequest::TONES[$l->status] }}">{{ \App\Models\LeaveRequest::STATUSES[$l->status] }}</span>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="6"><div class="ins-empty">No requests here.</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </x-ins.panel>
        <div style="display:grid;gap:12px">
            @if($u->hasPermission('hr.create'))
                <x-ins.panel title="Record leave for someone">
                    <form method="POST" action="{{ route('admin.hr.leave.store') }}" class="d-grid gap-2">@csrf
                        <select name="staff_id" class="form-select">@foreach($staff as $s)<option value="{{ $s->id }}">{{ $s->name() }}</option>@endforeach</select>
                        <select name="leave_type_id" class="form-select">@foreach($types as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach</select>
                        <div class="d-flex gap-2"><input type="date" name="from_date" class="form-control" required><input type="date" name="to_date" class="form-control" required></div>
                        <label class="form-check"><input type="checkbox" name="half_day" value="1" class="form-check-input"> Half day</label>
                        <input name="reason" class="form-control" required placeholder="Reason">
                        <button class="ins-btn">Save</button>
                    </form>
                </x-ins.panel>
            @endif
            <x-ins.panel title="Holiday calendar" :flush="true">
                <table class="ins-table"><tbody>
                @foreach($holidays as $h)
                    <tr class="{{ $h->holiday_date->isPast() ? 'os-muted' : '' }}"><td>{{ $h->holiday_date->format('D, d M Y') }}</td><td>{{ $h->name }}{{ $h->optional ? ' (optional)' : '' }}</td>
                        <td class="text-end">@if($u->hasPermission('hr.delete') && !$h->holiday_date->isPast())<form method="POST" action="{{ route('admin.hr.holidays.destroy', $h) }}" class="m-0">@csrf @method('DELETE')<button class="os-icon-btn"><i class="fa-regular fa-trash-can"></i></button></form>@endif</td></tr>
                @endforeach
                </tbody></table>
                @if($u->hasPermission('hr.create'))
                    <form method="POST" action="{{ route('admin.hr.holidays.store') }}" class="d-flex gap-2 p-2">@csrf
                        <input type="date" name="holiday_date" class="form-control form-control-sm" required><input name="name" class="form-control form-control-sm" required placeholder="Holiday">
                        <label class="form-check text-nowrap mb-0"><input type="checkbox" name="optional" value="1" class="form-check-input"> optional</label><button class="ins-btn">Add</button></form>
                @endif
            </x-ins.panel>
        </div>
    </div>
</x-ins.page>
@endsection
