@extends(\App\Support\SiteAccess::layout())
@section('title', 'Snags · ' . $project->name)

@section('content')
@php
    $tone = ['open' => 'neg', 'rectified' => 'warn', 'verified' => 'info', 'closed' => 'pos'];
    $u = auth()->user();
    $nextLabel = ['open' => 'Mark rectified', 'rectified' => 'Verify', 'verified' => 'Close'];
@endphp
<x-ins.page title="Snags" :eyebrow="$project->name" :printable="true" subtitle="Defects to fix: open → rectified → verified → closed.">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
    @include('site._nav', ['active' => 'snags'])

    <nav class="os-tabs">
        <a href="{{ route('site.snags', $project) }}" class="{{ !request('status') ? 'is-on' : '' }}">Not closed <b>{{ $counts->except('closed')->sum() }}</b></a>
        @foreach(\App\Models\Snag::STATUSES as $k => $l)<a href="{{ route('site.snags', [$project, 'status' => $k]) }}" class="{{ request('status') === $k ? 'is-on' : '' }}">{{ $l }} <b>{{ $counts[$k] ?? 0 }}</b></a>@endforeach
    </nav>

    <div class="ins-grid ins-g-main" style="align-items:start">
        <div style="display:grid;gap:12px;min-width:0">
            @forelse($snags as $s)
                <div class="os-card" style="padding:14px">
                    <div class="d-flex justify-content-between gap-2 flex-wrap">
                        <div><b>{{ $s->snag_no }}</b> · {{ $s->location }} <span class="os-pill is-{{ ['high' => 'neg', 'medium' => 'warn', 'low' => 'muted'][$s->priority] }}">{{ ucfirst($s->priority) }}</span>
                            <div style="font-size:14px">{{ $s->issue }}</div>
                            <div class="os-muted">{{ $s->trade ?: '' }}{{ $s->vendor ? ' · ' . $s->vendor->displayName() : '' }}{{ $s->assignee ? ' · ' . $s->assignee->name : '' }}{{ $s->due_date ? ' · due ' . $s->due_date->format('d M') : '' }} · raised by {{ $s->raiser?->name }}</div>
                            @if($s->notes)<div class="os-step-comment">{{ $s->notes }}</div>@endif
                        </div>
                        <span class="os-pill is-{{ $s->isOverdue() ? 'neg' : $tone[$s->status] }}">{{ $s->isOverdue() ? 'Overdue' : \App\Models\Snag::STATUSES[$s->status] }}</span>
                    </div>
                    @if($s->photos->isNotEmpty())<div class="d-flex gap-2 mt-2">@foreach($s->photos as $ph)<a href="{{ route('site.photo', $ph) }}" target="_blank" title="{{ $ph->caption }}"><img src="{{ route('site.photo', $ph) }}" style="width:80px;height:60px;object-fit:cover;border-radius:6px" alt="{{ $ph->caption }}"></a>@endforeach</div>@endif
                    @php $next = \App\Models\Snag::NEXT[$s->status] ?? null; @endphp
                    @if($next && ($next === 'rectified' || $canVerify))
                        <form method="POST" action="{{ route('site.snags.advance', [$project, $s]) }}" enctype="multipart/form-data" class="d-flex gap-2 flex-wrap mt-2 align-items-center">
                            @csrf
                            @if($next === 'rectified')<input type="file" name="photo" accept="image/*" capture="environment" class="form-control form-control-sm" style="max-width:230px" title="After photo">@endif
                            <input name="notes" class="form-control form-control-sm" style="max-width:260px" placeholder="Note (optional)" maxlength="500">
                            <button class="ins-btn ins-btn-primary">{{ $nextLabel[$s->status] }}</button>
                            @if($s->status === 'rectified')<button name="reopen" value="1" class="ins-btn os-btn-danger">Not fixed - reopen</button>@endif
                        </form>
                    @endif
                </div>
            @empty
                <div class="ins-empty">No snags here.</div>
            @endforelse
        </div>
        @if(\App\Support\SiteAccess::can($u, $project, 'quality.create'))
            <x-ins.panel title="Raise a snag">
                <form method="POST" action="{{ route('site.snags.store', $project) }}" enctype="multipart/form-data" class="d-grid gap-2">@csrf
                    <input name="location" class="form-control" required placeholder="Where - e.g. Master bedroom wardrobe">
                    <textarea name="issue" rows="2" class="form-control" required placeholder="What is wrong"></textarea>
                    <input name="trade" class="form-control" list="trades" placeholder="Trade">
                    <datalist id="trades">@foreach(\App\Models\DailyReport::TRADES as $t)<option value="{{ $t }}">@endforeach</datalist>
                    <select name="vendor_id" class="form-select"><option value="">Contractor responsible…</option>@foreach($vendors as $v)<option value="{{ $v->id }}">{{ $v->displayName() }}</option>@endforeach</select>
                    <select name="assigned_user_id" class="form-select"><option value="">Our person to follow up…</option>@foreach($users as $us)<option value="{{ $us->id }}">{{ $us->name }}</option>@endforeach</select>
                    <div class="d-flex gap-2"><input type="date" name="due_date" class="form-control" value="{{ today()->addDays(3)->toDateString() }}">
                        <select name="priority" class="form-select"><option value="medium">Medium</option><option value="high">High</option><option value="low">Low</option></select></div>
                    <input type="file" name="photo" accept="image/*" capture="environment" class="form-control">
                    <button class="ins-btn ins-btn-primary">Raise snag</button>
                </form>
            </x-ins.panel>
        @endif
    </div>
</x-ins.page>
@endsection
