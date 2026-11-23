@extends('layouts.admin')
@section('title', 'PF · ESI · PT')

@section('content')
@php $u = auth()->user(); @endphp
<x-ins.page title="Statutory dues" eyebrow="Payroll" :printable="true"
            subtitle="PF (ECR) and ESI by the 15th, professional tax by the 21st of the next month. Salary TDS (section 192) is deposited on the TDS page.">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
    @include('admin.hr._nav', ['active' => 'payroll.statutory'])

    <x-ins.panel :flush="true">
        <table class="ins-table">
            <thead><tr><th>Payroll month</th><th>Due</th><th class="text-end">Amount</th><th>Due date</th><th>Paid</th>@if($u->hasPermission('payroll.approve'))<th style="min-width:420px"></th>@endif</tr></thead>
            <tbody>
            @forelse($rows as $r)
                @foreach($r->items as $i => $it)
                    @php $late = !$it->payment && $it->due->isPast(); @endphp
                    <tr>
                        @if($i === 0)<td rowspan="{{ count($r->items) + 1 }}" class="fw-semibold">{{ $r->run->label() }}</td>@endif
                        <td>{{ \App\Models\StatutoryPayment::KINDS[$it->kind] }}</td>
                        <td class="text-end">{{ inr($it->amount, 2) }}</td>
                        <td class="{{ $late ? 'ins-neg fw-semibold' : '' }}">{{ $it->due->format('d M Y') }}</td>
                        <td>@if($it->payment)<span class="os-pill is-{{ $it->payment->paid_on->gt($it->due) ? 'warn' : 'pos' }}">{{ $it->payment->paid_on->format('d M') }} · {{ $it->payment->reference }}</span>
                            @elseif($it->amount <= 0)<span class="os-muted">nil</span>@else<span class="os-pill is-{{ $late ? 'neg' : 'warn' }}">{{ $late ? 'Overdue' : 'Due' }}</span>@endif</td>
                        @if($u->hasPermission('payroll.approve'))<td>@if(!$it->payment && $it->amount > 0)
                            <form method="POST" action="{{ route('admin.payroll.statutory.store') }}" class="d-flex gap-1">@csrf
                                <input type="hidden" name="kind" value="{{ $it->kind }}"><input type="hidden" name="period" value="{{ $r->run->month }}"><input type="hidden" name="amount" value="{{ $it->amount }}">
                                <input type="date" name="paid_on" class="form-control form-control-sm" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" style="width:140px">
                                <select name="bank_account_id" class="form-select form-select-sm" style="width:130px">@foreach($banks as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select>
                                <input name="reference" class="form-control form-control-sm" placeholder="TRRN / challan" style="width:120px"><button class="ins-btn">Paid</button></form>@endif</td>@endif
                    </tr>
                @endforeach
                <tr class="os-muted"><td>TDS on salaries (192)</td><td class="text-end">{{ inr($r->tds, 2) }}</td><td colspan="{{ $u->hasPermission('payroll.approve') ? 3 : 2 }}"><a href="{{ route('admin.tds.index') }}">deposit on the TDS page</a></td></tr>
            @empty
                <tr><td colspan="6"><div class="ins-empty">No approved payroll yet.</div></td></tr>
            @endforelse
            </tbody>
        </table>
    </x-ins.panel>
</x-ins.page>
@endsection
