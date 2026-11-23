@php
    $u = auth()->user();
    $tabs = array_filter([
        'hr.dashboard' => $u->hasPermission('hr.view') ? ['People', 'fa-users'] : null,
        'hr.employees' => $u->hasPermission('hr.view') ? ['Employees', 'fa-id-card'] : null,
        'hr.leave' => $u->hasPermission('hr.view') ? ['Leave & holidays', 'fa-umbrella-beach'] : null,
        'hr.attendance' => $u->hasPermission('hr.view') ? ['Attendance', 'fa-calendar-check'] : null,
        'payroll.index' => $u->hasPermission('payroll.view') ? ['Payroll', 'fa-money-check-dollar'] : null,
        'payroll.claims' => $u->hasPermission('payroll.view') ? ['Advances & claims', 'fa-receipt'] : null,
        'payroll.statutory' => $u->hasPermission('payroll.view') ? ['PF · ESI · PT', 'fa-landmark'] : null,
        'incentives.index' => $u->hasPermission('incentives.view') ? ['Incentives', 'fa-trophy'] : null,
    ]);
@endphp
<nav class="os-tabs" style="margin-top:0">
    @foreach($tabs as $r => [$label, $icon])
        <a href="{{ route('admin.' . $r) }}" class="{{ $active === $r ? 'is-on' : '' }}"><i class="fa-solid {{ $icon }}"></i> {{ $label }}</a>
    @endforeach
</nav>
