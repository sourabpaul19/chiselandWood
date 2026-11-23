@extends('layouts.admin')
@section('title', 'Audit log')

@section('content')
@php
    $fmt = function ($v) {
        if (is_null($v) || $v === '') return '∅';
        if (is_bool($v)) return $v ? 'yes' : 'no';
        if (is_array($v)) return json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return \Illuminate\Support\Str::limit((string) $v, 80);
    };
@endphp
<x-ins.page title="Audit log" eyebrow="Control" :printable="true" export="audit-table"
            subtitle="Who changed what, and when. Every create, change, delete, sign-in and approval decision - with before and after values.">

    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Events today" :value="number_format($stats['today'])" icon="fa-clock-rotate-left" tone="hero" />
        <x-ins.kpi label="Record changes today" :value="number_format($stats['changes'])" icon="fa-pen-to-square" tone="info" />
        <x-ins.kpi label="Sign-ins today" :value="number_format($stats['logins'])" icon="fa-right-to-bracket" :href="route('admin.audit-log.index', ['event' => 'login'])" />
        <x-ins.kpi label="Failed sign-ins (24h)" :value="$stats['failed']" icon="fa-shield-halved" :tone="$stats['failed'] ? 'neg' : 'pos'"
                   :href="route('admin.audit-log.index', ['event' => 'login_failed'])">
            <span>{{ $stats['failed'] ? 'Check these' : 'None' }}</span>
        </x-ins.kpi>
    </div>

    <x-ins.panel :flush="true">
        <x-slot:head>
            <form method="GET" class="os-filters">
                <input type="search" name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Record name">
                <select name="user" class="form-select form-select-sm"><option value="">Anyone</option>@foreach($users as $u)<option value="{{ $u->id }}" @selected(request('user') == $u->id)>{{ $u->name }}</option>@endforeach</select>
                <select name="event" class="form-select form-select-sm"><option value="">Any event</option>@foreach($events as $e)<option value="{{ $e }}" @selected(request('event') === $e)>{{ \Illuminate\Support\Str::headline($e) }}</option>@endforeach</select>
                <select name="model" class="form-select form-select-sm"><option value="">Any record type</option>@foreach($models as $m)<option value="{{ $m }}" @selected(request('model') === $m)>{{ \Illuminate\Support\Str::headline(class_basename($m)) }}</option>@endforeach</select>
                <input type="date" name="from" value="{{ request('from') }}" class="form-control form-control-sm" title="From">
                <input type="date" name="to" value="{{ request('to') }}" class="form-control form-control-sm" title="To">
                <button class="ins-btn"><i class="fa-solid fa-filter"></i> Filter</button>
                @if(request()->hasAny(['q', 'user', 'event', 'model', 'from', 'to', 'record']))<a href="{{ route('admin.audit-log.index') }}" class="ins-btn">Clear</a>@endif
            </form>
        </x-slot:head>
        <div class="ins-table-wrap">
            <table class="ins-table" id="audit-table">
                <thead><tr><th style="width:150px">When</th><th>Who</th><th>Event</th><th>Record</th><th>Change</th></tr></thead>
                <tbody>
                @forelse($logs as $log)
                    <tr>
                        <td class="text-nowrap">{{ $log->created_at->timezone('Asia/Kolkata')->format('d M Y') }}<div class="os-muted">{{ $log->created_at->timezone('Asia/Kolkata')->format('h:i:s A') }}</div></td>
                        <td>{{ $log->user?->name ?? 'System' }}@if($log->ip)<div class="os-muted">{{ $log->ip }}</div>@endif</td>
                        <td><span class="os-event e-{{ $log->event }}">{{ \Illuminate\Support\Str::headline($log->event) }}</span></td>
                        <td>
                            @if($log->auditable_type)
                                <span class="os-muted">{{ $log->modelName() }}</span>
                                <a href="{{ route('admin.audit-log.index', ['model' => $log->auditable_type, 'record' => $log->auditable_id]) }}" class="d-block fw-semibold" title="History of this record">{{ $log->label }}</a>
                            @else
                                {{ $log->label }}
                            @endif
                        </td>
                        <td>
                            @if($log->event === 'updated' && $log->new_values)
                                <div class="os-diff">
                                    @foreach($log->new_values as $k => $v)
                                        <div><span class="k">{{ $k }}</span><del>{{ $fmt($log->old_values[$k] ?? null) }}</del><i class="fa-solid fa-arrow-right os-muted" style="font-size:10px"></i><ins>{{ $fmt($v) }}</ins></div>
                                    @endforeach
                                </div>
                            @elseif($log->event === 'created' && $log->new_values)
                                <details><summary class="os-muted">{{ count($log->new_values) }} fields</summary>
                                    <div class="os-diff mt-1">@foreach($log->new_values as $k => $v)<div><span class="k">{{ $k }}</span><ins>{{ $fmt($v) }}</ins></div>@endforeach</div>
                                </details>
                            @elseif(in_array($log->event, ['permissions', 'approval']) && $log->new_values)
                                <div class="os-diff">@foreach($log->new_values as $k => $v)@if($v !== null && $v !== [])<div><span class="k">{{ $k }}</span>{{ $fmt($v) }}</div>@endif @endforeach</div>
                            @else
                                <span class="os-muted">—</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5"><div class="ins-empty">Nothing recorded for this filter yet.</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </x-ins.panel>
    <div class="mt-3">{{ $logs->links() }}</div>
    <p class="ins-foot-note"><i class="fa-solid fa-lock"></i> Passwords, tokens and Aadhaar numbers are never written to the audit log. Entries cannot be edited or deleted from the app.</p>
</x-ins.page>
@endsection
