{{-- Customer master - commercial & classification fields (blueprint §4.1). $profile = Client model or null. --}}
@php
    $profile ??= null;
    $cv = fn ($k, $d = null) => old($k, $profile?->{$k} ?? $d);
    $owners = \App\Models\User::where('role', 'admin')->where('status', 'active')->orderBy('name')->get(['id', 'name']);
@endphp
<div class="postbox">
    <div class="postbox_header"><h3><i class="fa-solid fa-scale-balanced" style="color:var(--cw-brand);margin-right:6px"></i> Commercial &amp; classification</h3></div>
    <div class="postbox_body">
        <div class="row g-3">
            <div class="col-sm-6"><div class="form_group"><label>Trade name</label><input name="trade_name" class="textbox w-100" value="{{ $cv('trade_name') }}" maxlength="255" placeholder="Brand / trading name, if different"></div></div>
            <div class="col-sm-3"><div class="form_group"><label>Customer type</label>
                <select name="customer_type" class="textbox w-100"><option value="">—</option>@foreach(\App\Models\Client::CUSTOMER_TYPES as $t)<option @selected($cv('customer_type') === $t)>{{ $t }}</option>@endforeach</select></div></div>
            <div class="col-sm-3"><div class="form_group"><label>Industry</label>
                <select name="industry" class="textbox w-100"><option value="">—</option>@foreach(\App\Models\Client::INDUSTRIES as $t)<option @selected($cv('industry') === $t)>{{ $t }}</option>@endforeach</select></div></div>
            <div class="col-sm-4"><div class="form_group"><label>PAN</label><input name="pan" class="textbox w-100 text-uppercase" maxlength="10" value="{{ $cv('pan') }}" placeholder="AAAAA9999A"></div></div>
            <div class="col-sm-4"><div class="form_group"><label>GST treatment</label>
                <select name="gst_treatment" class="textbox w-100"><option value="">—</option>@foreach(\App\Models\Client::GST_TREATMENTS as $k => $t)<option value="{{ $k }}" @selected($cv('gst_treatment') === $k)>{{ $t }}</option>@endforeach</select></div></div>
            <div class="col-sm-4"><div class="form_group"><label>Relationship owner</label>
                <select name="relationship_owner_id" class="textbox w-100"><option value="">—</option>@foreach($owners as $o)<option value="{{ $o->id }}" @selected((int) $cv('relationship_owner_id') === $o->id)>{{ $o->name }}</option>@endforeach</select></div></div>
            <div class="col-sm-4"><div class="form_group"><label>Credit limit (₹)</label><input type="number" min="0" step="1000" name="credit_limit" class="textbox w-100" value="{{ $cv('credit_limit') !== null ? (float) $cv('credit_limit') : '' }}"></div></div>
            <div class="col-sm-4"><div class="form_group"><label>Payment terms (days)</label><input type="number" min="0" max="365" name="payment_terms_days" class="textbox w-100" value="{{ $cv('payment_terms_days') }}" placeholder="e.g. 30"></div></div>
            <div class="col-sm-4"><div class="form_group"><label>TDS</label>
                <div class="d-flex gap-2 align-items-center">
                    <label class="form-check mb-0 text-nowrap"><input type="checkbox" name="tds_applicable" value="1" class="form-check-input" @checked($cv('tds_applicable'))> Deducts TDS</label>
                    <input type="number" min="0" max="30" step="0.01" name="tds_rate" class="textbox w-100" value="{{ $cv('tds_rate') !== null ? (float) $cv('tds_rate') : '' }}" placeholder="Rate %">
                </div></div></div>
            <div class="col-sm-6"><div class="form_group"><label>Customer rating</label>
                <select name="rating" class="textbox w-100"><option value="">—</option>@foreach(\App\Models\Client::RATINGS as $k => $t)<option value="{{ $k }}" @selected($cv('rating') === $k)>{{ $t }}</option>@endforeach</select></div></div>
            <div class="col-sm-6"><div class="form_group"><label>Payment behaviour</label>
                <select name="payment_behaviour" class="textbox w-100"><option value="">—</option>@foreach(\App\Models\Client::PAYMENT_BEHAVIOURS as $k => $t)<option value="{{ $k }}" @selected($cv('payment_behaviour') === $k)>{{ $t }}</option>@endforeach</select></div></div>
        </div>
    </div>
</div>
