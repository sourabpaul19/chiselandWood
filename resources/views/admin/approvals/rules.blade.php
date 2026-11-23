@extends('layouts.admin')
@section('title', 'Approval rules')

@section('content')
@php $canEdit = auth()->user()->hasPermission('approvals.edit'); @endphp
<x-ins.page title="Approval rules" eyebrow="Setup" :printable="false"
            subtitle="Who must sign off a document before it takes effect. Steps run in order; a step with a minimum amount only applies at or above it.">
    <x-slot:actions>
        <a href="{{ route('admin.approvals.index') }}" class="ins-btn"><i class="fa-solid fa-inbox"></i> Approvals inbox</a>
        @if($canEdit)
            <button class="ins-btn ins-btn-primary" type="button" data-bs-toggle="collapse" data-bs-target="#new-rule"><i class="fa-solid fa-plus"></i> New rule</button>
        @endif
    </x-slot:actions>

    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    @if($canEdit)
        <div class="collapse {{ $errors->any() && !old('_rule_id') ? 'show' : '' }}" id="new-rule">
            @include('admin.approvals._rule-form', ['rule' => null])
        </div>
    @endif

    @forelse($rules as $rule)
        @include('admin.approvals._rule-form', ['rule' => $rule])
    @empty
        <div class="ins-empty">No approval rules - every purchase order and expense is approved as soon as it is raised.</div>
    @endforelse

    <p class="ins-foot-note"><i class="fa-solid fa-circle-info"></i> If nobody holds the role named in a step, the request goes to the Super Admins so nothing gets stuck.
        Nobody can approve their own request (Super Admins excepted). Changing a rule does not affect requests that are already open.</p>
</x-ins.page>
@endsection

@push('scripts')
<script>
document.querySelectorAll('.rule-form').forEach(function (form) {
    var tbody = form.querySelector('.step-rows');
    function renumber() {
        tbody.querySelectorAll('tr').forEach(function (tr, i) {
            tr.querySelector('.os-handle').textContent = i + 1;
            tr.querySelectorAll('[data-n]').forEach(function (el) { el.name = 'steps[' + i + '][' + el.dataset.n + ']'; });
        });
    }
    form.addEventListener('click', function (e) {
        if (e.target.closest('.step-del')) { e.target.closest('tr').remove(); renumber(); }
        if (e.target.closest('.step-add')) { tbody.appendChild(document.getElementById('step-row').content.cloneNode(true)); renumber(); }
    });
    // A step goes either to a role or to one person.
    form.addEventListener('change', function (e) {
        var tr = e.target.closest('tr');
        if (!tr || !e.target.dataset.n) return;
        if (e.target.dataset.n === 'user_id' && e.target.value) tr.querySelector('[data-n=access_role_id]').value = '';
        if (e.target.dataset.n === 'access_role_id' && e.target.value) tr.querySelector('[data-n=user_id]').value = '';
    });
    renumber();
});
</script>
<template id="step-row">
    <tr>
        <td class="os-handle">#</td>
        <td><select data-n="access_role_id" class="form-select form-select-sm"><option value="">— Role —</option>@foreach($roles as $r)<option value="{{ $r->id }}">{{ $r->name }}</option>@endforeach</select></td>
        <td><select data-n="user_id" class="form-select form-select-sm"><option value="">— or a person —</option>@foreach($users as $u)<option value="{{ $u->id }}">{{ $u->name }}</option>@endforeach</select></td>
        <td><input data-n="min_amount" type="number" min="0" step="1" class="form-control form-control-sm" placeholder="0"></td>
        <td><input data-n="label" class="form-control form-control-sm" maxlength="80" placeholder="e.g. Director sign-off"></td>
        <td><button type="button" class="os-icon-btn step-del" title="Remove step"><i class="fa-solid fa-xmark"></i></button></td>
    </tr>
</template>
@endpush
