@extends(\App\Support\SiteAccess::layout())
@section('title', 'DPR ' . $r->report_date->format('d M Y'))

@section('content')
<x-ins.page :title="'Daily report · ' . $r->report_date->format('D d M Y')" :eyebrow="$project->name" :printable="true"
            :subtitle="'By ' . ($r->creator?->name ?? '—') . ($r->submitted_at ? ' · submitted ' . $r->submitted_at->timezone('Asia/Kolkata')->format('h:i A') : '') . ($r->weather ? ' · ' . $r->weather : '')">
    <x-slot:actions>
        @if($r->isEditable())<a href="{{ route('site.dpr.edit', [$project, 'date' => $r->report_date->format('Y-m-d')]) }}" class="ins-btn"><i class="fa-solid fa-pen"></i> Continue editing</a>@endif
    </x-slot:actions>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @include('site._nav', ['active' => 'dpr.index'])

    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Status" :value="ucfirst($r->status)" icon="fa-clipboard-check" :tone="$r->status === 'reviewed' ? 'pos' : ($r->status === 'submitted' ? 'info' : 'warn')"><span>{{ $r->reviewer ? 'reviewed by ' . $r->reviewer->name : '' }}</span></x-ins.kpi>
        <x-ins.kpi label="Man-days" :value="number_format($r->manDays(), 1)" icon="fa-people-group" tone="hero"><span>{{ $r->manpower->sum('headcount') }} people</span></x-ins.kpi>
        <x-ins.kpi label="Labour cost" :value="inr_short($r->labourCost())" icon="fa-indian-rupee-sign" />
        <x-ins.kpi label="Activities progressed" :value="$r->progress->count()" icon="fa-chart-gantt" />
    </div>

    <div class="ins-grid ins-g-main" style="align-items:start">
        <div style="display:grid;gap:16px;min-width:0">
            <x-ins.panel title="Work done"><div style="white-space:pre-line">{{ $r->work_completed ?: '—' }}</div></x-ins.panel>
            <x-ins.panel title="Progress" :flush="true">
                <table class="ins-table"><tbody>
                @forelse($r->progress as $p)
                    <tr><td><b>{{ $p->activity?->code }}</b> {{ $p->activity?->name }}@if($p->note)<div class="os-muted">{{ $p->note }}</div>@endif</td>
                        <td class="text-end fw-semibold">+{{ rtrim(rtrim(number_format($p->quantity, 2), '0'), '.') }} {{ $p->activity?->uom }}</td></tr>
                @empty
                    <tr><td><div class="ins-empty">No schedule progress recorded.</div></td></tr>
                @endforelse
                </tbody></table>
            </x-ins.panel>
            <x-ins.panel title="Manpower" :flush="true">
                <table class="ins-table"><thead><tr><th>Trade</th><th>Contractor</th><th class="text-end">Heads</th><th class="text-end">Hours</th><th class="text-end">Cost</th></tr></thead><tbody>
                @foreach($r->manpower as $m)
                    <tr><td>{{ $m->trade }}</td><td>{{ $m->vendor?->displayName() ?? 'Direct' }}</td><td class="text-end">{{ $m->headcount }}</td><td class="text-end">{{ (float) $m->hours }}</td>
                        <td class="text-end">{{ inr($m->headcount * $m->hours / 8 * $m->rate) }}</td></tr>
                @endforeach
                </tbody></table>
            </x-ins.panel>
            @if($r->photos->isNotEmpty())
                <x-ins.panel title="Photos"><div class="d-flex flex-wrap gap-2">@foreach($r->photos as $ph)<a href="{{ route('site.photo', $ph) }}" target="_blank"><img src="{{ route('site.photo', $ph) }}" style="width:150px;height:110px;object-fit:cover;border-radius:8px" alt="{{ $ph->caption }}"></a>@endforeach</div></x-ins.panel>
            @endif
        </div>
        <div style="display:grid;gap:16px">
            <x-ins.panel title="Site notes">
                <dl class="os-kv mb-0">
                    <dt>Materials in</dt><dd style="white-space:pre-line">{{ $r->materials_received ?: '—' }}</dd>
                    <dt>Issues</dt><dd style="white-space:pre-line">{{ $r->issues ?: '—' }}</dd>
                    <dt>Safety</dt><dd style="white-space:pre-line">{{ $r->safety_notes ?: '—' }}</dd>
                    <dt>Client said</dt><dd style="white-space:pre-line">{{ $r->client_instructions ?: '—' }}</dd>
                    <dt>Tomorrow</dt><dd style="white-space:pre-line">{{ $r->tomorrow_plan ?: '—' }}</dd>
                </dl>
            </x-ins.panel>
            @if($r->status === 'submitted' && \App\Support\SiteAccess::can(auth()->user(), $project, 'site.approve'))
                <x-ins.panel title="Review">
                    <form method="POST" action="{{ route('site.dpr.review', [$project, $r]) }}" class="d-grid gap-2">@csrf
                        <input name="review_note" class="form-control" maxlength="500" placeholder="Comment for the site team (optional)">
                        <button class="ins-btn ins-btn-primary"><i class="fa-solid fa-check"></i> Mark reviewed</button></form>
                </x-ins.panel>
            @elseif($r->review_note)
                <div class="ins-note"><b>PM:</b> {{ $r->review_note }}</div>
            @endif
        </div>
    </div>
</x-ins.page>
@endsection
