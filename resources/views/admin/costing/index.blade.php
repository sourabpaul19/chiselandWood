@extends('layouts.admin')
@section('title', 'Cost codes & WBS')

@section('content')
@php
    $canEdit = auth()->user()->hasPermission('organisation.edit');
    $canCreate = auth()->user()->hasPermission('organisation.create');
    $canDelete = auth()->user()->hasPermission('organisation.delete');
    $tab = request('tab') === 'wbs' ? 'wbs' : 'codes';
    $activeCodes = $codes->where('status', 'active');
@endphp
<x-ins.page title="Cost codes & WBS" eyebrow="Setup" :printable="false"
            subtitle="Cost codes say what money is spent on; WBS templates say how a project is broken down. Together they make every rupee traceable.">
    <x-slot:actions>
        @if($canCreate)
            @if($tab === 'codes')
                <button class="ins-btn ins-btn-primary" data-bs-toggle="modal" data-bs-target="#codeModal" data-mode="create"><i class="fa-solid fa-plus"></i> Add cost code</button>
            @else
                <button class="ins-btn ins-btn-primary" data-bs-toggle="modal" data-bs-target="#tplModal"><i class="fa-solid fa-plus"></i> New template</button>
            @endif
        @endif
    </x-slot:actions>

    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    <nav class="os-tabs">
        <a href="{{ route('admin.cost-codes.index') }}" class="{{ $tab === 'codes' ? 'is-on' : '' }}"><i class="fa-solid fa-tags"></i> Cost codes <b>{{ $codes->count() }}</b></a>
        <a href="{{ route('admin.cost-codes.index', ['tab' => 'wbs']) }}" class="{{ $tab === 'wbs' ? 'is-on' : '' }}"><i class="fa-solid fa-sitemap"></i> WBS templates <b>{{ $templates->count() }}</b></a>
    </nav>

    @if($tab === 'codes')
        <div class="ins-grid ins-g-3">
            <x-ins.kpi label="Active cost codes" :value="$activeCodes->count()" icon="fa-tags" tone="hero" />
            <x-ins.kpi label="Budgeted on projects" :value="inr_short($budget->sum())" icon="fa-bullseye" tone="info"><span>across all WBS lines</span></x-ins.kpi>
            <x-ins.kpi label="Spend tagged" :value="inr_short($spend->sum())" icon="fa-receipt"><span>expenses + purchase orders</span></x-ins.kpi>
        </div>

        <x-ins.panel :flush="true">
            <div class="ins-table-wrap">
                <table class="ins-table" id="codes-table">
                    <thead><tr><th style="width:80px">Code</th><th>Name</th><th>Group</th><th class="text-end">Budgeted</th><th class="text-end">Spent</th><th style="width:150px">Used</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                    @foreach($codes as $c)
                        @php $b = (float) ($budget[$c->id] ?? 0); $s = (float) ($spend[$c->id] ?? 0); $pct = $b > 0 ? min(100, round($s / $b * 100)) : null; @endphp
                        <tr>
                            <td><span class="os-code">{{ $c->code }}</span></td>
                            <td><b>{{ $c->name }}</b>@if($c->description)<div class="os-muted">{{ $c->description }}</div>@endif</td>
                            <td class="os-muted">{{ $c->parent ? $c->parent->label() : '—' }}</td>
                            <td class="text-end">{{ $b ? inr($b) : '—' }}</td>
                            <td class="text-end">{{ $s ? inr($s) : '—' }}</td>
                            <td>
                                @if($pct !== null)
                                    <div class="os-budget"><span class="os-muted">{{ $pct }}% of budget</span>
                                        <div class="os-budget-track"><div class="os-budget-fill {{ $s > $b ? 'is-neg' : ($pct >= 85 ? 'is-warn' : '') }}" style="width: {{ max(2, $pct) }}%"></div></div></div>
                                @else
                                    <span class="os-muted">no budget</span>
                                @endif
                            </td>
                            <td><span class="os-pill is-{{ $c->status }}">{{ ucfirst($c->status) }}</span></td>
                            <td class="text-end text-nowrap">
                                @if($canEdit)
                                    <button class="os-icon-btn" title="Edit" data-bs-toggle="modal" data-bs-target="#codeModal" data-mode="edit"
                                            data-record="{{ json_encode($c->only(['id', 'code', 'name', 'parent_id', 'description', 'sort', 'status'])) }}"><i class="fa-solid fa-pen"></i></button>
                                @endif
                                @if($canDelete)
                                    <form method="POST" action="{{ route('admin.cost-codes.destroy', $c) }}" class="d-inline" onsubmit="return confirm('Remove cost code {{ $c->code }}?')">
                                        @csrf @method('DELETE')<button class="os-icon-btn" title="Remove"><i class="fa-regular fa-trash-can"></i></button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </x-ins.panel>
    @else
        @foreach($templates as $t)
            <x-ins.panel :title="$t->name" :sub="($t->projectType ? 'For ' . $t->projectType->name . ' projects · ' : '') . $t->items->count() . ' lines' . ($t->description ? ' · ' . $t->description : '')">
                <x-slot:head>
                    <div class="d-flex gap-2 align-items-center">
                        @if($t->is_default)<span class="os-pill is-brand">Default</span>@endif
                        @if($canDelete && !$t->is_default)
                            <form method="POST" action="{{ route('admin.wbs-templates.destroy', $t) }}" class="m-0" onsubmit="return confirm('Remove template {{ $t->name }}? Projects keep their WBS.')">
                                @csrf @method('DELETE')<button class="ins-btn os-btn-danger"><i class="fa-regular fa-trash-can"></i></button>
                            </form>
                        @endif
                    </div>
                </x-slot:head>
                <form method="POST" action="{{ route('admin.wbs-templates.update', $t) }}" class="tpl-form">
                    @csrf @method('PUT')
                    <fieldset @disabled(!$canEdit)>
                    <div class="row g-2 mb-3">
                        <div class="col-md-4"><label class="form-label small">Name</label><input name="name" value="{{ $t->name }}" class="form-control form-control-sm" required></div>
                        <div class="col-md-3"><label class="form-label small">Project type</label>
                            <select name="project_type_id" class="form-select form-select-sm"><option value="">Any</option>@foreach($projectTypes as $pt)<option value="{{ $pt->id }}" @selected($t->project_type_id == $pt->id)>{{ $pt->name }}</option>@endforeach</select></div>
                        <div class="col-md-3"><label class="form-label small">Description</label><input name="description" value="{{ $t->description }}" class="form-control form-control-sm"></div>
                        <div class="col-md-2 d-flex align-items-end"><label class="form-check small mb-1"><input type="checkbox" name="is_default" value="1" class="form-check-input" @checked($t->is_default)> Default</label></div>
                    </div>
                    <table class="os-rows">
                        <tbody class="tpl-rows">
                        @foreach($t->items as $i => $item)
                            <tr>
                                <td class="os-handle">{{ $i + 1 }}</td>
                                <td style="width:130px"><input name="items[{{ $i }}][code]" value="{{ $item->code }}" class="form-control form-control-sm" required></td>
                                <td><input name="items[{{ $i }}][name]" value="{{ $item->name }}" class="form-control form-control-sm" required></td>
                                <td style="width:260px"><select name="items[{{ $i }}][cost_code_id]" class="form-select form-select-sm"><option value="">No default cost code</option>
                                    @foreach($activeCodes as $c)<option value="{{ $c->id }}" @selected($item->cost_code_id == $c->id)>{{ $c->label() }}</option>@endforeach</select></td>
                                <td style="width:40px"><button type="button" class="os-icon-btn tpl-del" title="Remove line"><i class="fa-solid fa-xmark"></i></button></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                    @if($canEdit)
                        <div class="d-flex justify-content-between mt-3">
                            <button type="button" class="ins-btn tpl-add"><i class="fa-solid fa-plus"></i> Add line</button>
                            <button class="ins-btn ins-btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save template</button>
                        </div>
                    @endif
                    </fieldset>
                </form>
            </x-ins.panel>
        @endforeach
        <template id="tpl-row">
            <tr>
                <td class="os-handle">#</td>
                <td style="width:130px"><input data-n="code" class="form-control form-control-sm" placeholder="WBS-13" required></td>
                <td><input data-n="name" class="form-control form-control-sm" placeholder="Line name" required></td>
                <td style="width:260px"><select data-n="cost_code_id" class="form-select form-select-sm"><option value="">No default cost code</option>
                    @foreach($activeCodes as $c)<option value="{{ $c->id }}">{{ $c->label() }}</option>@endforeach</select></td>
                <td style="width:40px"><button type="button" class="os-icon-btn tpl-del" title="Remove line"><i class="fa-solid fa-xmark"></i></button></td>
            </tr>
        </template>
    @endif
</x-ins.page>

<div class="modal fade" id="codeModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" class="modal-content" data-create="{{ route('admin.cost-codes.store') }}" data-update="{{ route('admin.cost-codes.update', '__ID__') }}">
            @csrf <input type="hidden" name="_method" value="POST">
            <div class="modal-header"><h5 class="modal-title" data-title-create="Add cost code" data-title-edit="Edit cost code">Cost code</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-4"><label class="form-label">Code *</label><input name="code" class="form-control" maxlength="10" required placeholder="20"></div>
                    <div class="col-8"><label class="form-label">Name *</label><input name="name" class="form-control" required></div>
                    <div class="col-12"><label class="form-label">Group under</label>
                        <select name="parent_id" class="form-select"><option value="">— Top level —</option>@foreach($codes as $c)<option value="{{ $c->id }}">{{ $c->label() }}</option>@endforeach</select></div>
                    <div class="col-12"><label class="form-label">Description</label><input name="description" class="form-control" maxlength="500"></div>
                    <div class="col-6"><label class="form-label">Sort order</label><input type="number" name="sort" class="form-control" min="0"></div>
                    <div class="col-6"><label class="form-label">Status</label><select name="status" class="form-select"><option value="active">Active</option><option value="inactive">Inactive</option></select></div>
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="ins-btn" data-bs-dismiss="modal">Cancel</button><button class="ins-btn ins-btn-primary">Save</button></div>
        </form>
    </div>
</div>

<div class="modal fade" id="tplModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="{{ route('admin.wbs-templates.store') }}" class="modal-content">
            @csrf
            <div class="modal-header"><h5 class="modal-title">New WBS template</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-12"><label class="form-label">Name *</label><input name="name" class="form-control" required placeholder="Retail showroom fit-out"></div>
                    <div class="col-12"><label class="form-label">Use for project type</label>
                        <select name="project_type_id" class="form-select"><option value="">Any</option>@foreach($projectTypes as $pt)<option value="{{ $pt->id }}">{{ $pt->name }}</option>@endforeach</select></div>
                    <div class="col-12"><label class="form-label">Start from a copy of</label>
                        <select name="copy_from" class="form-select"><option value="">Blank template</option>@foreach($templates as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach</select></div>
                    <div class="col-12"><label class="form-label">Description</label><input name="description" class="form-control"></div>
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="ins-btn" data-bs-dismiss="modal">Cancel</button><button class="ins-btn ins-btn-primary">Create</button></div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    var modal = document.getElementById('codeModal');
    modal.addEventListener('show.bs.modal', function (ev) {
        var btn = ev.relatedTarget, form = modal.querySelector('form'), title = modal.querySelector('.modal-title');
        var edit = btn && btn.dataset.mode === 'edit', rec = edit ? JSON.parse(btn.dataset.record) : {};
        form.reset();
        form.action = edit ? form.dataset.update.replace('__ID__', rec.id) : form.dataset.create;
        form.querySelector('[name=_method]').value = edit ? 'PUT' : 'POST';
        title.textContent = edit ? title.dataset.titleEdit : title.dataset.titleCreate;
        Object.keys(rec).forEach(function (k) { if (form.elements[k]) form.elements[k].value = rec[k] === null ? '' : rec[k]; });
    });

    // WBS template line editor: add / remove rows and keep the input names in order.
    function renumber(tbody) {
        tbody.querySelectorAll('tr').forEach(function (tr, i) {
            tr.querySelector('.os-handle').textContent = i + 1;
            tr.querySelectorAll('input, select').forEach(function (el) {
                var n = el.dataset.n || (el.name.match(/\]\[(\w+)\]$/) || [])[1];
                if (n) { el.dataset.n = n; el.name = 'items[' + i + '][' + n + ']'; }
            });
        });
    }
    document.querySelectorAll('.tpl-form').forEach(function (form) {
        var tbody = form.querySelector('.tpl-rows');
        form.addEventListener('click', function (e) {
            if (e.target.closest('.tpl-del')) { e.target.closest('tr').remove(); renumber(tbody); }
            if (e.target.closest('.tpl-add')) {
                tbody.appendChild(document.getElementById('tpl-row').content.cloneNode(true));
                renumber(tbody);
                tbody.lastElementChild.querySelector('input').focus();
            }
        });
    });
})();
</script>
@endpush
