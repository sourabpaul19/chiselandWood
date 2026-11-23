@php
    $isNew = !$rule;
    $steps = $rule ? $rule->steps : collect([(object) ['access_role_id' => null, 'user_id' => null, 'min_amount' => 0, 'label' => null]]);
@endphp
<x-ins.panel :title="$isNew ? 'New approval rule' : $rule->name"
             :sub="$isNew ? 'Pick the document type, then add the people or roles who sign off, in order.' : (\App\Models\ApprovalRule::DOCUMENT_TYPES[$rule->document_type] ?? $rule->document_type) . ' · ' . ($rule->min_amount > 0 ? inr($rule->min_amount) . ' and above' : 'any amount') . ' · ' . ($rule->company ? $rule->company->code : 'all companies')">
    @unless($isNew)
        <x-slot:head>
            <div class="d-flex gap-2 align-items-center">
                <span class="os-pill is-{{ $rule->is_active ? 'active' : 'inactive' }}">{{ $rule->is_active ? 'Active' : 'Off' }}</span>
                @if($canEdit)
                    <form method="POST" action="{{ route('admin.approval-rules.destroy', $rule) }}" class="m-0" onsubmit="return confirm('Remove this rule? Matching documents will be approved without review.')">
                        @csrf @method('DELETE')<button class="ins-btn os-btn-danger"><i class="fa-regular fa-trash-can"></i></button>
                    </form>
                @endif
            </div>
        </x-slot:head>
    @endunless
    <form method="POST" action="{{ $isNew ? route('admin.approval-rules.store') : route('admin.approval-rules.update', $rule) }}" class="rule-form">
        @csrf
        @unless($isNew) @method('PUT') <input type="hidden" name="_rule_id" value="{{ $rule->id }}"> @endunless
        <fieldset @disabled(!$canEdit)>
        <div class="row g-2 mb-3">
            <div class="col-md-3"><label class="form-label small">Document</label>
                <select name="document_type" class="form-select form-select-sm">@foreach($types as $k => $v)<option value="{{ $k }}" @selected(($rule->document_type ?? '') === $k)>{{ $v }}</option>@endforeach</select></div>
            <div class="col-md-3"><label class="form-label small">Rule name</label><input name="name" value="{{ $rule->name ?? '' }}" class="form-control form-control-sm" required></div>
            <div class="col-md-2"><label class="form-label small">Applies from (₹)</label><input type="number" min="0" step="1" name="min_amount" value="{{ $rule ? (float) $rule->min_amount : 0 }}" class="form-control form-control-sm"></div>
            <div class="col-md-2"><label class="form-label small">Company</label>
                <select name="company_id" class="form-select form-select-sm"><option value="">All companies</option>@foreach($companies as $c)<option value="{{ $c->id }}" @selected(($rule->company_id ?? null) == $c->id)>{{ $c->code }}</option>@endforeach</select></div>
            <div class="col-md-2 d-flex align-items-end"><label class="form-check small mb-1"><input type="checkbox" name="is_active" value="1" class="form-check-input" @checked($isNew || $rule->is_active)> Active</label></div>
        </div>
        <table class="os-rows">
            <thead><tr class="os-muted"><th></th><th>Approver role</th><th>or person</th><th style="width:140px">Only from ₹</th><th>Step label</th><th></th></tr></thead>
            <tbody class="step-rows">
            @foreach($steps as $i => $s)
                <tr>
                    <td class="os-handle">{{ $i + 1 }}</td>
                    <td><select data-n="access_role_id" class="form-select form-select-sm"><option value="">— Role —</option>@foreach($roles as $r)<option value="{{ $r->id }}" @selected($s->access_role_id == $r->id)>{{ $r->name }}</option>@endforeach</select></td>
                    <td><select data-n="user_id" class="form-select form-select-sm"><option value="">— or a person —</option>@foreach($users as $u)<option value="{{ $u->id }}" @selected($s->user_id == $u->id)>{{ $u->name }}</option>@endforeach</select></td>
                    <td><input data-n="min_amount" type="number" min="0" step="1" value="{{ (float) $s->min_amount ?: '' }}" class="form-control form-control-sm" placeholder="0"></td>
                    <td><input data-n="label" value="{{ $s->label }}" class="form-control form-control-sm" maxlength="80" placeholder="e.g. Director sign-off"></td>
                    <td><button type="button" class="os-icon-btn step-del" title="Remove step"><i class="fa-solid fa-xmark"></i></button></td>
                </tr>
            @endforeach
            </tbody>
        </table>
        @if($canEdit)
            <div class="d-flex justify-content-between mt-3">
                <button type="button" class="ins-btn step-add"><i class="fa-solid fa-plus"></i> Add step</button>
                <button class="ins-btn ins-btn-primary"><i class="fa-solid fa-floppy-disk"></i> {{ $isNew ? 'Create rule' : 'Save rule' }}</button>
            </div>
        @endif
        </fieldset>
    </form>
</x-ins.panel>
