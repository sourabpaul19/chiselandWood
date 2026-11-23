@extends('layouts.admin')
@section('title', 'Careers')

@section('content')
@php $u = auth()->user(); @endphp
<x-ins.page title="Careers" eyebrow="People · HR" :printable="false" subtitle="Open positions shown on the website's career page, and the applications they bring in.">
    <x-slot:actions>
        <a class="ins-btn" href="{{ route('admin.careers.applications') }}"><i class="fa-regular fa-file-lines"></i> Applications @if($newApps)<span class="os-pill is-warn">{{ $newApps }} new</span>@endif</a>
        <a class="ins-btn" href="{{ route('web.careers') }}" target="_blank" rel="noopener"><i class="fa-solid fa-arrow-up-right-from-square"></i> Career page</a>
        @if($u->hasPermission('hr.create'))<a class="ins-btn ins-btn-primary" href="{{ route('admin.careers.create') }}"><i class="fa-solid fa-plus"></i> New opening</a>@endif
    </x-slot:actions>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif

    <x-ins.panel title="Openings" :flush="true">
        <table class="ins-table">
            <thead><tr><th>Role</th><th>Department</th><th>Location</th><th>Type</th><th>Status</th><th class="text-end">Applications</th><th></th></tr></thead>
            <tbody>
            @forelse($jobs as $j)
                <tr>
                    <td><b>{{ $j->title }}</b>@if($j->experience)<div class="os-muted small">{{ $j->experience }}</div>@endif</td>
                    <td>{{ $j->department ?: '—' }}</td>
                    <td>{{ $j->location ?: '—' }}</td>
                    <td>{{ $j->employment_type }}</td>
                    <td>@if($j->is_open)<span class="os-pill is-pos">open</span>@else<span class="os-pill is-muted">closed</span>@endif</td>
                    <td class="text-end"><a href="{{ route('admin.careers.applications', ['job' => $j->id]) }}">{{ $j->applications_count }}</a>@if($j->new_count) <span class="os-pill is-warn">{{ $j->new_count }} new</span>@endif</td>
                    <td class="text-end text-nowrap">
                        @if($j->is_open)<a class="ins-btn ins-btn-sm" href="{{ route('web.job', $j->slug) }}" target="_blank" rel="noopener" title="Open on the website"><i class="fa-solid fa-arrow-up-right-from-square"></i></a>@endif
                        @if($u->hasPermission('hr.edit'))<a class="ins-btn ins-btn-sm" href="{{ route('admin.careers.edit', $j) }}">Edit</a>@endif
                        @if($u->hasPermission('hr.delete'))<form method="POST" action="{{ route('admin.careers.destroy', $j) }}" class="d-inline" onsubmit="return confirm('Remove this opening? Its applications are kept.')">@csrf @method('DELETE')<button class="ins-btn ins-btn-sm"><i class="fa-regular fa-trash-can"></i></button></form>@endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7"><div class="ins-empty">No openings yet.</div></td></tr>
            @endforelse
            </tbody>
        </table>
    </x-ins.panel>
</x-ins.page>
@endsection
