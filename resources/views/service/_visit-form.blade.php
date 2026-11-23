{{-- Visit form: $action, $items, $warehouses --}}
<form method="POST" action="{{ $action }}" class="d-grid gap-2 visit-form">@csrf
    <div class="d-flex gap-2"><input type="date" name="visit_date" class="form-control form-control-sm" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}">
        <input type="number" step="0.25" min="0.25" max="24" name="hours" class="form-control form-control-sm" value="1.5" title="Hours on site" style="max-width:90px"></div>
    <textarea name="notes" rows="2" class="form-control form-control-sm" required placeholder="What was found and done"></textarea>
    <div class="os-muted" style="font-size:12px">Parts used (taken from stock)</div>
    <select name="warehouse_id" class="form-select form-select-sm">@foreach($warehouses as $w)<option value="{{ $w->id }}" @selected($w->is_default)>{{ $w->name }}</option>@endforeach</select>
    @for($i = 0; $i < 3; $i++)
        <div class="d-flex gap-2"><select name="parts[{{ $i }}][inventory_item_id]" class="form-select form-select-sm"><option value="">—</option>@foreach($items as $it)<option value="{{ $it->id }}">{{ $it->name }}</option>@endforeach</select>
            <input type="number" step="0.01" min="0" name="parts[{{ $i }}][quantity]" class="form-control form-control-sm" placeholder="Qty" style="max-width:80px"></div>
    @endfor
    <select name="outcome" class="form-select form-select-sm"><option value="resolved">Fixed - resolved</option><option value="in_progress">Work continues</option><option value="revisit">Needs another visit</option></select>
    <button class="ins-btn ins-btn-primary">Save visit</button>
</form>
