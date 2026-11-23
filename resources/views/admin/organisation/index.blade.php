@extends('layouts.admin')
@section('title', 'Organisation')

@section('content')
@php
    $canEdit = auth()->user()->hasPermission('organisation.edit');
    $canCreate = auth()->user()->hasPermission('organisation.create');
    $canDelete = auth()->user()->hasPermission('organisation.delete');
    $typeIcon = ['warehouse' => 'fa-warehouse', 'experience_centre' => 'fa-store', 'site' => 'fa-helmet-safety', 'factory' => 'fa-industry', 'transit' => 'fa-truck'];
@endphp
<x-ins.page title="Organisation" eyebrow="Setup" :printable="false"
            subtitle="Legal entities, their GST registrations and every place stock is kept - the backbone every transaction is booked against.">
    <x-slot:actions>
        @if($canCreate)
            @if($tab === 'companies')
                <button class="ins-btn ins-btn-primary" data-bs-toggle="modal" data-bs-target="#companyModal" data-mode="create"><i class="fa-solid fa-plus"></i> Add company</button>
            @elseif($tab === 'branches')
                <button class="ins-btn ins-btn-primary" data-bs-toggle="modal" data-bs-target="#branchModal" data-mode="create"><i class="fa-solid fa-plus"></i> Add branch</button>
            @else
                <button class="ins-btn ins-btn-primary" data-bs-toggle="modal" data-bs-target="#warehouseModal" data-mode="create"><i class="fa-solid fa-plus"></i> Add location</button>
            @endif
        @endif
    </x-slot:actions>

    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    <nav class="os-tabs">
        <a href="{{ route('admin.companies.index') }}" class="{{ $tab === 'companies' ? 'is-on' : '' }}"><i class="fa-solid fa-building"></i> Companies <b>{{ $companies->count() }}</b></a>
        <a href="{{ route('admin.companies.index', ['tab' => 'branches']) }}" class="{{ $tab === 'branches' ? 'is-on' : '' }}"><i class="fa-solid fa-code-branch"></i> Branches &amp; GSTINs <b>{{ $branches->count() }}</b></a>
        <a href="{{ route('admin.companies.index', ['tab' => 'warehouses']) }}" class="{{ $tab === 'warehouses' ? 'is-on' : '' }}"><i class="fa-solid fa-warehouse"></i> Warehouses &amp; sites <b>{{ $warehouses->count() }}</b></a>
    </nav>

    {{-- ======================= Companies ======================= --}}
    @if($tab === 'companies')
        <div class="os-cards is-full">
            @foreach($companies as $c)
                @php $u = $usage[$c->id] ?? []; @endphp
                <article class="os-card">
                    <div class="os-card-head">
                        <span class="os-avatar">{{ $c->code }}</span>
                        <div class="flex-grow-1">
                            <h3>{{ $c->legal_name }}</h3>
                            <div class="os-muted">{{ $c->business_line ?: ($c->trade_name ?: '—') }}</div>
                        </div>
                        <div class="d-flex flex-column align-items-end gap-1">
                            @if($c->is_default)<span class="os-pill is-brand">Default</span>@endif
                            <span class="os-pill is-{{ $c->status }}">{{ ucfirst($c->status) }}</span>
                        </div>
                    </div>
                    <dl class="os-kv">
                        <dt>PAN</dt><dd>{!! $c->pan ? '<span class="os-code">' . e($c->pan) . '</span>' : '—' !!}</dd>
                        <dt>CIN</dt><dd>{{ $c->cin ?: '—' }}</dd>
                        <dt>Invoice prefix</dt><dd>{!! $c->invoice_prefix ? '<span class="os-code">' . e($c->invoice_prefix) . '</span>' : '—' !!}</dd>
                        <dt>Contact</dt><dd>{{ collect([$c->email, $c->phone])->filter()->implode(' · ') ?: '—' }}</dd>
                        <dt>Address</dt><dd class="os-kv-wide">{{ collect([$c->address, $c->state, $c->pincode])->filter()->implode(', ') ?: '—' }}</dd>
                    </dl>
                    <div class="os-stat-row">
                        <span><b>{{ $c->branches_count }}</b> branches</span>
                        <span><b>{{ $c->warehouses_count }}</b> locations</span>
                        <span><b>{{ $u['projects'] ?? 0 }}</b> projects</span>
                        <span><b>{{ $u['invoices'] ?? 0 }}</b> invoices</span>
                        <span><b>{{ $u['purchase_orders'] ?? 0 }}</b> POs</span>
                    </div>
                    <div class="os-card-foot">
                        @if($canEdit)
                            <button class="ins-btn" data-bs-toggle="modal" data-bs-target="#companyModal" data-mode="edit"
                                    data-record="{{ json_encode($c->only(['id','code','legal_name','trade_name','entity_type','business_line','pan','cin','email','phone','address','state','pincode','invoice_prefix','is_default','status'])) }}">
                                <i class="fa-solid fa-pen"></i> Edit</button>
                        @endif
                        <a class="ins-btn" href="{{ route('admin.companies.index', ['tab' => 'branches']) }}"><i class="fa-solid fa-code-branch"></i> Branches</a>
                        @if($canDelete && !$c->is_default)
                            <form method="POST" action="{{ route('admin.companies.destroy', $c) }}" class="ms-auto m-0" onsubmit="return confirm('Remove {{ $c->legal_name }}?')">
                                @csrf @method('DELETE')<button class="ins-btn os-btn-danger"><i class="fa-regular fa-trash-can"></i></button>
                            </form>
                        @endif
                    </div>
                </article>
            @endforeach
        </div>
        <p class="ins-foot-note mt-3"><i class="fa-solid fa-circle-info"></i> When there is more than one company, a switcher appears in the header.
            Choosing a company narrows every list to that entity and stamps new records with it.</p>
    @endif

    {{-- ======================= Branches ======================= --}}
    @if($tab === 'branches')
        <x-ins.panel :flush="true">
            <div class="ins-table-wrap">
                <table class="ins-table">
                    <thead><tr><th>Branch</th><th>Company</th><th>GSTIN</th><th>State</th><th>Address</th><th>Locations</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                    @forelse($branches as $b)
                        <tr>
                            <td><span class="os-code">{{ $b->code }}</span> <b>{{ $b->name }}</b> @if($b->is_head_office)<span class="os-pill is-brand ms-1">Head office</span>@endif</td>
                            <td>{{ $b->company?->code }} · {{ $b->company?->displayName() }}</td>
                            <td>{!! $b->gstin ? '<span class="os-code">' . e($b->gstin) . '</span>' : '<span class="os-muted">Not registered</span>' !!}</td>
                            <td>{{ $states[$b->state] ?? $b->state }}</td>
                            <td class="os-muted">{{ \Illuminate\Support\Str::limit(collect([$b->address, $b->pincode])->filter()->implode(', '), 60) ?: '—' }}</td>
                            <td>{{ $b->warehouses_count }}</td>
                            <td><span class="os-pill is-{{ $b->status }}">{{ ucfirst($b->status) }}</span></td>
                            <td class="text-end text-nowrap">
                                @if($canEdit)
                                    <button class="os-icon-btn" title="Edit" data-bs-toggle="modal" data-bs-target="#branchModal" data-mode="edit"
                                            data-record="{{ json_encode($b->only(['id','company_id','code','name','gstin','state','address','pincode','phone','is_head_office','status'])) }}"><i class="fa-solid fa-pen"></i></button>
                                @endif
                                @if($canDelete)
                                    <form method="POST" action="{{ route('admin.branches.destroy', $b) }}" class="d-inline" onsubmit="return confirm('Remove branch {{ $b->name }}?')">
                                        @csrf @method('DELETE')<button class="os-icon-btn" title="Remove"><i class="fa-regular fa-trash-can"></i></button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8"><div class="ins-empty">No branches yet.</div></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </x-ins.panel>
        <p class="ins-foot-note mt-3"><i class="fa-solid fa-circle-info"></i> Each GST registration is a branch. The GSTIN's first two digits must match the branch state - this is checked when you save.</p>
    @endif

    {{-- ======================= Warehouses ======================= --}}
    @if($tab === 'warehouses')
        <x-ins.panel :flush="true">
            <div class="ins-table-wrap">
                <table class="ins-table">
                    <thead><tr><th>Location</th><th>Type</th><th>Company / branch</th><th>Project</th><th>In charge</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                    @forelse($warehouses as $w)
                        <tr>
                            <td><span class="os-code">{{ $w->code }}</span> <b>{{ $w->name }}</b> @if($w->is_default)<span class="os-pill is-brand ms-1">Default</span>@endif
                                @if($w->address)<div class="os-muted">{{ \Illuminate\Support\Str::limit($w->address, 60) }}</div>@endif</td>
                            <td><i class="fa-solid {{ $typeIcon[$w->type] ?? 'fa-box' }} me-1" style="color:var(--ins-brand)"></i> {{ \App\Models\Warehouse::TYPES[$w->type] ?? $w->type }}</td>
                            <td>{{ $w->company?->code }}{{ $w->branch ? ' · ' . $w->branch->name : '' }}</td>
                            <td>{!! $w->project ? '<a href="' . route('admin.projects.show', $w->project_id) . '">' . e($w->project->name) . '</a>' : '<span class="os-muted">—</span>' !!}</td>
                            <td>{{ $w->manager?->name ?? '—' }}</td>
                            <td><span class="os-pill is-{{ $w->status }}">{{ ucfirst($w->status) }}</span></td>
                            <td class="text-end text-nowrap">
                                @if($canEdit)
                                    <button class="os-icon-btn" title="Edit" data-bs-toggle="modal" data-bs-target="#warehouseModal" data-mode="edit"
                                            data-record="{{ json_encode($w->only(['id','company_id','branch_id','code','name','type','project_id','address','manager_user_id','is_default','status'])) }}"><i class="fa-solid fa-pen"></i></button>
                                @endif
                                @if($canDelete && !$w->is_default)
                                    <form method="POST" action="{{ route('admin.warehouses.destroy', $w) }}" class="d-inline" onsubmit="return confirm('Remove {{ $w->name }}?')">
                                        @csrf @method('DELETE')<button class="os-icon-btn" title="Remove"><i class="fa-regular fa-trash-can"></i></button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7"><div class="ins-empty">No locations yet.</div></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </x-ins.panel>
        <p class="ins-foot-note mt-3"><i class="fa-solid fa-circle-info"></i> Site stores are linked to their project so material issued to site can be tracked against it.</p>
    @endif
</x-ins.page>

{{-- ======================= Modals ======================= --}}
<div class="modal fade" id="companyModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <form method="POST" class="modal-content" data-create="{{ route('admin.companies.store') }}" data-update="{{ route('admin.companies.update', '__ID__') }}">
            @csrf <input type="hidden" name="_method" value="POST">
            <div class="modal-header"><h5 class="modal-title" data-title-create="Add company" data-title-edit="Edit company">Company</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-3"><label class="form-label">Code *</label><input name="code" class="form-control" maxlength="10" required placeholder="CW02"></div>
                    <div class="col-md-9"><label class="form-label">Legal name *</label><input name="legal_name" class="form-control" required></div>
                    <div class="col-md-6"><label class="form-label">Trade name</label><input name="trade_name" class="form-control"></div>
                    <div class="col-md-6"><label class="form-label">Entity type</label>
                        <input name="entity_type" class="form-control" list="entity-types" placeholder="Private Limited">
                        <datalist id="entity-types"><option value="Private Limited"><option value="LLP"><option value="Partnership"><option value="Proprietorship"><option value="Public Limited"></datalist></div>
                    <div class="col-12"><label class="form-label">Business line</label><input name="business_line" class="form-control" placeholder="Turnkey interiors, retail, manufacturing…"></div>
                    <div class="col-md-4"><label class="form-label">PAN</label><input name="pan" class="form-control text-uppercase" maxlength="10"></div>
                    <div class="col-md-4"><label class="form-label">CIN</label><input name="cin" class="form-control text-uppercase" maxlength="21"></div>
                    <div class="col-md-4"><label class="form-label">Invoice prefix</label><input name="invoice_prefix" class="form-control" maxlength="20" placeholder="INV-"></div>
                    <div class="col-md-6"><label class="form-label">Email</label><input type="email" name="email" class="form-control"></div>
                    <div class="col-md-6"><label class="form-label">Phone</label><input name="phone" class="form-control"></div>
                    <div class="col-12"><label class="form-label">Registered address</label><input name="address" class="form-control"></div>
                    <div class="col-md-6"><label class="form-label">State</label>
                        <select name="state" class="form-select"><option value="">—</option>@foreach($states as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
                    <div class="col-md-3"><label class="form-label">PIN code</label><input name="pincode" class="form-control" maxlength="6" inputmode="numeric"></div>
                    <div class="col-md-3"><label class="form-label">Status</label><select name="status" class="form-select"><option value="active">Active</option><option value="inactive">Inactive</option></select></div>
                    <div class="col-12"><label class="form-check"><input type="checkbox" name="is_default" value="1" class="form-check-input"> <span class="form-check-label">Default company (new records go here when no company is picked)</span></label></div>
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="ins-btn" data-bs-dismiss="modal">Cancel</button><button class="ins-btn ins-btn-primary">Save company</button></div>
        </form>
    </div>
</div>

<div class="modal fade" id="branchModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <form method="POST" class="modal-content" data-create="{{ route('admin.branches.store') }}" data-update="{{ route('admin.branches.update', '__ID__') }}">
            @csrf <input type="hidden" name="_method" value="POST">
            <div class="modal-header"><h5 class="modal-title" data-title-create="Add branch" data-title-edit="Edit branch">Branch</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6"><label class="form-label">Company *</label>
                        <select name="company_id" class="form-select" required>@foreach($companies as $c)<option value="{{ $c->id }}">{{ $c->code }} · {{ $c->legal_name }}</option>@endforeach</select></div>
                    <div class="col-md-2"><label class="form-label">Code *</label><input name="code" class="form-control" maxlength="20" required placeholder="KOL"></div>
                    <div class="col-md-4"><label class="form-label">Name *</label><input name="name" class="form-control" required placeholder="Kolkata office"></div>
                    <div class="col-md-6"><label class="form-label">GSTIN</label><input name="gstin" class="form-control text-uppercase" maxlength="15" placeholder="19AAAAA0000A1Z5"></div>
                    <div class="col-md-6"><label class="form-label">State *</label>
                        <select name="state" class="form-select" required>@foreach($states as $k => $v)<option value="{{ $k }}" @selected($k === 'WB')>{{ $v }}</option>@endforeach</select></div>
                    <div class="col-12"><label class="form-label">Address</label><input name="address" class="form-control"></div>
                    <div class="col-md-4"><label class="form-label">PIN code</label><input name="pincode" class="form-control" maxlength="6" inputmode="numeric"></div>
                    <div class="col-md-4"><label class="form-label">Phone</label><input name="phone" class="form-control"></div>
                    <div class="col-md-4"><label class="form-label">Status</label><select name="status" class="form-select"><option value="active">Active</option><option value="inactive">Inactive</option></select></div>
                    <div class="col-12"><label class="form-check"><input type="checkbox" name="is_head_office" value="1" class="form-check-input"> <span class="form-check-label">Head office of this company</span></label></div>
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="ins-btn" data-bs-dismiss="modal">Cancel</button><button class="ins-btn ins-btn-primary">Save branch</button></div>
        </form>
    </div>
</div>

<div class="modal fade" id="warehouseModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <form method="POST" class="modal-content" data-create="{{ route('admin.warehouses.store') }}" data-update="{{ route('admin.warehouses.update', '__ID__') }}">
            @csrf <input type="hidden" name="_method" value="POST">
            <div class="modal-header"><h5 class="modal-title" data-title-create="Add location" data-title-edit="Edit location">Location</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-3"><label class="form-label">Code *</label><input name="code" class="form-control" maxlength="20" required placeholder="WH-02"></div>
                    <div class="col-md-5"><label class="form-label">Name *</label><input name="name" class="form-control" required></div>
                    <div class="col-md-4"><label class="form-label">Type *</label>
                        <select name="type" class="form-select" id="wh-type">@foreach(\App\Models\Warehouse::TYPES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
                    <div class="col-md-6"><label class="form-label">Company *</label>
                        <select name="company_id" class="form-select" required>@foreach($companies as $c)<option value="{{ $c->id }}">{{ $c->code }} · {{ $c->legal_name }}</option>@endforeach</select></div>
                    <div class="col-md-6"><label class="form-label">Branch</label>
                        <select name="branch_id" class="form-select"><option value="">—</option>@foreach($branches as $b)<option value="{{ $b->id }}">{{ $b->company?->code }} · {{ $b->name }}</option>@endforeach</select></div>
                    <div class="col-md-6" id="wh-project-wrap"><label class="form-label">Project (site stores)</label>
                        <select name="project_id" class="form-select"><option value="">—</option>@foreach($projects as $p)<option value="{{ $p->id }}">{{ $p->name }} ({{ $p->project_id }})</option>@endforeach</select></div>
                    <div class="col-md-6"><label class="form-label">Person in charge</label>
                        <select name="manager_user_id" class="form-select"><option value="">—</option>@foreach($managers as $m)<option value="{{ $m->id }}">{{ $m->name }}</option>@endforeach</select></div>
                    <div class="col-12"><label class="form-label">Address</label><input name="address" class="form-control"></div>
                    <div class="col-md-4"><label class="form-label">Status</label><select name="status" class="form-select"><option value="active">Active</option><option value="inactive">Inactive</option></select></div>
                    <div class="col-md-8 d-flex align-items-end"><label class="form-check"><input type="checkbox" name="is_default" value="1" class="form-check-input"> <span class="form-check-label">Default stock location for this company</span></label></div>
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="ins-btn" data-bs-dismiss="modal">Cancel</button><button class="ins-btn ins-btn-primary">Save location</button></div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
// One handler for all three modals: blank form for "add", filled form + PUT for "edit".
document.querySelectorAll('#companyModal, #branchModal, #warehouseModal').forEach(function (modal) {
    modal.addEventListener('show.bs.modal', function (ev) {
        var btn = ev.relatedTarget, form = modal.querySelector('form'), title = modal.querySelector('.modal-title');
        var edit = btn && btn.dataset.mode === 'edit', rec = edit ? JSON.parse(btn.dataset.record) : {};
        form.reset();
        form.action = edit ? form.dataset.update.replace('__ID__', rec.id) : form.dataset.create;
        form.querySelector('[name=_method]').value = edit ? 'PUT' : 'POST';
        title.textContent = edit ? title.dataset.titleEdit : title.dataset.titleCreate;
        Object.keys(rec).forEach(function (k) {
            var el = form.elements[k];
            if (!el) return;
            if (el.type === 'checkbox') el.checked = !!rec[k]; else el.value = rec[k] === null ? '' : rec[k];
        });
        var type = form.querySelector('#wh-type');
        if (type) type.dispatchEvent(new Event('change'));
    });
});
var whType = document.getElementById('wh-type');
if (whType) whType.addEventListener('change', function () {
    document.getElementById('wh-project-wrap').style.opacity = whType.value === 'site' ? 1 : .45;
});
</script>
@endpush
