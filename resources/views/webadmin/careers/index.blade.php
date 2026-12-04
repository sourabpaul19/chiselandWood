@extends('webadmin.layout')
@section('title', 'Careers')
@section('sub', 'Open positions on the career page, and the applications they bring in.')
@section('actions')
    <a class="b" href="{{ route('webadmin.careers.applications') }}"><i class="fa-regular fa-file-lines"></i> Applications @if($newApps)<span class="pill warn">{{ $newApps }} new</span>@endif</a>
    <a class="b gold" href="{{ route('webadmin.careers.create') }}"><i class="fa-solid fa-plus"></i> New opening</a>
@endsection

@section('content')
<div class="t-wrap">
    <table class="t">
        <thead><tr><th>Role</th><th>Department</th><th>Location</th><th>Type</th><th>Status</th><th>Applications</th><th></th></tr></thead>
        <tbody>
        @forelse($jobs as $j)
            <tr>
                <td><a href="{{ route('webadmin.careers.edit', $j) }}"><b style="color:var(--ink);font-weight:500">{{ $j->title }}</b></a>@if($j->experience)<div class="muted small">{{ $j->experience }}</div>@endif</td>
                <td>{{ $j->department ?: '—' }}</td><td>{{ $j->location ?: '—' }}</td><td>{{ $j->employment_type }}</td>
                <td>@if($j->is_open)<span class="pill live">Open</span>@else<span class="pill">Closed</span>@endif</td>
                <td><a href="{{ route('webadmin.careers.applications', ['job' => $j->id]) }}">{{ $j->applications_count }}</a> @if($j->new_count)<span class="pill warn">{{ $j->new_count }} new</span>@endif</td>
                <td style="text-align:right;white-space:nowrap">@if($j->is_open)<a class="b sm" href="{{ route('web.job', $j->slug) }}" target="_blank" rel="noopener"><i class="fa-solid fa-arrow-up-right-from-square"></i></a>@endif <a class="b sm" href="{{ route('webadmin.careers.edit', $j) }}">Edit</a></td>
            </tr>
        @empty
            <tr><td colspan="7"><div class="empty">No openings yet.</div></td></tr>
        @endforelse
        </tbody>
    </table>
</div>
@endsection
