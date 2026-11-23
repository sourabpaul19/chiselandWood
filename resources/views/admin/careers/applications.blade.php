@extends('layouts.admin')
@section('title', 'Job applications')

@section('content')
@php use App\Models\JobApplication; $canEdit = auth()->user()->hasPermission('hr.edit'); @endphp
<x-ins.page title="Job applications" eyebrow="People · HR · Careers" :printable="false" subtitle="CVs sent from the website's career page.">
    <x-slot:actions><a class="ins-btn" href="{{ route('admin.careers.index') }}">Openings</a></x-slot:actions>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif

    <form method="GET" class="d-flex flex-wrap gap-2 mb-3">
        <select name="job" class="form-select form-select-sm" style="max-width:260px" onchange="this.form.submit()"><option value="">All openings</option>@foreach($jobs as $j)<option value="{{ $j->id }}" @selected((string) request('job') === (string) $j->id)>{{ $j->title }}</option>@endforeach</select>
        <div class="ins-chips">
            <a class="ins-chip {{ request('status') ? '' : 'is-active' }}" href="{{ route('admin.careers.applications', request()->only('job')) }}">All</a>
            @foreach(JobApplication::STATUSES as $k => $l)<a class="ins-chip {{ request('status') === $k ? 'is-active' : '' }}" href="{{ route('admin.careers.applications', ['status' => $k] + request()->only('job')) }}">{{ $l }}</a>@endforeach
        </div>
    </form>

    <x-ins.panel title="Applications" :flush="true">
        <table class="ins-table">
            <thead><tr><th>Received</th><th>Applicant</th><th>For</th><th>CV</th><th>Status</th></tr></thead>
            <tbody>
            @forelse($apps as $a)
                <tr>
                    <td class="text-nowrap">{{ $a->created_at->format('d M Y') }}<div class="os-muted small">{{ $a->created_at->diffForHumans() }}</div></td>
                    <td><b>{{ $a->name }}</b><div class="small"><a href="mailto:{{ $a->email }}">{{ $a->email }}</a> · <a href="tel:{{ $a->phone }}">{{ $a->phone }}</a></div>
                        @if($a->message)<div class="os-muted small" style="max-width:420px">{{ \Illuminate\Support\Str::limit($a->message, 200) }}</div>@endif</td>
                    <td>{{ $a->opening?->title ?? 'General application' }}</td>
                    <td>@if($a->resume)<a class="ins-btn ins-btn-sm" href="{{ route('admin.careers.applications.resume', $a) }}"><i class="fa-solid fa-download"></i> CV</a>@endif</td>
                    <td style="min-width:260px">
                        @if($canEdit)
                            <form method="POST" action="{{ route('admin.careers.applications.update', $a) }}" class="d-grid gap-1">@csrf @method('PUT')
                                <div class="d-flex gap-1"><select name="status" class="form-select form-select-sm">@foreach(JobApplication::STATUSES as $k => $l)<option value="{{ $k }}" @selected($a->status === $k)>{{ $l }}</option>@endforeach</select>
                                    <button class="ins-btn ins-btn-sm">Save</button></div>
                                <input name="notes" class="form-control form-control-sm" value="{{ $a->notes }}" placeholder="Note (optional)">
                            </form>
                            @if($a->handler)<div class="os-muted small">by {{ $a->handler->name }}</div>@endif
                        @else
                            <span class="os-pill is-{{ JobApplication::TONES[$a->status] ?? 'muted' }}">{{ JobApplication::STATUSES[$a->status] ?? $a->status }}</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="5"><div class="ins-empty">No applications yet.</div></td></tr>
            @endforelse
            </tbody>
        </table>
    </x-ins.panel>
    @if($apps->hasPages())<div class="mt-3">{{ $apps->links() }}</div>@endif
</x-ins.page>
@endsection
