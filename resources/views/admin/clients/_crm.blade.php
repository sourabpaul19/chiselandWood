{{-- Client page: commercial profile, decision makers, site addresses and pre-sales history. $profile = Client model. --}}
@php
    $canEdit = auth()->user()->hasPermission('clients.edit');
    $leads = $profile->leads()->with('leadStatus')->latest()->get();
    $estimates = $profile->estimates()->with('currentVersion')->latest()->get();
    $quotes = $profile->quotations()->latest()->get();
    $won = $quotes->where('status', 'accepted')->sum('grand_total');
    $states = ['WB' => 'West Bengal', 'OD' => 'Odisha', 'JH' => 'Jharkhand', 'BR' => 'Bihar', 'AS' => 'Assam', 'MH' => 'Maharashtra', 'DL' => 'Delhi', 'KA' => 'Karnataka', 'TN' => 'Tamil Nadu', 'TS' => 'Telangana', 'GJ' => 'Gujarat', 'UP' => 'Uttar Pradesh', 'RJ' => 'Rajasthan'];
@endphp
<div class="ins mt-4">
    @if(session('success') && !request()->routeIs('admin.clients.index'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Leads" :value="$leads->count()" icon="fa-user-plus" tone="hero"><span>{{ $leads->filter(fn ($l) => !$l->isClosed())->count() }} open</span></x-ins.kpi>
        <x-ins.kpi label="Quoted" :value="inr_short($quotes->whereIn('status', ['sent', 'accepted'])->sum('grand_total'))" icon="fa-file-invoice" tone="info"><span>{{ $quotes->count() }} quotations</span></x-ins.kpi>
        <x-ins.kpi label="Won" :value="inr_short($won)" icon="fa-trophy" tone="pos"><span>accepted quotations</span></x-ins.kpi>
        <x-ins.kpi label="Credit limit" :value="$profile->credit_limit ? inr_short($profile->credit_limit) : '—'" icon="fa-shield-halved">
            <span>{{ $profile->payment_terms_days !== null ? $profile->payment_terms_days . '-day terms' : 'terms not set' }}</span>
        </x-ins.kpi>
    </div>

    <div class="ins-grid ins-g-2" style="align-items:start">
        <div style="display:grid;gap:16px;min-width:0">
            <x-ins.panel title="Commercial profile" :link="$canEdit ? route('admin.clients.edit', $profile->user_id) : null" link-text="Edit">
                <dl class="os-kv">
                    <dt>Customer type</dt><dd>{{ $profile->customer_type ?: '—' }}{{ $profile->industry ? ' · ' . $profile->industry : '' }}</dd>
                    @if($profile->trade_name)<dt>Trade name</dt><dd>{{ $profile->trade_name }}</dd>@endif
                    <dt>PAN</dt><dd>{!! $profile->pan ? '<span class="os-code">' . e($profile->pan) . '</span>' : '—' !!}</dd>
                    <dt>GST</dt><dd>{{ \App\Models\Client::GST_TREATMENTS[$profile->gst_treatment] ?? '—' }}{!! $profile->gstin ? ' · <span class="os-code">' . e($profile->gstin) . '</span>' : '' !!}</dd>
                    <dt>TDS</dt><dd>{{ $profile->tds_applicable ? 'Deducts' . ($profile->tds_rate ? ' ' . (float) $profile->tds_rate . '%' : '') : 'No' }}</dd>
                    <dt>Rating</dt><dd>{!! $profile->rating ? '<span class="os-pill ' . (['A' => 'is-pos', 'B' => 'is-info', 'C' => 'is-warn', 'D' => 'is-neg'][$profile->rating]) . '">' . e(\App\Models\Client::RATINGS[$profile->rating]) . '</span>' : '—' !!}</dd>
                    <dt>Pays</dt><dd>{{ \App\Models\Client::PAYMENT_BEHAVIOURS[$profile->payment_behaviour] ?? '—' }}</dd>
                    <dt>Owner</dt><dd>{{ $profile->relationshipOwner?->name ?? '—' }}</dd>
                </dl>
            </x-ins.panel>

            <x-ins.panel title="Site addresses" :sub="$profile->sites->count() . ' ' . \Illuminate\Support\Str::plural('site', $profile->sites->count()) . ' besides the billing address'">
                @if($canEdit)
                    <x-slot:head><button type="button" class="ins-btn" data-bs-toggle="modal" data-bs-target="#siteModal" data-mode="create"><i class="fa-solid fa-plus"></i> Add site</button></x-slot:head>
                @endif
                <div class="py-2" style="border-bottom:1px solid var(--ins-line)">
                    <div class="fw-semibold" style="font-size:13.5px"><i class="fa-solid fa-file-invoice me-1" style="color:var(--ins-brand)"></i> Billing address</div>
                    <div class="os-muted">{{ collect([$profile->address, $profile->client_state, $profile->pincode])->filter()->implode(', ') ?: '—' }}</div>
                </div>
                @foreach($profile->sites as $s)
                    <div class="d-flex gap-2 py-2" style="border-bottom:1px solid var(--ins-line)">
                        <div class="flex-grow-1">
                            <div class="fw-semibold" style="font-size:13.5px"><i class="fa-solid fa-location-dot me-1" style="color:var(--ins-brand)"></i> {{ $s->label }}</div>
                            <div class="os-muted">{{ $s->fullAddress() }}</div>
                            @if($s->contact_name || $s->contact_phone)<div style="font-size:12.5px">{{ $s->contact_name }} {{ $s->contact_phone }}</div>@endif
                        </div>
                        @if($canEdit)
                            <div class="text-nowrap">
                                <button type="button" class="os-icon-btn" data-bs-toggle="modal" data-bs-target="#siteModal" data-mode="edit"
                                        data-record="{{ json_encode($s->only(['id', 'label', 'address', 'city', 'state', 'pincode', 'contact_name', 'contact_phone'])) }}"><i class="fa-solid fa-pen"></i></button>
                                <form method="POST" action="{{ route('admin.client-sites.destroy', $s) }}" class="d-inline" onsubmit="return confirm('Remove site {{ $s->label }}?')">@csrf @method('DELETE')<button class="os-icon-btn"><i class="fa-regular fa-trash-can"></i></button></form>
                            </div>
                        @endif
                    </div>
                @endforeach
            </x-ins.panel>
        </div>

        <div style="display:grid;gap:16px;min-width:0">
            @include('partials.contacts-panel', ['owner' => $profile, 'storeRoute' => route('admin.client-contacts.store', $profile), 'canEdit' => $canEdit])

            <x-ins.panel title="Pre-sales history" :flush="true">
                <div class="ins-table-wrap">
                    <table class="ins-table">
                        <tbody>
                        @foreach($leads as $l)
                            <tr><td><i class="fa-solid fa-user-plus os-muted"></i></td><td><a href="{{ route('leads.show', $l) }}">{{ $l->lead_id }}</a> {{ $l->project_name ?: $l->name }}</td><td class="text-end"><span class="os-pill is-muted">{{ $l->leadStatus?->name }}</span></td></tr>
                        @endforeach
                        @foreach($estimates as $e)
                            <tr><td><i class="fa-solid fa-calculator os-muted"></i></td><td><a href="{{ route('admin.estimates.show', $e) }}">{{ $e->estimate_no }}</a> {{ $e->title }}</td><td class="text-end">{{ inr($e->currentVersion?->selling_value ?? 0) }}</td></tr>
                        @endforeach
                        @foreach($quotes as $q)
                            <tr><td><i class="fa-solid fa-file-invoice os-muted"></i></td><td><a href="{{ route('admin.quotations.show', $q) }}">{{ $q->quotation_no }}</a> {{ \Illuminate\Support\Str::limit($q->subject, 40) }}</td><td class="text-end"><span class="os-pill is-{{ ['accepted' => 'pos', 'rejected' => 'neg', 'sent' => 'info'][$q->status] ?? 'muted' }}">{{ ucfirst($q->status) }}</span> {{ inr($q->grand_total) }}</td></tr>
                        @endforeach
                        @if($leads->isEmpty() && $estimates->isEmpty() && $quotes->isEmpty())
                            <tr><td colspan="3"><div class="ins-empty">No leads, estimates or quotations linked yet.</div></td></tr>
                        @endif
                        </tbody>
                    </table>
                </div>
                @if(auth()->user()->hasPermission('estimates.create'))
                    <div class="p-3"><a class="ins-btn ins-btn-primary" href="{{ route('admin.estimates.create', ['client' => $profile->id]) }}"><i class="fa-solid fa-calculator"></i> New estimate for this client</a></div>
                @endif
            </x-ins.panel>
        </div>
    </div>
</div>

@if($canEdit)
<div class="modal fade" id="siteModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" class="modal-content" data-create="{{ route('admin.client-sites.store', $profile) }}" data-update="{{ route('admin.client-sites.update', '__ID__') }}">
            @csrf <input type="hidden" name="_method" value="POST">
            <div class="modal-header"><h5 class="modal-title" data-title-create="Add site address" data-title-edit="Edit site address">Site</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-12"><label class="form-label">Label *</label><input name="label" class="form-control" required placeholder="e.g. Salt Lake outlet, Puri resort"></div>
                    <div class="col-12"><label class="form-label">Address *</label><input name="address" class="form-control" required maxlength="500"></div>
                    <div class="col-md-5"><label class="form-label">City</label><input name="city" class="form-control"></div>
                    <div class="col-md-4"><label class="form-label">State</label><select name="state" class="form-select"><option value="">—</option>@foreach($states as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
                    <div class="col-md-3"><label class="form-label">PIN</label><input name="pincode" class="form-control" maxlength="6" inputmode="numeric"></div>
                    <div class="col-md-6"><label class="form-label">Site contact</label><input name="contact_name" class="form-control"></div>
                    <div class="col-md-6"><label class="form-label">Site phone</label><input name="contact_phone" class="form-control" inputmode="tel"></div>
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="ins-btn" data-bs-dismiss="modal">Cancel</button><button class="ins-btn ins-btn-primary">Save</button></div>
        </form>
    </div>
</div>
@push('scripts')
<script>
(function () {
    var modal = document.getElementById('siteModal');
    modal.addEventListener('show.bs.modal', function (ev) {
        var btn = ev.relatedTarget, form = modal.querySelector('form'), title = modal.querySelector('.modal-title');
        var edit = btn && btn.dataset.mode === 'edit', rec = edit ? JSON.parse(btn.dataset.record) : {};
        form.reset();
        form.action = edit ? form.dataset.update.replace('__ID__', rec.id) : form.dataset.create;
        form.querySelector('[name=_method]').value = edit ? 'PUT' : 'POST';
        title.textContent = edit ? title.dataset.titleEdit : title.dataset.titleCreate;
        Object.keys(rec).forEach(function (k) { if (form.elements[k]) form.elements[k].value = rec[k] === null ? '' : rec[k]; });
    });
})();
</script>
@endpush
@endif
