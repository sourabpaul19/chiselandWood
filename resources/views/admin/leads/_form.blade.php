{{-- Shared create / edit form. Expects $lead, $sources, $statuses, $staffs, $action, $method, $submit --}}
@php
    $v = fn ($k, $default = null) => old($k, $lead->$k ?? $default);
    $dateVal = fn ($k) => old($k, $lead->$k ? \Carbon\Carbon::parse($lead->$k)->format('Y-m-d') : '');
    $states = ['WB' => 'West Bengal', 'OR' => 'Odisha', 'JH' => 'Jharkhand', 'BR' => 'Bihar', 'AS' => 'Assam', 'SK' => 'Sikkim', 'DL' => 'Delhi', 'MH' => 'Maharashtra', 'KA' => 'Karnataka', 'TN' => 'Tamil Nadu', 'TS' => 'Telangana', 'UP' => 'Uttar Pradesh', 'GJ' => 'Gujarat', 'RJ' => 'Rajasthan'];
@endphp

@if($errors->any())
    <div class="alert alert-danger"><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
@endif

<form method="POST" action="{{ $action }}">
    @csrf
    @if($method !== 'POST') @method($method) @endif

    <div class="row">
        <div class="col-lg-8">
            <div class="postbox">
                <div class="postbox_header"><h3><i class="fa-regular fa-user" style="color:var(--cw-brand);margin-right:6px"></i> Contact</h3></div>
                <div class="postbox_body">
                    <div class="row g-3">
                        <div class="col-sm-6"><div class="form_group"><label for="f-name">Full name *</label><input id="f-name" name="name" class="textbox w-100" required value="{{ $v('name') }}" autocomplete="off"></div></div>
                        <div class="col-sm-6"><div class="form_group"><label for="f-company">Company <small class="text-muted">(for business clients)</small></label><input id="f-company" name="company_name" class="textbox w-100" value="{{ $v('company_name') }}"></div></div>
                        <div class="col-sm-4"><div class="form_group"><label for="f-phone">Phone</label><input id="f-phone" name="phone" class="textbox w-100" inputmode="tel" value="{{ $v('phone') }}" placeholder="98300 00000"></div></div>
                        <div class="col-sm-4"><div class="form_group"><label for="f-alt">Alternate phone</label><input id="f-alt" name="alternate_phone" class="textbox w-100" inputmode="tel" value="{{ $v('alternate_phone') }}"></div></div>
                        <div class="col-sm-4"><div class="form_group"><label for="f-email">Email</label><input id="f-email" type="email" name="email" class="textbox w-100" value="{{ $v('email') }}"></div></div>
                    </div>
                </div>
            </div>

            <div class="postbox">
                <div class="postbox_header"><h3><i class="fa-solid fa-location-dot" style="color:var(--cw-brand);margin-right:6px"></i> Site</h3></div>
                <div class="postbox_body">
                    <div class="row g-3">
                        <div class="col-12"><div class="form_group"><label for="f-addr">Address</label><input id="f-addr" name="address" class="textbox w-100" value="{{ $v('address') }}" placeholder="Flat / building, street, area"></div></div>
                        <div class="col-sm-5"><div class="form_group"><label for="f-city">City</label><input id="f-city" name="city" class="textbox w-100" value="{{ $v('city') }}"></div></div>
                        <div class="col-sm-4"><div class="form_group"><label for="f-state">State</label>
                            <select id="f-state" name="state" class="textbox w-100"><option value="">-</option>
                                @foreach($states as $code => $label)<option value="{{ $code }}" {{ $v('state') === $code ? 'selected' : '' }}>{{ $label }}</option>@endforeach
                            </select></div></div>
                        <div class="col-sm-3"><div class="form_group"><label for="f-pin">PIN code</label><input id="f-pin" name="pincode" class="textbox w-100" inputmode="numeric" maxlength="6" value="{{ $v('pincode') }}"></div></div>
                    </div>
                </div>
            </div>

            <div class="postbox">
                <div class="postbox_header"><h3><i class="fa-solid fa-compass-drafting" style="color:var(--cw-brand);margin-right:6px"></i> Requirement</h3></div>
                <div class="postbox_body">
                    <div class="row g-3">
                        <div class="col-sm-4"><div class="form_group"><label for="f-type">Enquiry type</label>
                            <select id="f-type" name="lead_type" class="textbox w-100"><option value="">-</option>
                                @foreach(\App\Models\Lead::LEAD_TYPES as $t)<option {{ $v('lead_type') === $t ? 'selected' : '' }}>{{ $t }}</option>@endforeach
                            </select></div></div>
                        <div class="col-sm-4"><div class="form_group"><label for="f-prop">Property type</label>
                            <select id="f-prop" name="property_type" class="textbox w-100"><option value="">-</option>
                                @foreach(\App\Models\Lead::PROPERTY_TYPES as $t)<option {{ $v('property_type') === $t ? 'selected' : '' }}>{{ $t }}</option>@endforeach
                            </select></div></div>
                        <div class="col-sm-4"><div class="form_group"><label for="f-area">Area (sq ft)</label><input id="f-area" type="number" min="1" name="area_sqft" class="textbox w-100" value="{{ $v('area_sqft') }}"></div></div>
                        <div class="col-sm-8"><div class="form_group"><label for="f-pname">Project name</label><input id="f-pname" name="project_name" class="textbox w-100" value="{{ $v('project_name') }}" placeholder="e.g. Hotel Aurora lobby & 40 rooms"></div></div>
                        <div class="col-sm-4"><div class="form_group"><label for="f-sector">Sector</label>
                            <select id="f-sector" name="sector" class="textbox w-100"><option value="">-</option>
                                @foreach(\App\Models\Lead::SECTORS as $t)<option {{ $v('sector') === $t ? 'selected' : '' }}>{{ $t }}</option>@endforeach
                            </select></div></div>
                        <div class="col-sm-4"><div class="form_group"><label for="f-est">Estimated value (₹)</label><input id="f-est" type="number" min="0" step="1000" name="estimated_value" class="textbox w-100" value="{{ $v('estimated_value') !== null ? (float) $v('estimated_value') : '' }}" placeholder="e.g. 2500000"></div></div>
                        <div class="col-sm-4"><div class="form_group"><label for="f-budget">Client's budget (as said)</label><input id="f-budget" name="budget_expectation" class="textbox w-100" value="{{ $v('budget_expectation') }}" placeholder="e.g. 8-10 lakh"></div></div>
                        <div class="col-sm-4"><div class="form_group"><label for="f-prob">Probability (%)</label><input id="f-prob" type="number" min="0" max="100" step="5" name="probability" class="textbox w-100" value="{{ $v('probability') }}" placeholder="0-100"></div></div>
                        <div class="col-sm-6"><div class="form_group"><label for="f-start">Expected start</label><input id="f-start" type="date" name="expected_start_date" class="textbox w-100" value="{{ $dateVal('expected_start_date') }}"></div></div>
                        <div class="col-sm-6"><div class="form_group"><label for="f-end">Expected completion</label><input id="f-end" type="date" name="expected_completion_date" class="textbox w-100" value="{{ $dateVal('expected_completion_date') }}"></div></div>
                        <div class="col-12"><div class="form_group"><label for="f-comp">Competition</label><input id="f-comp" name="competition" class="textbox w-100" value="{{ $v('competition') }}" placeholder="Who else is bidding? e.g. Livspace, a local contractor"></div></div>
                        <div class="col-12"><div class="form_group"><label for="f-req">Scope of work</label>
                            <textarea id="f-req" name="requirements" class="textbox w-100" rows="3" placeholder="Rooms, modular kitchen, wardrobes, false ceiling, style preferences…">{{ $v('requirements') }}</textarea></div></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="postbox">
                <div class="postbox_header"><h3>Sales</h3></div>
                <div class="postbox_body">
                    <div class="form_group mb-3"><label for="f-stage">Stage *</label>
                        <select id="f-stage" name="lead_status_id" class="textbox w-100" required>
                            @foreach($statuses as $s)<option value="{{ $s->id }}" {{ (int) $v('lead_status_id') === (int) $s->id ? 'selected' : '' }}>{{ $s->name }}</option>@endforeach
                        </select></div>
                    <div class="form_group mb-3"><label>Priority *</label>
                        <div class="ld-types">
                            @foreach(\App\Models\Lead::PRIORITIES as $key => $label)
                                <label class="ld-type {{ $v('priority', 'warm') === $key ? 'is-on' : '' }}"><input type="radio" name="priority" value="{{ $key }}" {{ $v('priority', 'warm') === $key ? 'checked' : '' }} onchange="this.closest('.ld-types').querySelectorAll('.ld-type').forEach(l => l.classList.toggle('is-on', l.contains(this)))">
                                    <i class="fa-solid {{ ['hot' => 'fa-fire', 'warm' => 'fa-temperature-half', 'cold' => 'fa-snowflake'][$key] }}"></i> {{ $label }}</label>
                            @endforeach
                        </div></div>
                    <div class="form_group mb-3"><label for="f-src">Source *</label>
                        <select id="f-src" name="lead_source_id" class="textbox w-100" required>
                            @foreach($sources as $s)<option value="{{ $s->id }}" {{ (int) $v('lead_source_id') === (int) $s->id ? 'selected' : '' }}>{{ $s->name }}</option>@endforeach
                        </select></div>
                    <div class="form_group mb-3"><label for="f-ref">Referred by</label><input id="f-ref" name="referred_by" class="textbox w-100" value="{{ $v('referred_by') }}" placeholder="Architect / person / firm"></div>
                    <div class="form_group mb-3"><label for="f-client">Existing client <small class="text-muted">(repeat business)</small></label>
                        <select id="f-client" name="client_id" class="textbox w-100"><option value="">- New customer -</option>
                            @foreach($clients ?? [] as $c)<option value="{{ $c->id }}" {{ (int) $v('client_id') === (int) $c->id ? 'selected' : '' }}>{{ $c->company_name ?: $c->user?->name }}</option>@endforeach
                        </select></div>
                    <div class="form_group mb-3"><label for="f-owner">BD owner</label>
                        <select id="f-owner" name="staff_id" class="textbox w-100"><option value="">Unassigned</option>
                            @foreach($staffs as $s)<option value="{{ $s->id }}" {{ (int) $v('staff_id') === (int) $s->id ? 'selected' : '' }}>{{ $s->user->name ?? '' }}</option>@endforeach
                        </select></div>
                    <div class="form_group mb-3"><label for="f-inq">Enquiry date</label><input id="f-inq" type="date" name="inquiry_date" class="textbox w-100" max="{{ today()->toDateString() }}" value="{{ $dateVal('inquiry_date') }}"></div>
                    <div class="form_group mb-3"><label for="f-next">Next action</label><input id="f-next" name="next_action" class="textbox w-100" value="{{ $v('next_action') }}" placeholder="e.g. Send revised layout" maxlength="255"></div>
                    <div class="form_group mb-3"><label for="f-fu">Next action date</label><input id="f-fu" type="datetime-local" name="follow_up_date" class="textbox w-100" value="{{ old('follow_up_date', $lead->follow_up_date ? $lead->follow_up_date->format('Y-m-d\TH:i') : '') }}"></div>
                    <div class="form_group"><label for="f-notes">Enquiry notes</label><textarea id="f-notes" name="notes" class="textbox w-100" rows="3" placeholder="What did they ask for when they first got in touch?">{{ $v('notes') }}</textarea></div>
                </div>
                <div class="action_box" style="margin-top:0">
                    <a href="{{ $lead->exists ? route('leads.show', $lead) : route('admin.leads.index') }}" class="btn">Cancel</a>
                    <button type="submit" class="btn btn-theme">{{ $submit }}</button>
                </div>
            </div>
        </div>
    </div>
</form>
