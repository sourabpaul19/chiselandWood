{{--
    Project -> WBS line -> cost code pickers. The WBS list reloads when the project changes,
    and picking a WBS line fills in its default cost code.
    @include('partials.costing-fields', ['projects' => …, 'costCodes' => …, 'wbsLines' => collect(), 'model' => $expense|null, 'col' => 'col-md-4'])
--}}
@php
    $model ??= null;
    $col ??= 'col-md-4';
    $wbsLines ??= collect();
    $selProject = old('project_id', $model?->project_id);
    $selWbs = old('wbs_id', $model?->wbs_id);
    $selCode = old('cost_code_id', $model?->cost_code_id);
@endphp
<div class="{{ $col }}">
    <div class="form_group">
        <label for="cf-project">Project</label>
        <select name="project_id" id="cf-project" class="textbox w-100">
            <option value="">— Not for a project (overhead) —</option>
            @foreach($projects as $p)
                <option value="{{ $p->id }}" @selected($selProject == $p->id)>{{ $p->name }} @if($p->project_id)({{ $p->project_id }})@endif</option>
            @endforeach
        </select>
        @error('project_id')<div class="text-danger small">{{ $message }}</div>@enderror
    </div>
</div>
<div class="{{ $col }}">
    <div class="form_group">
        <label for="cf-wbs">WBS line</label>
        <select name="wbs_id" id="cf-wbs" class="textbox w-100" {{ $selProject ? '' : 'disabled' }}>
            <option value="">{{ $selProject ? '— Choose a line —' : 'Pick a project first' }}</option>
            @foreach($wbsLines as $w)
                <option value="{{ $w->id }}" data-cost="{{ $w->cost_code_id }}" @selected($selWbs == $w->id)>{{ $w->label() }}</option>
            @endforeach
        </select>
        @error('wbs_id')<div class="text-danger small">{{ $message }}</div>@enderror
    </div>
</div>
<div class="{{ $col }}">
    <div class="form_group">
        <label for="cf-cost">Cost code</label>
        <select name="cost_code_id" id="cf-cost" class="textbox w-100">
            <option value="">— None —</option>
            @foreach($costCodes as $c)
                <option value="{{ $c->id }}" @selected($selCode == $c->id)>{{ $c->label() }}</option>
            @endforeach
        </select>
        @error('cost_code_id')<div class="text-danger small">{{ $message }}</div>@enderror
    </div>
</div>

@push('scripts')
<script>
(function () {
    var project = document.getElementById('cf-project'), wbs = document.getElementById('cf-wbs'), cost = document.getElementById('cf-cost');
    var url = @json(route('admin.project-wbs.options', ['project' => '__ID__']));
    project.addEventListener('change', function () {
        wbs.innerHTML = '';
        if (!project.value) { wbs.add(new Option('Pick a project first', '')); wbs.disabled = true; return; }
        wbs.add(new Option('Loading…', '')); wbs.disabled = true;
        fetch(url.replace('__ID__', project.value), {headers: {'Accept': 'application/json'}})
            .then(function (r) { return r.json(); })
            .then(function (rows) {
                wbs.innerHTML = '';
                wbs.add(new Option(rows.length ? '— Choose a line —' : 'This project has no WBS yet', ''));
                rows.forEach(function (r) { var o = new Option(r.label, r.id); o.dataset.cost = r.cost_code_id || ''; wbs.add(o); });
                wbs.disabled = !rows.length;
            })
            .catch(function () { wbs.innerHTML = ''; wbs.add(new Option('Could not load WBS lines', '')); });
    });
    wbs.addEventListener('change', function () {
        var c = wbs.selectedOptions[0] && wbs.selectedOptions[0].dataset.cost;
        if (c) cost.value = c;
    });
})();
</script>
@endpush
