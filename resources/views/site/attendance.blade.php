@extends(\App\Support\SiteAccess::layout())
@section('title', 'Attendance · ' . $project->name)

@section('content')
@php
    $daysIn = $month->daysInMonth;
    $canMark = \App\Support\SiteAccess::can(auth()->user(), $project, 'site.approve');
@endphp
<x-ins.page title="Site attendance" :eyebrow="$project->name" :printable="true" :subtitle="$month->format('F Y') . ' · checked in on the phone with location; manual entries are marked M'">
    <x-slot:actions>
        <form method="GET" class="m-0"><input type="month" name="month" value="{{ $month->format('Y-m') }}" class="form-control" onchange="this.form.submit()"></form>
    </x-slot:actions>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
    @include('site._nav', ['active' => 'attendance'])

    <x-ins.panel :flush="true">
        <div class="ins-table-wrap">
            <table class="ins-table" style="font-size:12px">
                <thead><tr><th>Person</th>@for($d = 1; $d <= $daysIn; $d++)<th class="text-center" style="padding:6px 3px">{{ $d }}</th>@endfor<th class="text-end">Days</th></tr></thead>
                <tbody>
                @forelse($team as $u)
                    @php $g = $grid[$u->id] ?? collect(); @endphp
                    <tr><td class="text-nowrap fw-semibold">{{ $u->name }}</td>
                        @for($d = 1; $d <= $daysIn; $d++)
                            @php $c = $g[$d] ?? null; @endphp
                            <td class="text-center" style="padding:6px 3px" title="{{ $c ? ($c->check_in_at?->timezone('Asia/Kolkata')->format('h:i A') . ($c->check_out_at ? ' - ' . $c->check_out_at->timezone('Asia/Kolkata')->format('h:i A') : '') . ($c->lat ? ' · GPS ±' . $c->accuracy_m . 'm' : '') . ($c->note ? ' · ' . $c->note : '')) : '' }}">
                                @if($c)<span class="{{ $c->method === 'manual' ? 'ins-warn' : 'ins-pos' }} fw-semibold">{{ $c->method === 'manual' ? 'M' : '✓' }}</span>@elseif($month->copy()->day($d)->isSunday())<span class="os-muted">·</span>@endif
                            </td>
                        @endfor
                        <td class="text-end fw-semibold">{{ $g->count() }}</td></tr>
                @empty
                    <tr><td colspan="{{ $daysIn + 2 }}"><div class="ins-empty">No team assigned.</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </x-ins.panel>

    <div class="ins-grid ins-g-main" style="align-items:start">
        <x-ins.panel title="Check-ins this month" :flush="true">
            <table class="ins-table"><thead><tr><th>Date</th><th>Person</th><th>In</th><th>Out</th><th class="text-end">Hours</th><th>Location</th></tr></thead><tbody>
            @forelse($rows->sortByDesc('work_date')->take(40) as $c)
                <tr><td>{{ $c->work_date->format('d M') }}</td><td>{{ $c->user?->name }}</td><td>{{ $c->check_in_at?->timezone('Asia/Kolkata')->format('h:i A') }}</td>
                    <td>{{ $c->check_out_at?->timezone('Asia/Kolkata')->format('h:i A') ?? '—' }}</td><td class="text-end">{{ $c->hours() ?? '—' }}</td>
                    <td>@if($c->lat)<a href="https://www.google.com/maps?q={{ $c->lat }},{{ $c->lng }}" target="_blank" rel="noopener">Map ±{{ $c->accuracy_m }}m</a>@elseif($c->method === 'manual')<span class="ins-warn">Manual - {{ $c->marker?->name }}: {{ $c->note }}</span>@else<span class="os-muted">not shared</span>@endif</td></tr>
            @empty
                <tr><td colspan="6"><div class="ins-empty">No check-ins this month.</div></td></tr>
            @endforelse
            </tbody></table>
        </x-ins.panel>
        @if($canMark)
            <x-ins.panel title="Mark attendance manually" sub="Only when someone could not check in on the phone - the reason is kept">
                <form method="POST" action="{{ route('site.attendance.mark', $project) }}" class="d-grid gap-2">@csrf
                    <select name="user_id" class="form-select">@foreach($team as $u)<option value="{{ $u->id }}">{{ $u->name }}</option>@endforeach</select>
                    <input type="date" name="work_date" class="form-control" max="{{ today()->toDateString() }}" value="{{ today()->toDateString() }}">
                    <input name="note" class="form-control" required maxlength="255" placeholder="Reason, e.g. phone battery dead">
                    <button class="ins-btn">Mark present</button></form>
            </x-ins.panel>
        @endif
    </div>
</x-ins.page>
@endsection
