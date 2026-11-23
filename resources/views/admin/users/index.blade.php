@extends('layouts.admin')
@section('title', 'Users & access')

@section('content')
@php
    $canCreate = auth()->user()->hasPermission('users.create');
    $canEdit = auth()->user()->hasPermission('users.edit');
    $tabs = ['team' => ['Back office', 'fa-user-shield', $counts['admin'] ?? 0], 'staff' => ['Staff portal', 'fa-id-badge', $counts['staff'] ?? 0],
        'client' => ['Clients', 'fa-user-tie', $counts['client'] ?? 0], 'vendor' => ['Contractors', 'fa-hard-hat', $counts['vendor'] ?? 0],
        'inventory_vendor' => ['Suppliers', 'fa-truck-field', $counts['inventory_vendor'] ?? 0]];
@endphp
<x-ins.page title="Users & access" eyebrow="Setup" :printable="false"
            subtitle="Who can sign in, what they are allowed to do, and which company they work in by default.">
    <x-slot:actions>
        <a href="{{ route('admin.roles.index') }}" class="ins-btn"><i class="fa-solid fa-table-cells"></i> Roles &amp; permissions</a>
        @if($canCreate && $tab === 'team')
            <button class="ins-btn ins-btn-primary" data-bs-toggle="modal" data-bs-target="#userModal" data-mode="create"><i class="fa-solid fa-user-plus"></i> Add team member</button>
        @endif
    </x-slot:actions>

    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    <nav class="os-tabs">
        @foreach($tabs as $k => [$label, $icon, $n])
            <a href="{{ route('admin.users.index', ['tab' => $k]) }}" class="{{ $tab === $k ? 'is-on' : '' }}"><i class="fa-solid {{ $icon }}"></i> {{ $label }} <b>{{ $n }}</b></a>
        @endforeach
    </nav>

    @if($tab === 'team')
        <div class="ins-grid ins-g-4">
            @foreach($roles->sortByDesc('users_count')->take(4) as $r)
                <x-ins.kpi :label="$r->name" :value="$r->users_count" :icon="$r->is_super ? 'fa-crown' : 'fa-user-gear'" :tone="$loop->first ? 'hero' : null"
                           :href="route('admin.users.index', ['access_role' => $r->id])">
                    <span>{{ \Illuminate\Support\Str::limit($r->description, 48) }}</span>
                </x-ins.kpi>
            @endforeach
        </div>
    @endif

    <x-ins.panel :flush="true">
        <x-slot:head>
            <form method="GET" class="os-filters">
                <input type="hidden" name="tab" value="{{ $tab }}">
                <input type="search" name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Name or email">
                @if($tab === 'team')
                    <select name="access_role" class="form-select form-select-sm">
                        <option value="">All roles</option>
                        @foreach($roles as $r)<option value="{{ $r->id }}" @selected(request('access_role') == $r->id)>{{ $r->name }}</option>@endforeach
                    </select>
                @endif
                <button class="ins-btn"><i class="fa-solid fa-magnifying-glass"></i></button>
            </form>
        </x-slot:head>
        <div class="ins-table-wrap">
            <table class="ins-table">
                <thead><tr><th>Name</th><th>Email</th>@if($tab === 'team')<th>Role</th><th>Employee</th><th>Default company</th>@endif<th>Last sign-in</th><th>Status</th><th></th></tr></thead>
                <tbody>
                @forelse($users as $u)
                    <tr>
                        <td><b>{{ $u->name }}</b> @if($u->id === auth()->id())<span class="os-pill is-info ms-1">You</span>@endif
                            @if($u->must_change_password)<div class="os-muted"><i class="fa-solid fa-key"></i> must set own password</div>@endif</td>
                        <td>{{ $u->email }}</td>
                        @if($tab === 'team')
                            <td>@if($u->accessRole)<span class="os-pill {{ $u->accessRole->is_super ? 'is-brand' : 'is-info' }}">{{ $u->accessRole->name }}</span>@else<span class="os-pill is-neg">No role - no access</span>@endif</td>
                            <td>@if($u->staff)<a href="{{ route('admin.hr.employee', $u->staff->id) }}" class="os-pill is-pos" title="{{ $u->staff->designation }}">{{ $u->staff->staff_id }}</a>
                                @else<span class="os-muted" title="No employee record: no payroll, leave or attendance (fine for system or outside accounts)">not an employee</span>@endif</td>
                            <td>{{ $u->defaultCompany?->code ?? '—' }}</td>
                        @endif
                        <td class="os-muted">{{ isset($lastLogin[$u->id]) ? \Carbon\Carbon::parse($lastLogin[$u->id])->diffForHumans() : 'not since tracking began' }}</td>
                        <td><span class="os-pill is-{{ $u->status }}">{{ ucfirst($u->status) }}</span></td>
                        <td class="text-end">
                            @if($tab === 'team' && $canEdit)
                                <button class="os-icon-btn" title="Edit" data-bs-toggle="modal" data-bs-target="#userModal" data-mode="edit"
                                        data-record="{{ json_encode($u->only(['id', 'name', 'email', 'access_role_id', 'default_company_id', 'status'])) }}"><i class="fa-solid fa-pen"></i></button>
                            @elseif($tab === 'client' && $u->client)
                                <a class="os-icon-btn" href="{{ route('admin.clients.show', $u->client->id) }}" title="Open client"><i class="fa-solid fa-arrow-right"></i></a>
                            @elseif($tab === 'vendor' && $u->vendor)
                                <a class="os-icon-btn" href="{{ route('admin.vendors.show', $u->vendor->id) }}" title="Open contractor"><i class="fa-solid fa-arrow-right"></i></a>
                            @elseif($tab === 'staff' && $u->staff)
                                <a class="os-icon-btn" href="{{ route('admin.staff.show', $u->staff->id) }}" title="Open staff record"><i class="fa-solid fa-arrow-right"></i></a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7"><div class="ins-empty">No users here.</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </x-ins.panel>
    <div class="mt-3">{{ $users->links() }}</div>
    @if($tab !== 'team')
        <p class="ins-foot-note"><i class="fa-solid fa-circle-info"></i> Portal logins are created from the client, contractor, supplier and staff pages. Their access is fixed to their own portal.</p>
    @endif
</x-ins.page>

<div class="modal fade" id="userModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" class="modal-content" data-create="{{ route('admin.users.store') }}" data-update="{{ route('admin.users.update', '__ID__') }}" autocomplete="off">
            @csrf <input type="hidden" name="_method" value="POST">
            <div class="modal-header"><h5 class="modal-title" data-title-create="Add team member" data-title-edit="Edit team member">User</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-12"><label class="form-label">Full name *</label><input name="name" class="form-control" required></div>
                    <div class="col-12"><label class="form-label">Email (sign-in) *</label><input type="email" name="email" class="form-control" required autocomplete="off"></div>
                    <div class="col-md-6"><label class="form-label">Role *</label>
                        <select name="access_role_id" class="form-select" required>
                            <option value="">Choose…</option>
                            @foreach($roles as $r)<option value="{{ $r->id }}">{{ $r->name }}</option>@endforeach
                        </select></div>
                    <div class="col-md-6"><label class="form-label">Default company</label>
                        <select name="default_company_id" class="form-select">@foreach($companies as $c)<option value="{{ $c->id }}">{{ $c->code }} · {{ $c->displayName() }}</option>@endforeach</select></div>
                    <div class="col-md-6 edit-only"><label class="form-label">Status</label><select name="status" class="form-select"><option value="active">Active</option><option value="inactive">Inactive</option></select></div>
                    <div class="col-12"><label class="form-label"><span class="create-only">Temporary password *</span><span class="edit-only">Reset password</span></label>
                        <input type="password" name="password" class="form-control" autocomplete="new-password" minlength="8">
                        <div class="form-text"><span class="create-only">At least 8 characters with letters and numbers. </span><span class="edit-only">Leave blank to keep the current password. </span>They will be asked to choose their own on next sign-in.</div></div>
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="ins-btn" data-bs-dismiss="modal">Cancel</button><button class="ins-btn ins-btn-primary">Save</button></div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    var modal = document.getElementById('userModal');
    if (!modal) return;
    modal.addEventListener('show.bs.modal', function (ev) {
        var btn = ev.relatedTarget, form = modal.querySelector('form'), title = modal.querySelector('.modal-title');
        var edit = btn && btn.dataset.mode === 'edit', rec = edit ? JSON.parse(btn.dataset.record) : {};
        form.reset();
        form.action = edit ? form.dataset.update.replace('__ID__', rec.id) : form.dataset.create;
        form.querySelector('[name=_method]').value = edit ? 'PUT' : 'POST';
        title.textContent = edit ? title.dataset.titleEdit : title.dataset.titleCreate;
        form.elements.password.required = !edit;
        modal.querySelectorAll('.edit-only').forEach(function (el) { el.style.display = edit ? '' : 'none'; });
        modal.querySelectorAll('.create-only').forEach(function (el) { el.style.display = edit ? 'none' : ''; });
        Object.keys(rec).forEach(function (k) { if (form.elements[k]) form.elements[k].value = rec[k] === null ? '' : rec[k]; });
    });
})();
</script>
@endpush
