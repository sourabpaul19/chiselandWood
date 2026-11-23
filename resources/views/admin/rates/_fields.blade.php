@php
    $rate ??= null;
    $f = fn ($k, $d = null) => old($k, $rate?->{$k} ?? $d);
    $costCodes ??= \App\Models\CostCode::options();
    $inventoryItems ??= \App\Models\InventoryItem::orderBy('name')->get(['id', 'name']);
@endphp
<div class="row g-3">
    <div class="col-md-8"><label class="form-label">Name *</label><input name="name" class="form-control" required maxlength="255" value="{{ $f('name') }}" placeholder="e.g. Vitrified tile 600x600, Carpenter (day)"></div>
    <div class="col-md-4"><label class="form-label">Code</label><input name="code" class="form-control" maxlength="20" value="{{ $f('code') }}" placeholder="auto"></div>
    <div class="col-md-4"><label class="form-label">Type *</label>
        <select name="type" class="form-select" required>@foreach(\App\Models\RateItem::TYPES as $k => $t)<option value="{{ $k }}" @selected($f('type') === $k)>{{ $t }}</option>@endforeach</select></div>
    <div class="col-md-4"><label class="form-label">Unit *</label>
        <input name="uom" class="form-control" required list="uoms" maxlength="20" value="{{ $f('uom') }}" placeholder="sq.ft">
        <datalist id="uoms">@foreach(\App\Models\RateItem::UOMS as $u)<option value="{{ $u }}">@endforeach</datalist></div>
    @unless($rate)
        <div class="col-md-4"><label class="form-label">Rate (₹) *</label><input type="number" min="0" step="0.01" name="current_rate" class="form-control" required value="{{ $f('current_rate') }}"></div>
    @endunless
    <div class="col-md-4"><label class="form-label">Wastage (%)</label><input type="number" min="0" max="100" step="0.5" name="wastage_pct" class="form-control" value="{{ $f('wastage_pct') !== null ? (float) $f('wastage_pct') : '' }}" placeholder="materials only"></div>
    <div class="col-md-4"><label class="form-label">GST (%)</label><input type="number" min="0" max="28" step="0.5" name="gst_rate" class="form-control" value="{{ $f('gst_rate') !== null ? (float) $f('gst_rate') : '' }}"></div>
    <div class="col-md-4"><label class="form-label">Cost code</label>
        <select name="cost_code_id" class="form-select"><option value="">—</option>@foreach($costCodes as $c)<option value="{{ $c->id }}" @selected((int) $f('cost_code_id') === $c->id)>{{ $c->label() }}</option>@endforeach</select></div>
    <div class="col-md-6"><label class="form-label">Inventory item <small class="text-muted">(links purchase prices)</small></label>
        <select name="inventory_item_id" class="form-select"><option value="">—</option>@foreach($inventoryItems as $i)<option value="{{ $i->id }}" @selected((int) $f('inventory_item_id') === $i->id)>{{ $i->name }}</option>@endforeach</select></div>
    @if($rate)
        <div class="col-md-6"><label class="form-label">Status</label><select name="status" class="form-select"><option value="active" @selected($f('status') === 'active')>Active</option><option value="inactive" @selected($f('status') === 'inactive')>Inactive</option></select></div>
    @endif
    <div class="col-12"><label class="form-label">Specification</label><input name="specification" class="form-control" maxlength="500" value="{{ $f('specification') }}" placeholder="Brand / grade / size - copied onto BOQ lines"></div>
</div>
