@extends(\App\Support\SiteAccess::layout())
@section('title', 'Daily report · ' . $project->name)

@section('content')
@php
    $mp = old('manpower', $r->exists && $r->manpower->isNotEmpty() ? $r->manpower->map(fn ($m) => $m->only(['trade', 'vendor_id', 'headcount', 'hours', 'rate']))->all()
        : ($lastManpower?->map(fn ($m) => $m->only(['trade', 'vendor_id', 'headcount', 'hours', 'rate']))->all() ?: [['trade' => 'Mason', 'hours' => 8], ['trade' => 'Helper', 'hours' => 8]]));
    $prog = $r->exists ? $r->progress->keyBy('schedule_activity_id') : collect();
    $v = fn ($k) => old($k, $r->{$k});
@endphp
<x-ins.page :title="'Daily report · ' . $r->report_date->format('D d M Y')" :eyebrow="$project->name" :printable="false"
            subtitle="Fill this in at the end of the day. Save as you go; submit when complete - progress then goes into the schedule.">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
    @include('site._nav', ['active' => 'dpr.index'])

    <form method="GET" class="d-flex gap-2 align-items-center mb-3">
        <label class="os-muted">Report for</label>
        <input type="date" name="date" value="{{ $r->report_date->format('Y-m-d') }}" max="{{ today()->toDateString() }}" class="form-control" style="max-width:180px" onchange="this.form.submit()">
    </form>

    <form method="POST" action="{{ route('site.dpr.save', $project) }}" enctype="multipart/form-data">
        @csrf
        <input type="hidden" name="report_date" value="{{ $r->report_date->format('Y-m-d') }}">
        <div class="ins-grid ins-g-main" style="align-items:start">
            <div style="display:grid;gap:16px;min-width:0">
                <x-ins.panel title="Work done today">
                    <textarea name="work_completed" rows="4" class="form-control" placeholder="What was completed, where">{{ $v('work_completed') }}</textarea>
                </x-ins.panel>

                <x-ins.panel title="Progress against the schedule" sub="Quantity done today per activity" :flush="true">
                    @if($activities->isEmpty())
                        <p class="os-muted p-3 mb-0">This project has no schedule yet - the project manager sets it up under Schedule.</p>
                    @else
                        <table class="ins-table">
                            <thead><tr><th>Activity</th><th class="text-end">Done so far</th><th style="width:120px">Today</th><th>Note</th></tr></thead>
                            <tbody>
                            @foreach($activities as $a)
                                <tr>
                                    <td><b>{{ $a->code }}</b> {{ $a->name }}<div class="os-muted">{{ $a->start_date->format('d M') }} → {{ $a->end_date->format('d M') }}</div></td>
                                    <td class="text-end">{{ rtrim(rtrim(number_format($a->completed_qty, 2), '0'), '.') }} / {{ rtrim(rtrim(number_format($a->planned_qty, 2), '0'), '.') }} {{ $a->uom }}</td>
                                    <td><input type="number" step="0.01" min="0" name="progress[{{ $a->id }}]" class="form-control form-control-sm" value="{{ old('progress.' . $a->id, $prog[$a->id]->quantity ?? '') }}"></td>
                                    <td><input name="progress_note[{{ $a->id }}]" class="form-control form-control-sm" maxlength="255" value="{{ $prog[$a->id]->note ?? '' }}"></td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    @endif
                </x-ins.panel>

                <x-ins.panel title="Manpower" sub="Count everyone on site, by trade" :flush="true">
                    <table class="os-rows" id="mp">
                        <thead><tr class="os-muted"><th>Trade</th><th>Contractor</th><th style="width:90px">Heads</th><th style="width:80px">Hours</th><th style="width:110px">Rate/day ₹</th><th></th></tr></thead>
                        <tbody>
                        @foreach($mp as $i => $m)
                            <tr>
                                <td><input list="trades" data-n="trade" class="form-control form-control-sm" value="{{ $m['trade'] ?? '' }}"></td>
                                <td><select data-n="vendor_id" class="form-select form-select-sm"><option value="">Own / direct</option>@foreach($vendors as $vd)<option value="{{ $vd->id }}" @selected(($m['vendor_id'] ?? null) == $vd->id)>{{ $vd->displayName() }}</option>@endforeach</select></td>
                                <td><input type="number" min="0" data-n="headcount" class="form-control form-control-sm" value="{{ $m['headcount'] ?? '' }}"></td>
                                <td><input type="number" step="0.5" min="0" max="24" data-n="hours" class="form-control form-control-sm" value="{{ $m['hours'] ?? 8 }}"></td>
                                <td><input type="number" step="1" min="0" data-n="rate" class="form-control form-control-sm" value="{{ isset($m['rate']) && (float) $m['rate'] ? (float) $m['rate'] : '' }}"></td>
                                <td><button type="button" class="os-icon-btn row-del"><i class="fa-solid fa-xmark"></i></button></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                    <datalist id="trades">@foreach(\App\Models\DailyReport::TRADES as $t)<option value="{{ $t }}">@endforeach</datalist>
                    <div class="p-3 d-flex justify-content-between"><button type="button" class="ins-btn" id="add-mp"><i class="fa-solid fa-plus"></i> Add trade</button><span class="os-muted" id="mp-total"></span></div>
                </x-ins.panel>

                <x-ins.panel title="Photos">
                    @if($r->exists && $r->photos->isNotEmpty())
                        <div class="d-flex flex-wrap gap-2 mb-3">@foreach($r->photos as $ph)<a href="{{ route('site.photo', $ph) }}" target="_blank"><img src="{{ route('site.photo', $ph) }}" style="width:96px;height:72px;object-fit:cover;border-radius:6px" alt=""></a>@endforeach</div>
                    @endif
                    <input type="file" name="photos[]" multiple accept="image/*" capture="environment" class="form-control">
                </x-ins.panel>
            </div>

            <div style="display:grid;gap:16px">
                <x-ins.panel title="Day">
                    <label class="form-label">Weather</label>
                    <div class="d-flex flex-wrap gap-2 mb-3">@foreach(\App\Models\DailyReport::WEATHER as $wth)
                        <label class="os-pill is-muted" style="cursor:pointer"><input type="radio" name="weather" value="{{ $wth }}" class="form-check-input me-1" @checked($v('weather') === $wth)> {{ $wth }}</label>@endforeach</div>
                    <label class="form-label">Materials received</label>
                    <textarea name="materials_received" rows="3" class="form-control mb-3" placeholder="Filled from today's GRNs - add anything else">{{ $v('materials_received') }}</textarea>
                    <label class="form-label">Issues / hold-ups</label>
                    <textarea name="issues" rows="2" class="form-control mb-3">{{ $v('issues') }}</textarea>
                    <label class="form-label">Safety</label>
                    <textarea name="safety_notes" rows="2" class="form-control mb-3" placeholder="Toolbox talk, PPE, any near miss">{{ $v('safety_notes') }}</textarea>
                    <label class="form-label">Client / architect instructions</label>
                    <textarea name="client_instructions" rows="2" class="form-control mb-3">{{ $v('client_instructions') }}</textarea>
                    <label class="form-label">Tomorrow's plan</label>
                    <textarea name="tomorrow_plan" rows="2" class="form-control">{{ $v('tomorrow_plan') }}</textarea>
                </x-ins.panel>
                <div class="d-grid gap-2">
                    @if(!$r->exists || $r->isEditable())
                        <button class="ins-btn">Save draft</button>
                        <button name="submit" value="1" class="ins-btn ins-btn-primary" style="padding:12px"><i class="fa-solid fa-paper-plane"></i> Submit daily report</button>
                    @else
                        <a href="{{ route('site.dpr.show', [$project, $r]) }}" class="ins-btn ins-btn-primary">Submitted - view report</a>
                    @endif
                </div>
            </div>
        </div>
    </form>
</x-ins.page>
@endsection

@push('scripts')
<script>
(function () {
    var body = document.querySelector('#mp tbody'), tpl = body.firstElementChild.cloneNode(true);
    function renumber() {
        var md = 0;
        body.querySelectorAll('tr').forEach(function (tr, i) {
            tr.querySelectorAll('[data-n]').forEach(function (el) { el.name = 'manpower[' + i + '][' + el.dataset.n + ']'; });
            md += (parseFloat(tr.querySelector('[data-n=headcount]').value) || 0) * (parseFloat(tr.querySelector('[data-n=hours]').value) || 0) / 8;
        });
        document.getElementById('mp-total').textContent = md.toFixed(1) + ' man-days';
    }
    document.getElementById('add-mp').addEventListener('click', function () { var tr = tpl.cloneNode(true); tr.querySelectorAll('input,select').forEach(function (el) { el.value = el.dataset.n === 'hours' ? 8 : ''; }); body.appendChild(tr); renumber(); });
    body.addEventListener('click', function (e) { if (e.target.closest('.row-del') && body.children.length > 1) { e.target.closest('tr').remove(); renumber(); } });
    body.addEventListener('input', renumber);
    renumber();
})();
</script>
@endpush
