@extends('layouts.admin')
@section('title', 'Attendance register')

@section('content')
@php $dim = $month->daysInMonth; $canMark = auth()->user()->hasPermission('hr.edit'); @endphp
<x-ins.page title="Attendance register" eyebrow="HR" :printable="true" :subtitle="$month->format('F Y') . ' · P present · W weekly off · H holiday · CL/SL/EL paid leave · LOP / A absent (unpaid) · ½ half day. Site check-ins confirm presence.'">
    <x-slot:actions><form method="GET" class="m-0"><input type="month" name="month" value="{{ $month->format('Y-m') }}" max="{{ today()->format('Y-m') }}" class="form-control" onchange="this.form.submit()"></form></x-slot:actions>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
    @include('admin.hr._nav', ['active' => 'hr.attendance'])

    <x-ins.panel :flush="true">
        <div class="ins-table-wrap">
            <table class="ins-table att-grid">
                <thead><tr><th>Employee</th>@for($d = 1; $d <= $dim; $d++)<th class="text-center {{ $month->copy()->day($d)->isSunday() ? 'os-muted' : '' }}">{{ $d }}<div style="font-size:9px">{{ substr($month->copy()->day($d)->format('D'), 0, 2) }}</div></th>@endfor<th class="text-end">Paid</th><th class="text-end">LOP</th></tr></thead>
                <tbody>
                @foreach($rows as $r)
                    <tr><td class="text-nowrap"><a href="{{ route('admin.hr.employee', $r->staff) }}">{{ $r->staff->name() }}</a></td>
                        @foreach($r->reg['days'] as $d => $c)
                            <td class="text-center att-c is-{{ $c['tone'] }} {{ $canMark && $c['code'] !== 'W' && $c['code'] !== '' && $c['date']->lte(today()) ? 'att-click' : '' }}" title="{{ $c['date']->format('d M') }}: {{ $c['label'] }}"
                                data-staff="{{ $r->staff->id }}" data-name="{{ $r->staff->name() }}" data-date="{{ $c['date']->toDateString() }}">{{ $c['code'] }}</td>
                        @endforeach
                        <td class="text-end fw-semibold">{{ (float) $r->reg['paid_days'] }}</td><td class="text-end {{ $r->reg['lop'] ? 'ins-neg fw-semibold' : 'os-muted' }}">{{ (float) $r->reg['lop'] }}</td></tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </x-ins.panel>
    @if($canMark)<p class="ins-foot-note">Click a day to mark someone absent, half day or work from home. Leave is recorded on the Leave page. A month cannot change once its payroll is approved.</p>@endif
</x-ins.page>

@if($canMark)
<div class="modal fade" id="markModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-sm">
    <form method="POST" action="{{ route('admin.hr.attendance.mark') }}" class="modal-content">@csrf
        <input type="hidden" name="staff_id"><input type="hidden" name="work_date">
        <div class="modal-header"><h6 class="modal-title"></h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body d-grid gap-2">
            <select name="status" class="form-select">@foreach(\App\Models\AttendanceMark::STATUSES as $k => $l)<option value="{{ $k }}" @selected($k === 'absent')>{{ $l }}</option>@endforeach<option value="clear">Clear (back to default)</option></select>
            <input name="note" class="form-control" placeholder="Note">
        </div>
        <div class="modal-footer"><button class="ins-btn ins-btn-primary">Save</button></div>
    </form></div></div>
@endif
@endsection

@push('styles')
<style>
.att-grid td, .att-grid th { padding: 5px 3px !important; font-size: 11.5px; }
.att-c { font-weight: 600; }
.att-c.is-pos { color: var(--ins-pos); } .att-c.is-neg { color: var(--ins-neg); background: var(--ins-neg-bg, #fdecec); } .att-c.is-warn { color: var(--ins-warn); }
.att-c.is-info { color: var(--ins-info); background: var(--ins-info-bg); } .att-c.is-muted { color: var(--ins-muted); }
.att-click { cursor: pointer; } .att-click:hover { outline: 1px solid var(--ins-line-2); }
</style>
@endpush

@push('scripts')
<script>
(function () {
    var m = document.getElementById('markModal'); if (!m) return;
    var modal = new bootstrap.Modal(m), f = m.querySelector('form');
    document.querySelectorAll('.att-click').forEach(function (c) {
        c.addEventListener('click', function () {
            f.staff_id.value = c.dataset.staff; f.work_date.value = c.dataset.date;
            m.querySelector('.modal-title').textContent = c.dataset.name + ' · ' + c.dataset.date; modal.show();
        });
    });
})();
</script>
@endpush
