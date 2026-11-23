@extends('layouts.admin')
@section('title', 'Chart of accounts')

@section('content')
@php
    $u = auth()->user();
    $fmt = fn ($v) => $v == 0 ? '—' : inr(abs($v), 2) . ' ' . ($v > 0 ? 'Dr' : 'Cr');
    $groups = \App\Models\Account::distinct()->orderBy('group')->pluck('group');
@endphp
<x-ins.page title="Chart of accounts" eyebrow="Accounts" :printable="true"
            subtitle="Accounts with a lock are used by automatic posting - they can be renamed but keep their type. Balances are this financial year to date.">
    <x-slot:actions>@if($u->hasPermission('ledger.create'))<button class="ins-btn ins-btn-primary" data-bs-toggle="modal" data-bs-target="#accModal" data-mode="create"><i class="fa-solid fa-plus"></i> Account</button>@endif</x-slot:actions>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
    @include('admin.accounting._nav', ['active' => 'chart-of-accounts.index', 'noPeriod' => true])

    <div class="ins-grid ins-g-2" style="align-items:start">
        @foreach(\App\Models\Account::TYPES as $type => $label)
            <x-ins.panel :title="$label" :flush="true">
                <table class="ins-table"><tbody>
                @foreach(($accounts[$type] ?? collect()) as $a)
                    @php $b = $bal[$a->id] ?? null; @endphp
                    <tr class="{{ $a->status !== 'active' ? 'os-muted' : '' }}">
                        <td class="text-nowrap os-muted">{{ $a->code }}</td>
                        <td><a href="{{ route('admin.ledger.index', ['account' => $a->id]) }}">{{ $a->name }}</a>
                            @if($a->system_key)<i class="fa-solid fa-lock os-muted ms-1" title="Used by automatic posting"></i>@endif
                            <div class="os-muted" style="font-size:12px">{{ $a->group }}{{ $a->bank_name ? ' · ' . $a->bank_name . ' ··' . $a->account_last4 : '' }}{{ (float) $a->opening_balance ? ' · opening ' . $fmt((float) $a->opening_balance) : '' }}</div></td>
                        <td class="text-end text-nowrap">{{ $b ? $fmt($b->closing) : '—' }}</td>
                        <td class="text-end">@if($u->hasPermission('ledger.edit'))<button class="os-icon-btn" data-bs-toggle="modal" data-bs-target="#accModal" data-mode="edit"
                            data-record="{{ json_encode(["id" => $a->id, "code" => $a->code, "name" => $a->name, "type" => $a->type, "group" => $a->group, "is_bank" => $a->is_bank, "is_cash" => $a->is_cash, "bank_name" => $a->bank_name, "account_last4" => $a->account_last4, "ifsc" => $a->ifsc, "opening_balance" => abs((float) $a->opening_balance), "opening_side" => (float) $a->opening_balance < 0 ? "cr" : "dr", "status" => $a->status, "system" => (bool) $a->system_key]) }}"><i class="fa-solid fa-pen"></i></button>@endif</td>
                    </tr>
                @endforeach
                </tbody></table>
            </x-ins.panel>
        @endforeach
    </div>
</x-ins.page>

<div class="modal fade" id="accModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog">
    <form method="POST" class="modal-content" data-create="{{ route('admin.chart-of-accounts.store') }}" data-update="{{ route('admin.chart-of-accounts.update', '__ID__') }}">@csrf
        <input type="hidden" name="_method" value="POST">
        <div class="modal-header"><h5 class="modal-title">Account</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body"><div class="row g-2">
            <div class="col-4"><label class="form-label">Code *</label><input name="code" class="form-control" required maxlength="20"></div>
            <div class="col-8"><label class="form-label">Name *</label><input name="name" class="form-control" required></div>
            <div class="col-6"><label class="form-label">Type *</label><select name="type" class="form-select">@foreach(\App\Models\Account::TYPES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
            <div class="col-6"><label class="form-label">Group *</label><input name="group" class="form-control" required list="acc-groups"><datalist id="acc-groups">@foreach($groups as $g)<option value="{{ $g }}">@endforeach</datalist></div>
            <div class="col-12 d-flex gap-3"><label class="form-check"><input type="checkbox" name="is_bank" value="1" class="form-check-input"> Bank account</label><label class="form-check"><input type="checkbox" name="is_cash" value="1" class="form-check-input"> Cash</label></div>
            <div class="col-5"><label class="form-label">Bank</label><input name="bank_name" class="form-control"></div>
            <div class="col-3"><label class="form-label">Last 4</label><input name="account_last4" class="form-control" maxlength="4"></div>
            <div class="col-4"><label class="form-label">IFSC</label><input name="ifsc" class="form-control" maxlength="15"></div>
            <div class="col-8"><label class="form-label">Opening balance (1 April)</label><input type="number" step="0.01" min="0" name="opening_balance" class="form-control"></div>
            <div class="col-4"><label class="form-label">&nbsp;</label><select name="opening_side" class="form-select"><option value="dr">Dr</option><option value="cr">Cr</option></select></div>
            <div class="col-12"><label class="form-label">Status</label><select name="status" class="form-select"><option value="active">Active</option><option value="inactive">Inactive</option></select></div>
        </div></div>
        <div class="modal-footer"><button type="button" class="ins-btn" data-bs-dismiss="modal">Cancel</button><button class="ins-btn ins-btn-primary">Save</button></div>
    </form></div></div>
@endsection

@push('scripts')
<script>
(function () {
    var m = document.getElementById('accModal');
    m.addEventListener('show.bs.modal', function (ev) {
        var b = ev.relatedTarget, f = m.querySelector('form'), edit = b && b.dataset.mode === 'edit', r = edit ? JSON.parse(b.dataset.record) : {};
        f.reset(); f.action = edit ? f.dataset.update.replace('__ID__', r.id) : f.dataset.create; f.querySelector('[name=_method]').value = edit ? 'PUT' : 'POST';
        Object.keys(r).forEach(function (k) { var el = f.elements[k]; if (!el) return; if (el.type === 'checkbox') el.checked = !!r[k]; else el.value = r[k] === null ? '' : r[k]; });
        f.elements.type.disabled = !!r.system;
    });
})();
</script>
@endpush
