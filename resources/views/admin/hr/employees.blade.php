@extends('layouts.admin')
@section('title', 'Employees')

@section('content')
@php $pay = auth()->user()->hasPermission('payroll.view'); @endphp
<x-ins.page title="Employees" eyebrow="HR" :printable="true" export="emp-table" subtitle="Everyone on the payroll - site, studio and back office.">
    <x-slot:actions>
        <form method="GET" class="d-flex gap-2 m-0">
            <select name="department" class="form-select" onchange="this.form.submit()"><option value="">All departments</option>@foreach($departments as $d)<option value="{{ $d->id }}" @selected(request('department') == $d->id)>{{ $d->name }}</option>@endforeach</select>
            <select name="status" class="form-select" onchange="this.form.submit()"><option value="active">Active</option><option value="inactive" @selected(request('status') === 'inactive')>Inactive</option><option value="all" @selected(request('status') === 'all')>All</option></select>
        </form>
        @if(\Illuminate\Support\Facades\Route::has('admin.staff.create') && auth()->user()->hasPermission('staff.create'))<a href="{{ route('admin.staff.create') }}" class="ins-btn" title="Site, studio and sales staff who use the staff portal"><i class="fa-solid fa-plus"></i> Staff-portal employee</a>@endif
        @if(auth()->user()->hasPermission('hr.create'))<button class="ins-btn ins-btn-primary" data-bs-toggle="modal" data-bs-target="#boEmpModal" title="Someone who already signs in to the back office"><i class="fa-solid fa-plus"></i> Back-office employee</button>@endif
    </x-slot:actions>
    @include('admin.hr._nav', ['active' => 'hr.employees'])
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
    @if($unlinked->isNotEmpty() && auth()->user()->hasPermission('hr.create'))
        <div class="ins-note is-warn"><i class="fa-solid fa-user-slash"></i>
            <div><strong>{{ $unlinked->count() }} back-office {{ \Illuminate\Support\Str::plural('login', $unlinked->count()) }} without an employee record:</strong>
                {{ $unlinked->pluck('name')->join(', ') }}. They can sign in, but are not on payroll, leave or attendance. Use <i>Back-office employee</i> if they work here.</div></div>
    @endif
    <x-ins.panel :flush="true">
        <div class="ins-table-wrap">
            <table class="ins-table" id="emp-table">
                <thead><tr><th>Employee</th><th>Department · role</th><th>Reports to</th><th>Joined</th><th>Location</th>@if($pay)<th class="text-end">Monthly gross</th>@endif<th>Statutory</th><th>Rating</th></tr></thead>
                <tbody>
                @foreach($staff as $s)
                    @php $st = $s->salaryStructures->first(); @endphp
                    <tr>
                        <td><a href="{{ route('admin.hr.employee', $s) }}" class="fw-semibold">{{ $s->name() }}</a><div class="os-muted">{{ $s->staff_id }} · {{ $s->user?->role === 'admin' ? 'back office' : 'staff portal' }}</div></td>
                        <td>{{ $s->department?->name ?? '—' }}<div class="os-muted">{{ $s->designation }}</div></td>
                        <td>{{ $s->manager?->name() ?? '—' }}</td>
                        <td class="text-nowrap">{{ $s->date_of_joining?->format('d M Y') ?? '—' }}</td>
                        <td class="os-muted">{{ $s->work_location ?? '—' }}</td>
                        @if($pay)<td class="text-end">{{ $st ? inr($st->gross()) : '—' }}</td>@endif
                        <td style="font-size:12px">@if(!$st)<span class="os-pill is-warn">no salary set</span>@else
                            {{ $st->pf_applicable ? 'PF' : '' }}{{ $st->gross() <= config('payroll.esi.threshold') ? ' · ESI' : '' }}{{ $s->pan ? '' : '' }}
                            @if(!$s->pan)<span class="os-pill is-neg">PAN missing</span>@endif @if($st->pf_applicable && !$s->uan)<span class="os-pill is-warn">UAN missing</span>@endif @endif</td>
                        <td>{{ $s->performance_rating ? (float) $s->performance_rating . ' / 5' : '—' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </x-ins.panel>
</x-ins.page>

@if(auth()->user()->hasPermission('hr.create'))
<div class="modal fade" id="boEmpModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog">
    <form method="POST" action="{{ route('admin.hr.store') }}" class="modal-content">@csrf
        <div class="modal-header"><h5 class="modal-title">Employee record for a back-office login</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body row g-2">
            <div class="col-12 os-muted small">For people who already sign in to the back office (managers, accounts, experience-centre sales). New logins are made under Users &amp; roles; staff-portal staff under <i>Staff-portal employee</i>.</div>
            <div class="col-12"><label class="form-label">Person *</label>
                <select name="user_id" class="form-select" required>@forelse($unlinked as $u)<option value="{{ $u->id }}">{{ $u->name }} · {{ $u->email }} · {{ $u->accessRole?->name }}</option>@empty<option value="">Everyone with a back-office login already has a record</option>@endforelse</select></div>
            <div class="col-6"><label class="form-label">Department *</label><select name="department_id" class="form-select" required>@foreach($departments as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach</select></div>
            <div class="col-6"><label class="form-label">Employment</label><select name="employee_type_id" class="form-select">@foreach($types as $t)<option value="{{ $t->id }}" @selected($t->name === 'Full Time')>{{ $t->name }}</option>@endforeach</select></div>
            <div class="col-7"><label class="form-label">Designation *</label><input name="designation" class="form-control" required></div>
            <div class="col-5"><label class="form-label">Joined on *</label><input type="date" name="date_of_joining" class="form-control" required max="{{ today()->toDateString() }}"></div>
            <div class="col-6"><label class="form-label">Phone</label><input name="phone" class="form-control"></div>
        </div>
        <div class="modal-footer"><button type="button" class="ins-btn" data-bs-dismiss="modal">Cancel</button><button class="ins-btn ins-btn-primary" @disabled($unlinked->isEmpty())>Create employee record</button></div>
    </form></div></div>
@endif
@endsection
