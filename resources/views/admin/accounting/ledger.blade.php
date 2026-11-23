@extends('layouts.admin')
@section('title', 'Ledger · ' . $account->name)

@section('content')
@php
    $nat = $account->isDebitNature();
    $fmt = fn ($v) => inr(abs($v), 2) . ' ' . ($v >= 0 ? 'Dr' : 'Cr');
    $party = request('party_type') ? \App\Models\JournalLine::partyLabel(request('party_type'), request('party_id')) : null;
    $extra = '<div><label class="form-label mb-0 os-muted" style="font-size:12px">Account</label><select name="account" class="form-select form-select-sm" onchange="this.form.party_type && (this.form.party_type.value=\'\')">'
        . $accounts->map(fn ($a) => '<option value="' . $a->id . '"' . ($a->id === $account->id ? ' selected' : '') . '>' . e($a->label()) . '</option>')->implode('') . '</select></div>';
    if ($parties->isNotEmpty()) {
        $extra .= '<div><label class="form-label mb-0 os-muted" style="font-size:12px">Party</label><select class="form-select form-select-sm" onchange="var v=this.value.split(\':\');this.form.party_type.value=v[0]||\'\';this.form.party_id.value=v[1]||\'\';">'
            . '<option value="">All parties</option>' . $parties->map(fn ($p) => '<option value="' . $p->type . ':' . $p->id . '"' . (request('party_type') === $p->type && request('party_id') == $p->id ? ' selected' : '') . '>' . e($p->name ?? '—') . '</option>')->implode('')
            . '</select><input type="hidden" name="party_type" value="' . e(request('party_type')) . '"><input type="hidden" name="party_id" value="' . e(request('party_id')) . '"></div>';
    }
    $extra .= '<div><label class="form-label mb-0 os-muted" style="font-size:12px">Project</label><select name="project" class="form-select form-select-sm"><option value="">All</option>'
        . $projects->map(fn ($p) => '<option value="' . $p->id . '"' . (request('project') == $p->id ? ' selected' : '') . '>' . e($p->name) . '</option>')->implode('') . '</select></div>';
@endphp
<x-ins.page :title="$account->name . ($party ? ' · ' . $party : '')" :eyebrow="'Ledger · ' . $account->code . ' · ' . \App\Models\Account::TYPES[$account->type] . ' · ' . $account->group" :printable="true" export="ledger-table"
            :subtitle="$from->format('d M Y') . ' to ' . $to->format('d M Y')">
    @include('admin.accounting._nav', ['active' => 'ledger.index', 'extra' => $extra])

    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Opening" :value="$fmt($data['opening'])" icon="fa-flag" />
        <x-ins.kpi label="Debits" :value="inr($data['debit'], 2)" icon="fa-arrow-down" tone="info" />
        <x-ins.kpi label="Credits" :value="inr($data['credit'], 2)" icon="fa-arrow-up" tone="warn" />
        <x-ins.kpi label="Closing" :value="$fmt($data['closing'])" icon="fa-flag-checkered" tone="hero" />
    </div>

    <x-ins.panel :flush="true">
        <div class="ins-table-wrap">
            <table class="ins-table" id="ledger-table">
                <thead><tr><th>Date</th><th>Voucher</th><th>Particulars</th>@unless($party)<th>Party</th>@endunless<th class="text-end">Debit</th><th class="text-end">Credit</th><th class="text-end">Balance</th></tr></thead>
                <tbody>
                <tr class="os-muted"><td>{{ $from->format('d M Y') }}</td><td></td><td>Opening balance</td>@unless($party)<td></td>@endunless<td></td><td></td><td class="text-end">{{ $fmt($data['opening']) }}</td></tr>
                @forelse($data['rows'] as $r)
                    <tr><td class="text-nowrap">{{ \Carbon\Carbon::parse($r->entry_date)->format('d M Y') }}</td>
                        <td class="text-nowrap"><a href="{{ route('admin.journals.show', $r->entry_id) }}">{{ $r->voucher_no }}</a></td>
                        <td>{{ $r->narration }}@if($r->note)<div class="os-muted">{{ $r->note }}</div>@endif</td>
                        @unless($party)<td class="os-muted">{{ \App\Models\JournalLine::partyLabel($r->party_type, $r->party_id) ?? '' }}</td>@endunless
                        <td class="text-end">{{ (float) $r->debit ? inr($r->debit, 2) : '' }}</td><td class="text-end">{{ (float) $r->credit ? inr($r->credit, 2) : '' }}</td>
                        <td class="text-end text-nowrap">{{ $fmt($r->balance) }}</td></tr>
                @empty
                    <tr><td colspan="7"><div class="ins-empty">No entries in this period.</div></td></tr>
                @endforelse
                </tbody>
                <tfoot><tr><th colspan="{{ $party ? 3 : 4 }}" class="text-end">Totals · closing</th><th class="text-end">{{ inr($data['debit'], 2) }}</th><th class="text-end">{{ inr($data['credit'], 2) }}</th><th class="text-end">{{ $fmt($data['closing']) }}</th></tr></tfoot>
            </table>
        </div>
    </x-ins.panel>
</x-ins.page>
@endsection
