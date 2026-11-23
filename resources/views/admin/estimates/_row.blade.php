{{-- One editable BOQ line. $i = index (or __I__ in the template), $it = EstimateItem --}}
@php $n = fn ($v) => (float) $v ? rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.') : ''; @endphp
<tr>
    <td class="calc os-muted"><span class="row-no">{{ is_numeric($i) ? $i + 1 : '' }}</span>
        <input type="hidden" data-f="rate_item_id" name="items[{{ $i }}][rate_item_id]" value="{{ $it->rate_item_id }}">
        <input type="hidden" data-f="description" name="items[{{ $i }}][description]" value="{{ $it->description }}"></td>
    <td>
        <select data-f="wbs_code" name="items[{{ $i }}][wbs_code]" class="form-select form-select-sm">
            <option value="">—</option>
            @foreach($wbsOptions as $w)<option value="{{ $w['code'] }}" @selected($it->wbs_code === $w['code'])>{{ $w['code'] }} · {{ $w['name'] }}</option>@endforeach
            @if($it->wbs_code && !collect($wbsOptions)->contains('code', $it->wbs_code))<option value="{{ $it->wbs_code }}" selected>{{ $it->wbs_code }} · {{ $it->wbs_name }}</option>@endif
        </select>
        <select data-f="cost_code_id" name="items[{{ $i }}][cost_code_id]" class="form-select form-select-sm mt-1" title="Cost code">
            <option value="">cost code…</option>
            @foreach($costCodes as $c)<option value="{{ $c->id }}" @selected($it->cost_code_id == $c->id)>{{ $c->label() }}</option>@endforeach
        </select>
    </td>
    <td>
        <input data-f="name" name="items[{{ $i }}][name]" value="{{ $it->name }}" class="form-control form-control-sm" placeholder="Item" required maxlength="255">
        <input data-f="specification" name="items[{{ $i }}][specification]" value="{{ $it->specification }}" class="form-control form-control-sm boq-spec" placeholder="Specification / brand" maxlength="500">
    </td>
    <td><input data-f="quantity" type="number" step="0.001" min="0" name="items[{{ $i }}][quantity]" value="{{ $n($it->quantity) ?: 0 }}" class="form-control form-control-sm" required></td>
    <td><input data-f="uom" name="items[{{ $i }}][uom]" value="{{ $it->uom }}" class="form-control form-control-sm" list="uom-list" maxlength="20"></td>
    <td><input data-f="material_rate" type="number" step="0.01" min="0" name="items[{{ $i }}][material_rate]" value="{{ $n($it->material_rate) }}" class="form-control form-control-sm"></td>
    <td><input data-f="wastage_pct" type="number" step="0.5" min="0" max="100" name="items[{{ $i }}][wastage_pct]" value="{{ $n($it->wastage_pct) }}" class="form-control form-control-sm"></td>
    <td><input data-f="labour_rate" type="number" step="0.01" min="0" name="items[{{ $i }}][labour_rate]" value="{{ $n($it->labour_rate) }}" class="form-control form-control-sm"></td>
    <td><input data-f="subcontract_rate" type="number" step="0.01" min="0" name="items[{{ $i }}][subcontract_rate]" value="{{ $n($it->subcontract_rate) }}" class="form-control form-control-sm"></td>
    <td><input data-f="transport_rate" type="number" step="0.01" min="0" name="items[{{ $i }}][transport_rate]" value="{{ $n($it->transport_rate) }}" class="form-control form-control-sm"></td>
    <td><input data-f="markup_pct" type="number" step="0.5" name="items[{{ $i }}][markup_pct]" value="{{ $it->markup_pct !== null ? (float) $it->markup_pct : '' }}" class="form-control form-control-sm"></td>
    <td class="calc text-end calc-rate">—</td>
    <td class="calc text-end fw-semibold calc-amt">—</td>
    <td class="calc text-nowrap">
        <button type="button" class="os-icon-btn row-dup" title="Duplicate line"><i class="fa-regular fa-copy"></i></button>
        <button type="button" class="os-icon-btn row-del" title="Remove line"><i class="fa-solid fa-xmark"></i></button>
    </td>
</tr>
@once
    @push('scripts')<datalist id="uom-list">@foreach(\App\Models\RateItem::UOMS as $u)<option value="{{ $u }}">@endforeach</datalist>@endpush
@endonce
