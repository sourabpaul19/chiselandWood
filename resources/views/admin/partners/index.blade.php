@extends('layouts.admin')
@section('title', 'Dealers & architects')

@section('content')
@php
    $u = auth()->user();
    $TY = \App\Models\Partner::TYPES;
    $RS = \App\Models\PartnerRequest::STATUSES; $RT = \App\Models\PartnerRequest::TONES; $RTY = \App\Models\PartnerRequest::TYPES;
    $dealers = $partners->where('type', 'dealer');
    $referrers = $partners->where('type', '!=', 'dealer');
@endphp
<x-ins.page title="Dealers & architects" eyebrow="Retail" export="partner-table"
            subtitle="Dealers buy at their discount on credit; architects and contractors earn commission on what they refer. Each can have a portal login.">
    <x-slot:actions>
        <form method="GET" class="m-0"><select name="type" class="form-select" onchange="this.form.submit()"><option value="">All partners</option>@foreach($TY as $k => $l)<option value="{{ $k }}" @selected(request('type') === $k)>{{ $l }}s</option>@endforeach</select></form>
        @if($u->hasPermission('partners.create'))
            <button class="ins-btn" data-bs-toggle="modal" data-bs-target="#schemeModal"><i class="fa-solid fa-gift"></i> Scheme</button>
            <button class="ins-btn ins-btn-primary" data-bs-toggle="modal" data-bs-target="#pModal" onclick="editPartner(null)"><i class="fa-solid fa-plus"></i> Partner</button>
        @endif
    </x-slot:actions>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Dealers" :value="$dealers->count()" icon="fa-store" tone="hero"><span>{{ inr_short($dealers->sum(fn ($p) => $p->outstanding())) }} outstanding</span></x-ins.kpi>
        <x-ins.kpi label="Architects & contractors" :value="$referrers->count()" icon="fa-compass-drafting" tone="info"><span>{{ $referrers->filter(fn ($p) => $p->user_id)->count() }} on the portal</span></x-ins.kpi>
        <x-ins.kpi label="Commission due" :value="inr_short($referrers->sum(fn ($p) => $p->commissionDue()))" icon="fa-hand-holding-dollar" tone="warn"><span>earned on invoiced sales, not yet paid</span></x-ins.kpi>
        <x-ins.kpi label="Open requests" :value="$requests->count()" icon="fa-inbox" :tone="$requests->count() ? 'warn' : 'pos'"><span>quotations, samples, design help</span></x-ins.kpi>
    </div>

    <x-ins.panel :flush="true">
        <div class="ins-table-wrap"><table class="ins-table" id="partner-table">
            <thead><tr><th>Partner</th><th>Type</th><th>Terms</th><th class="text-end">Outstanding / credit</th><th class="text-end">Commission due</th><th>Portal</th><th></th></tr></thead>
            <tbody>
            @forelse($partners as $p)
                @php $out = $p->type === 'dealer' ? $p->outstanding() : 0; $due = $p->type !== 'dealer' ? $p->commissionDue() : 0; @endphp
                <tr>
                    <td><b>{{ $p->firm ?: $p->name }}</b> <span class="os-muted">{{ $p->partner_code }}</span><div class="os-muted">{{ $p->name }} · {{ $p->phone }}{{ $p->city ? ' · ' . $p->city : '' }}</div></td>
                    <td>{{ $TY[$p->type] }}@if($p->status !== 'active') <span class="os-pill is-muted">inactive</span>@endif</td>
                    <td>@if($p->type === 'dealer'){{ (float) $p->discount_pct }}% off · {{ $p->credit_days }} days @else {{ (float) $p->commission_pct }}% commission @endif</td>
                    <td class="text-end">@if($p->type === 'dealer')<b class="{{ $out > $p->credit_limit ? 'ins-neg' : '' }}">{{ inr($out) }}</b><div class="os-muted">of {{ inr_short($p->credit_limit) }}</div>@else — @endif</td>
                    <td class="text-end">@if($p->type !== 'dealer')<b>{{ inr($due) }}</b><div class="os-muted">earned {{ inr_short($p->commissionEarned()) }}</div>@else — @endif</td>
                    <td>@if($p->user)<span class="os-pill is-pos">{{ $p->user->email }}</span>@else<span class="os-muted">—</span>@endif</td>
                    <td class="text-end text-nowrap">
                        @if($u->hasPermission('partners.edit'))<button class="ins-btn ins-btn-sm" data-bs-toggle="modal" data-bs-target="#pModal" onclick='editPartner({!! json_encode($p->only(['id', 'type', 'name', 'firm', 'phone', 'email', 'gstin', 'state', 'city', 'address', 'discount_pct', 'commission_pct', 'credit_limit', 'credit_days', 'status', 'notes', 'user_id'])) !!})'>Edit</button>@endif
                        @if($due > 0.5 && $u->hasPermission('partners.approve'))<button class="ins-btn ins-btn-sm ins-btn-primary" data-bs-toggle="modal" data-bs-target="#pay{{ $p->id }}">Pay</button>@endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7"><div class="ins-empty">No partners yet.</div></td></tr>
            @endforelse
            </tbody>
        </table></div>
    </x-ins.panel>

    <div class="ins-grid ins-g-main" style="align-items:start">
        <x-ins.panel title="Portal requests" sub="Quotations, samples and design help asked for by architects and dealers" :flush="true" id="requests">
            <table class="ins-table"><tbody>
            @forelse($requests as $q)
                <tr><td><b>{{ $q->request_no }}</b> {{ $RTY[$q->type] }} <span class="os-pill is-{{ $RT[$q->status] }}">{{ $RS[$q->status] }}</span>
                        <div>{{ $q->partner->label() }}{{ $q->project_name ? ' · ' . $q->project_name : '' }}{{ $q->client_name ? ' for ' . $q->client_name : '' }}</div>
                        @if($q->details)<div class="os-muted">{{ $q->details }}</div>@endif
                        @if($q->items)<div class="os-muted small">{{ collect($q->items)->map(fn ($i) => $i['qty'] . ' × ' . $i['name'])->join(', ') }}</div>@endif
                        @if($q->order)<div><a href="{{ route('admin.retail.orders.show', $q->order) }}">{{ $q->order->order_no }} · {{ inr($q->order->grand_total) }}</a></div>@endif</td>
                    <td style="width:270px">
                        @if($u->hasPermission('partners.edit'))
                            <form method="POST" action="{{ route('admin.partners.requests.handle', $q) }}" class="d-grid gap-1">@csrf
                                <select name="status" class="form-select form-select-sm"><option value="in_progress">Working on it</option><option value="done">Done</option><option value="declined">Decline</option></select>
                                <input name="response" class="form-control form-control-sm" placeholder="Reply to the partner">
                                @if($q->type === 'quotation' && !$q->retail_order_id)<label class="form-check small mb-0"><input type="checkbox" name="make_quote" value="1" class="form-check-input" checked> Price it as a quotation order</label>@endif
                                <button class="ins-btn ins-btn-sm">Update</button></form>
                        @endif
                    </td></tr>
            @empty
                <tr><td><div class="ins-empty">No open requests.</div></td></tr>
            @endforelse
            </tbody></table>
        </x-ins.panel>
        <x-ins.panel title="Schemes" sub="Targets with a bonus, shown on the partner portal" :flush="true">
            <table class="ins-table"><tbody>
            @forelse($schemes as $s)
                <tr><td><b>{{ $s->name }}</b><div class="os-muted">{{ $TY[$s->partner_type] }}s · {{ $s->starts_on->format('d M') }} - {{ $s->ends_on->format('d M Y') }}</div></td>
                    <td class="text-end">{{ inr_short($s->target_value) }}<div class="os-muted">+{{ (float) $s->bonus_pct }}% bonus</div></td></tr>
            @empty
                <tr><td><div class="ins-empty">No schemes.</div></td></tr>
            @endforelse
            </tbody></table>
        </x-ins.panel>
    </div>
</x-ins.page>

@if($u->hasPermission('partners.create') || $u->hasPermission('partners.edit'))
<div class="modal fade" id="pModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-lg">
    <form method="POST" action="{{ route('admin.partners.store') }}" class="modal-content" id="pForm">@csrf
        <div class="modal-header"><h5 class="modal-title" id="pTitle">Add a partner</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body"><div class="row g-2">
            <div class="col-md-3"><label class="form-label">Type *</label><select name="type" class="form-select">@foreach($TY as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
            <div class="col-md-5"><label class="form-label">Contact name *</label><input name="name" class="form-control" required></div>
            <div class="col-md-4"><label class="form-label">Firm</label><input name="firm" class="form-control"></div>
            <div class="col-md-4"><label class="form-label">Phone</label><input name="phone" class="form-control"></div>
            <div class="col-md-4"><label class="form-label">Email</label><input type="email" name="email" class="form-control"></div>
            <div class="col-md-4"><label class="form-label">GSTIN</label><input name="gstin" class="form-control"></div>
            <div class="col-md-3"><label class="form-label">State</label><input name="state" class="form-control" placeholder="WB"></div>
            <div class="col-md-3"><label class="form-label">City</label><input name="city" class="form-control"></div>
            <div class="col-md-6"><label class="form-label">Address</label><input name="address" class="form-control"></div>
            <div class="col-md-3"><label class="form-label">Dealer discount %</label><input type="number" step="0.5" min="0" max="50" name="discount_pct" class="form-control"></div>
            <div class="col-md-3"><label class="form-label">Credit limit ₹</label><input type="number" min="0" name="credit_limit" class="form-control"></div>
            <div class="col-md-3"><label class="form-label">Credit days</label><input type="number" min="0" max="120" name="credit_days" class="form-control"></div>
            <div class="col-md-3"><label class="form-label">Commission %</label><input type="number" step="0.5" min="0" max="20" name="commission_pct" class="form-control"></div>
            <div class="col-md-3"><label class="form-label">Status</label><select name="status" class="form-select"><option value="active">Active</option><option value="inactive">Inactive</option></select></div>
            <div class="col-md-9"><label class="form-label">Notes</label><input name="notes" class="form-control"></div>
            <div class="col-12" id="portalRow"><label class="form-check"><input type="checkbox" name="portal" value="1" class="form-check-input" checked> Give a portal login (uses the email; starting password "password", changed at first sign-in)</label></div>
        </div></div>
        <div class="modal-footer"><button type="button" class="ins-btn" data-bs-dismiss="modal">Cancel</button><button class="ins-btn ins-btn-primary">Save</button></div>
    </form></div></div>
@endif

@if($u->hasPermission('partners.create'))
<div class="modal fade" id="schemeModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog">
    <form method="POST" action="{{ route('admin.partners.schemes.store') }}" class="modal-content">@csrf
        <div class="modal-header"><h5 class="modal-title">New scheme</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body row g-2">
            <div class="col-8"><label class="form-label">Name *</label><input name="name" class="form-control" required placeholder="e.g. Winter dealer booster"></div>
            <div class="col-4"><label class="form-label">For *</label><select name="partner_type" class="form-select">@foreach($TY as $k => $l)<option value="{{ $k }}">{{ $l }}s</option>@endforeach</select></div>
            <div class="col-6"><label class="form-label">From *</label><input type="date" name="starts_on" class="form-control" required value="{{ today()->startOfMonth()->toDateString() }}"></div>
            <div class="col-6"><label class="form-label">To *</label><input type="date" name="ends_on" class="form-control" required value="{{ today()->addMonths(3)->endOfMonth()->toDateString() }}"></div>
            <div class="col-6"><label class="form-label">Target (before GST) *</label><input type="number" min="1" name="target_value" class="form-control" required></div>
            <div class="col-6"><label class="form-label">Bonus % on reaching it *</label><input type="number" step="0.5" min="0" max="20" name="bonus_pct" class="form-control" required></div>
            <div class="col-12"><label class="form-label">Description</label><textarea name="description" class="form-control" rows="2"></textarea></div>
        </div>
        <div class="modal-footer"><button type="button" class="ins-btn" data-bs-dismiss="modal">Cancel</button><button class="ins-btn ins-btn-primary">Publish</button></div>
    </form></div></div>
@endif

@if($u->hasPermission('partners.approve'))
    @foreach($referrers as $p)@if($p->commissionDue() > 0.5)
    <div class="modal fade" id="pay{{ $p->id }}" tabindex="-1" aria-hidden="true"><div class="modal-dialog">
        <form method="POST" action="{{ route('admin.partners.payout', $p) }}" class="modal-content">@csrf
            <div class="modal-header"><h5 class="modal-title">Pay commission · {{ $p->label() }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body row g-2">
                <div class="col-6"><label class="form-label">Date</label><input type="date" name="payout_date" class="form-control" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}"></div>
                <div class="col-6"><label class="form-label">Amount (due {{ inr($p->commissionDue()) }})</label><input type="number" step="0.01" min="1" max="{{ $p->commissionDue() }}" name="amount" class="form-control" value="{{ $p->commissionDue() }}"></div>
                <div class="col-4"><label class="form-label">Mode</label><select name="mode" class="form-select"><option>NEFT</option><option>IMPS</option><option>UPI</option><option>Cheque</option></select></div>
                <div class="col-8"><label class="form-label">Reference *</label><input name="reference" class="form-control" required></div>
                <div class="col-12"><label class="form-label">From</label><select name="bank_account_id" class="form-select">@foreach($banks as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></div>
                <div class="col-12"><label class="form-label">Note</label><input name="note" class="form-control"></div>
            </div>
            <div class="modal-footer"><button type="button" class="ins-btn" data-bs-dismiss="modal">Cancel</button><button class="ins-btn ins-btn-primary">Pay</button></div>
        </form></div></div>
    @endif @endforeach
@endif

@push('scripts')
<script>
function editPartner(p) {
    const f = document.getElementById('pForm');
    f.reset();
    f.action = p ? {!! json_encode(url('admin/partners')) !!} + '/' + p.id : {!! json_encode(route('admin.partners.store')) !!};
    document.getElementById('pTitle').textContent = p ? 'Edit ' + (p.firm || p.name) : 'Add a partner';
    document.getElementById('portalRow').style.display = p && p.user_id ? 'none' : '';
    if (p) Object.entries(p).forEach(([k, v]) => { const el = f.elements[k]; if (el && v !== null) el.value = v; });
}
</script>
@endpush
@endsection
