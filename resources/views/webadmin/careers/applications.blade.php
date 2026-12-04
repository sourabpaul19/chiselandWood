@extends('webadmin.layout')
@php use App\Models\JobApplication; @endphp
@section('title', 'Job applications')
@section('sub', 'CVs sent from the career page. The CV files are private and only open from here.')
@section('crumb')<a href="{{ route('webadmin.careers.index') }}">Careers</a> / Applications @endsection

@section('content')
<form class="filters" method="GET">
    <select class="in" name="job" onchange="this.form.submit()"><option value="">All openings</option>@foreach($jobs as $j)<option value="{{ $j->id }}" @selected((string) request('job') === (string) $j->id)>{{ $j->title }}</option>@endforeach</select>
    <select class="in" name="status" onchange="this.form.submit()"><option value="">Any status</option>@foreach(JobApplication::STATUSES as $k => $l)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $l }}</option>@endforeach</select>
</form>
<div class="t-wrap">
    <table class="t">
        <thead><tr><th>Received</th><th>Applicant</th><th>For</th><th>CV</th><th style="min-width:300px">Status</th></tr></thead>
        <tbody>
        @forelse($apps as $a)
            <tr>
                <td class="small">{{ $a->created_at->format('d M Y') }}<div class="muted">{{ $a->created_at->diffForHumans() }}</div></td>
                <td><b style="color:var(--ink);font-weight:500">{{ $a->name }}</b><div class="small"><a href="mailto:{{ $a->email }}">{{ $a->email }}</a> · <a href="tel:{{ $a->phone }}">{{ $a->phone }}</a></div>
                    @if($a->message)<div class="muted small" style="max-width:420px">{{ \Illuminate\Support\Str::limit($a->message, 200) }}</div>@endif</td>
                <td>{{ $a->opening?->title ?? 'General application' }}</td>
                <td>@if($a->resume)<a class="b sm" href="{{ route('webadmin.careers.applications.cv', $a) }}"><i class="fa-solid fa-download"></i> CV</a>@endif</td>
                <td>
                    <form method="POST" action="{{ route('webadmin.careers.applications.update', $a) }}" class="grid" style="gap:6px">@csrf @method('PUT')
                        <div style="display:flex;gap:6px"><select class="in" name="status">@foreach(JobApplication::STATUSES as $k => $l)<option value="{{ $k }}" @selected($a->status === $k)>{{ $l }}</option>@endforeach</select><button class="b sm">Save</button></div>
                        <input class="in" name="notes" value="{{ $a->notes }}" placeholder="Note (optional)">
                    </form>
                </td>
            </tr>
        @empty
            <tr><td colspan="5"><div class="empty">No applications yet.</div></td></tr>
        @endforelse
        </tbody>
    </table>
</div>
@if($apps->hasPages())<div class="pager">{{ $apps->links() }}</div>@endif
@endsection
