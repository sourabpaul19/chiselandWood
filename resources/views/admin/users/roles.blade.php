@extends('layouts.admin')
@section('title', 'Roles & permissions')

@section('content')
@php
    $canEdit = auth()->user()->hasPermission('users.edit');
    $actionLabels = ['view' => 'See', 'create' => 'Add', 'edit' => 'Change', 'delete' => 'Delete', 'approve' => 'Approve'];
@endphp
<x-ins.page title="Roles & permissions" eyebrow="Setup" :printable="true"
            subtitle="Each back-office user has one role. Tick what the role may do in each module - pages and buttons it cannot use are hidden or blocked.">
    <x-slot:actions>
        <a href="{{ route('admin.users.index') }}" class="ins-btn"><i class="fa-solid fa-users"></i> Users</a>
        @if(auth()->user()->hasPermission('users.create'))
            <button class="ins-btn ins-btn-primary" data-bs-toggle="modal" data-bs-target="#roleModal"><i class="fa-solid fa-plus"></i> New role</button>
        @endif
    </x-slot:actions>

    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    <div class="ins-grid" style="grid-template-columns: minmax(220px, 280px) 1fr; align-items:start">
        <x-ins.panel title="Roles" class="no-print">
            <nav class="os-role-list">
                @foreach($roles as $r)
                    <a href="{{ route('admin.roles.index', ['role' => $r->id]) }}" class="{{ $current?->id === $r->id ? 'is-on' : '' }}">
                        <span>@if($r->is_super)<i class="fa-solid fa-crown me-1" style="color:var(--ins-warn)"></i>@endif{{ $r->name }}</span>
                        <small>{{ $r->users_count }} {{ \Illuminate\Support\Str::plural('user', $r->users_count) }}</small>
                    </a>
                @endforeach
            </nav>
        </x-ins.panel>

        @if($current)
            <form method="POST" action="{{ route('admin.roles.update', $current) }}">
                @csrf @method('PUT')
                <x-ins.panel :title="$current->name" :sub="$current->is_super ? 'Full control of everything - cannot be limited.' : count($granted) . ' permissions granted'" :flush="true">
                    <x-slot:head>
                        <div class="d-flex gap-2 no-print">
                            @if(!$current->is_system && $canEdit && !$current->users_count)
                                <button form="delete-role" class="ins-btn os-btn-danger"><i class="fa-regular fa-trash-can"></i> Remove role</button>
                            @endif
                            @if(!$current->is_super && $canEdit)
                                <button class="ins-btn ins-btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save permissions</button>
                            @endif
                        </div>
                    </x-slot:head>
                    @unless($current->is_super)
                        <div class="row g-2 px-3 pt-3">
                            <div class="col-md-4"><label class="form-label small">Role name</label><input name="name" value="{{ $current->name }}" class="form-control form-control-sm" @disabled(!$canEdit) required></div>
                            <div class="col-md-8"><label class="form-label small">Description</label><input name="description" value="{{ $current->description }}" class="form-control form-control-sm" @disabled(!$canEdit)></div>
                        </div>
                    @endunless
                    <div class="ins-table-wrap mt-2">
                        <table class="os-matrix">
                            <thead>
                            <tr><th>Module</th>
                                @foreach($actions as $a)<th>{{ $actionLabels[$a] }}</th>@endforeach
                                @unless($current->is_super)<th class="no-print">All</th>@endunless
                            </tr>
                            </thead>
                            <tbody>
                            @foreach($modules as $key => $m)
                                <tr>
                                    <td>{{ $m['label'] }}</td>
                                    @foreach($actions as $a)
                                        <td>
                                            @if(in_array($a, $m['actions'], true))
                                                <input type="checkbox" name="perms[]" value="{{ $key }}.{{ $a }}" aria-label="{{ $m['label'] }} - {{ $actionLabels[$a] }}"
                                                       data-row="{{ $key }}" data-action="{{ $a }}"
                                                       @checked($current->is_super || isset($granted["$key.$a"])) @disabled($current->is_super || !$canEdit)>
                                            @else
                                                <span class="na">—</span>
                                            @endif
                                        </td>
                                    @endforeach
                                    @unless($current->is_super)
                                        <td class="no-print"><button type="button" class="os-icon-btn row-all" data-row="{{ $key }}" title="Tick / untick all" @disabled(!$canEdit)><i class="fa-solid fa-check-double"></i></button></td>
                                    @endunless
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                </x-ins.panel>
            </form>
            @if(!$current->is_system)
                <form id="delete-role" method="POST" action="{{ route('admin.roles.destroy', $current) }}" onsubmit="return confirm('Remove role {{ $current->name }}?')">@csrf @method('DELETE')</form>
            @endif
        @endif
    </div>
    <p class="ins-foot-note mt-3"><i class="fa-solid fa-circle-info"></i> Ticking Add, Change, Delete or Approve also gives See for that module.
        Every permission change is written to the audit log.</p>
</x-ins.page>

<div class="modal fade" id="roleModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="{{ route('admin.roles.store') }}" class="modal-content">
            @csrf
            <div class="modal-header"><h5 class="modal-title">New role</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-12"><label class="form-label">Name *</label><input name="name" class="form-control" required placeholder="Site Supervisor"></div>
                    <div class="col-12"><label class="form-label">Description</label><input name="description" class="form-control"></div>
                    <div class="col-12"><label class="form-label">Start with the permissions of</label>
                        <select name="copy_from" class="form-select"><option value="">Nothing (blank)</option>@foreach($roles as $r)<option value="{{ $r->id }}">{{ $r->name }}</option>@endforeach</select></div>
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="ins-btn" data-bs-dismiss="modal">Cancel</button><button class="ins-btn ins-btn-primary">Create role</button></div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.querySelectorAll('.row-all').forEach(function (btn) {
    btn.addEventListener('click', function () {
        var boxes = document.querySelectorAll('input[data-row="' + btn.dataset.row + '"]');
        var allOn = Array.prototype.every.call(boxes, function (b) { return b.checked; });
        boxes.forEach(function (b) { b.checked = !allOn; });
    });
});
// Ticking any action ticks "See"; unticking "See" clears the row.
document.querySelectorAll('.os-matrix input[type=checkbox]').forEach(function (box) {
    box.addEventListener('change', function () {
        var view = document.querySelector('input[data-row="' + box.dataset.row + '"][data-action="view"]');
        if (box.checked && view) view.checked = true;
        if (!box.checked && box.dataset.action === 'view') {
            document.querySelectorAll('input[data-row="' + box.dataset.row + '"]').forEach(function (b) { b.checked = false; });
        }
    });
});
</script>
@endpush
