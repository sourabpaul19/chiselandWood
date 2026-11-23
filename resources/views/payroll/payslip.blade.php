@extends(\App\Support\SiteAccess::layout())
@section('title', 'Payslip · ' . $p->run->label())

@section('content')
@php
    $s = $p->staff;
    $w = $p->workings ?? [];
    $earn = collect(\App\Models\Payslip::EARNINGS)->filter(fn ($l, $k) => (float) $p->$k);
    $ded = collect(\App\Models\Payslip::DEDUCTIONS)->filter(fn ($l, $k) => (float) $p->$k);
    $back = auth()->user()->role === 'admin' && auth()->user()->hasPermission('payroll.view') ? route('admin.payroll.show', $p->run) : route('me.index');
@endphp
<x-ins.page :title="'Payslip · ' . $p->run->label()" :eyebrow="setting('company_name', 'ChiselWood Interiors')" :printable="true"
            :subtitle="$s->name() . ' · ' . $s->staff_id . ' · ' . ($s->designation ?? '') . ($s->department ? ' · ' . $s->department->name : '')">
    <x-slot:actions><a href="{{ $back }}" class="ins-btn">Back</a></x-slot:actions>
    @if($p->run->status === 'draft')<div class="alert alert-warning py-2">Draft - not final until the payroll is approved.</div>@endif

    <x-ins.panel>
        <div class="row g-3 small">
            <div class="col-md-3"><div class="os-muted">PAN</div>{{ $s->pan ?? '—' }}</div>
            <div class="col-md-3"><div class="os-muted">UAN</div>{{ $s->uan ?? '—' }}</div>
            <div class="col-md-3"><div class="os-muted">Bank</div>{{ $s->bank_name ?? '—' }}{{ $s->bank_account_last4 ? ' ··' . $s->bank_account_last4 : '' }}</div>
            <div class="col-md-3"><div class="os-muted">Paid days</div>{{ (float) $p->paid_days }} of {{ $p->days_in_month }}{{ (float) $p->lop_days ? ' · ' . (float) $p->lop_days . ' LOP' : '' }}</div>
        </div>
    </x-ins.panel>

    <div class="ins-grid ins-g-2" style="align-items:start">
        <x-ins.panel title="Earnings" :flush="true">
            <table class="ins-table"><tbody>
                @foreach($earn as $k => $l)<tr><td>{{ $l }}</td><td class="text-end">{{ inr($p->$k, 2) }}</td></tr>@endforeach
                <tr class="fw-semibold"><td>Gross earnings</td><td class="text-end">{{ inr($p->gross, 2) }}</td></tr>
                @if((float) $p->reimbursement)<tr><td>Reimbursements (not taxable)</td><td class="text-end">{{ inr($p->reimbursement, 2) }}</td></tr>@endif
            </tbody></table>
        </x-ins.panel>
        <x-ins.panel title="Deductions" :flush="true">
            <table class="ins-table"><tbody>
                @forelse($ded as $k => $l)<tr><td>{{ $l }}{{ $k === 'other_deduction' && $p->other_deduction_note ? ' - ' . $p->other_deduction_note : '' }}</td><td class="text-end">{{ inr($p->$k, 2) }}</td></tr>
                @empty<tr><td class="os-muted">None</td><td></td></tr>@endforelse
                <tr class="fw-semibold"><td>Total deductions</td><td class="text-end">{{ inr($p->total_deductions, 2) }}</td></tr>
            </tbody></table>
        </x-ins.panel>
    </div>

    <x-ins.panel>
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div><div class="os-muted">Net pay</div><div class="fs-3 fw-bold">{{ inr($p->net_pay, 2) }}</div></div>
            <div class="text-end os-muted small">Employer also pays PF {{ inr($p->pf_employer) }}{{ (float) $p->esi_employer ? ' and ESI ' . inr($p->esi_employer) : '' }}<br>
                {{ $p->run->status === 'paid' ? 'Credited ' . $p->run->paid_on?->format('d M Y') : '' }}</div>
        </div>
    </x-ins.panel>

    <div class="ins-grid ins-g-2" style="align-items:start">
        @if(!empty($w['tax']))
            <x-ins.panel title="How the income tax was worked out" sub="Section 192, {{ ($w['tax']['regime'] ?? 'new') }} regime">
                <table class="table table-sm mb-0">
                    <tr><td>Salary earlier this year</td><td class="text-end">{{ inr($w['tax']['ytd_gross']) }}</td></tr>
                    <tr><td>Projected salary for the year</td><td class="text-end">{{ inr($w['tax']['projected_income']) }}</td></tr>
                    <tr><td>− Standard deduction</td><td class="text-end">{{ inr($w['tax']['standard_deduction']) }}</td></tr>
                    <tr><td>Taxable income</td><td class="text-end">{{ inr($w['tax']['taxable']) }}</td></tr>
                    <tr><td>Tax for the year (incl. cess)</td><td class="text-end">{{ inr($w['tax']['annual_tax']) }}</td></tr>
                    <tr><td>TDS already deducted{{ !empty($w['tax']['months_before_system']) ? ' (incl. ' . inr($w['tax']['tds_before_system']) . ' for ' . $w['tax']['months_before_system'] . ' month(s) before payroll ran here)' : '' }}</td><td class="text-end">{{ inr($w['tax']['tds_so_far']) }}</td></tr>
                    <tr class="fw-semibold"><td>This month (balance ÷ {{ $w['tax']['months_left'] }} months)</td><td class="text-end">{{ inr($p->tds) }}</td></tr>
                </table>
            </x-ins.panel>
        @endif
        <x-ins.panel title="Notes">
            <ul class="mb-0 small">
                @if(!empty($w['pf']))<li>PF: {{ $w['pf']['applicable'] ? $w['pf']['rate'] . '% of ' . inr($w['pf']['base']) . ($w['pf']['ceiling'] ? ' (basic, up to the ' . inr($w['pf']['ceiling']) . ' ceiling)' : '') : 'not applicable' }}</li>@endif
                @if(!empty($w['esi']))<li>ESI: {{ $w['esi']['applies'] ? 'applies (fixed gross ' . inr($w['esi']['fixed_gross']) . ' within ' . inr($w['esi']['threshold']) . ')' : 'not applicable above ' . inr($w['esi']['threshold']) . ' gross' }}</li>@endif
                @foreach($w['incentives'] ?? [] as $i)<li>Incentive: {{ $i['plan'] }} {{ $i['period'] }} · {{ inr($i['amount']) }}</li>@endforeach
                @foreach($w['reimbursements'] ?? [] as $r)<li>Reimbursement {{ \Carbon\Carbon::parse($r['date'])->format('d M') }} · {{ \App\Models\Reimbursement::CATEGORIES[$r['category']] ?? $r['category'] }} · {{ inr($r['amount']) }}</li>@endforeach
                @if((float) $p->advance_recovery)<li>Salary advance instalment recovered: {{ inr($p->advance_recovery) }}</li>@endif
            </ul>
        </x-ins.panel>
    </div>
    <p class="ins-foot-note">This is a computer-generated payslip.</p>
</x-ins.page>
@endsection
