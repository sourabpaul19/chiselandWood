@extends('layouts.admin')
@section('title', $vendor->displayName())

@section('content')
@php
    $u = auth()->user();
    $tone = ['draft' => 'muted', 'pending' => 'warn', 'approved' => 'info', 'rejected' => 'neg', 'partially_paid' => 'brand', 'paid' => 'pos'];
    $gTone = ['A' => 'pos', 'B' => 'info', 'C' => 'warn', 'D' => 'neg'];
    $stars = fn ($n) => $n ? str_repeat('★', $n) . str_repeat('☆', 5 - $n) : '—';
@endphp
<x-ins.page :title="$vendor->displayName()" eyebrow="Supplier" :printable="true"
            :subtitle="$vendor->inventory_vendor_id . ' · ' . ($vendor->category?->name ?? 'Supplier') . ' · ' . $vendor->inventory_vendor_state . ($vendor->gstin ? ' · GSTIN ' . $vendor->gstin : '')">
    <x-slot:actions>
        @if($u->hasPermission('inventory_vendors.edit'))<button class="ins-btn" data-bs-toggle="modal" data-bs-target="#profileModal"><i class="fa-solid fa-id-card"></i> Supplier profile</button>@endif
        @if($u->hasPermission('payables.create'))<a href="{{ route('admin.vendor-bills.create', ['vendor' => $vendor->id]) }}" class="ins-btn">Enter bill</a>
            <a href="{{ route('admin.vendor-payments.create', ['vendor' => $vendor->id]) }}" class="ins-btn ins-btn-primary">Record payment</a>@endif
    </x-slot:actions>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Outstanding" :value="inr_short($outstanding)" icon="fa-file-invoice-dollar" tone="hero"><span>{{ inr_short($pendingApproval) }} awaiting approval</span></x-ins.kpi>
        <x-ins.kpi label="Grade" :value="$vendor->grade ? \App\Models\InventoryVendor::GRADES[$vendor->grade] : '—'" icon="fa-award" :tone="$vendor->grade === 'D' ? 'neg' : 'info'">
            <span>{{ ucfirst($vendor->approval_status) }}{{ $vendor->overallRating() ? ' · ' . $vendor->overallRating() . ' / 5' : '' }}</span>
        </x-ins.kpi>
        <x-ins.kpi label="On-time delivery" :value="$score['on_time'] === null ? '—' : $score['on_time'] . '%'" icon="fa-truck-fast" :tone="$score['on_time'] === null ? null : ($score['on_time'] < 70 ? 'neg' : 'pos')"><span>GRN date vs PO delivery date</span></x-ins.kpi>
        <x-ins.kpi label="Rejection rate" :value="$score['rejection'] === null ? '—' : $score['rejection'] . '%'" icon="fa-ban" :tone="$score['rejection'] > 3 ? 'neg' : null"><span>rejected at GRN</span></x-ins.kpi>
    </div>

    <div class="ins-grid ins-g-main" style="align-items:start">
        <div style="display:grid;gap:16px;min-width:0">
            <x-ins.panel title="Bills" :flush="true">
                <table class="ins-table">
                    <thead><tr><th>Bill</th><th>PO</th><th>Due</th><th class="text-end">Net</th><th class="text-end">Balance</th><th>Status</th></tr></thead>
                    <tbody>
                    @forelse($bills as $b)
                        <tr><td><a href="{{ route('admin.vendor-bills.show', $b) }}">{{ $b->bill_no }}</a><div class="os-muted">inv {{ $b->vendor_invoice_no }} · {{ $b->vendor_invoice_date->format('d M Y') }}</div></td>
                            <td>{{ $b->purchaseOrder?->po_number ?? '—' }}</td><td class="{{ $b->isOverdue() ? 'ins-neg' : '' }}">{{ $b->due_date?->format('d M Y') }}</td>
                            <td class="text-end">{{ inr($b->net_payable) }}</td><td class="text-end fw-semibold">{{ $b->balance() > 0 ? inr($b->balance()) : '—' }}</td>
                            <td><span class="os-pill is-{{ $b->isOverdue() ? 'neg' : ($tone[$b->status] ?? 'muted') }}">{{ $b->isOverdue() ? 'Overdue' : \App\Models\VendorBill::STATUSES[$b->status] }}</span></td></tr>
                    @empty
                        <tr><td colspan="6"><div class="ins-empty">No bills.</div></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </x-ins.panel>
            <x-ins.panel title="Payments" :flush="true">
                <table class="ins-table"><tbody>
                @forelse($payments as $p)
                    <tr><td><a href="{{ route('admin.vendor-payments.show', $p) }}">{{ $p->payment_no }}</a> · {{ $p->payment_date->format('d M Y') }}<div class="os-muted">{{ $p->mode }} {{ $p->reference }} · {{ $p->allocations->map(fn ($a) => $a->bill?->bill_no)->implode(', ') }}</div></td>
                        <td class="text-end fw-semibold">{{ inr($p->amount) }}</td></tr>
                @empty
                    <tr><td><div class="ins-empty">No payments.</div></td></tr>
                @endforelse
                </tbody></table>
            </x-ins.panel>
        </div>
        <div style="display:grid;gap:16px">
            <x-ins.panel title="Scorecard">
                <dl class="os-kv">
                    <dt>Quality</dt><dd style="color:var(--ins-warn)">{{ $stars($vendor->quality_rating) }}</dd>
                    <dt>Delivery</dt><dd style="color:var(--ins-warn)">{{ $stars($vendor->delivery_rating) }}</dd>
                    <dt>Price</dt><dd style="color:var(--ins-warn)">{{ $stars($vendor->price_rating) }}</dd>
                    <dt>Credit</dt><dd style="color:var(--ins-warn)">{{ $stars($vendor->credit_rating) }}</dd>
                    <dt>Orders</dt><dd>{{ $score['po_count'] }} POs · {{ inr($score['po_value']) }}</dd>
                    <dt>RFQs won</dt><dd>{{ $score['rfq_win'] !== null ? $score['rfq_win'] . '% of ' . $score['rfq_quoted'] . ' quoted' : '—' }}</dd>
                    <dt>Projects</dt><dd>{{ $score['projects']->implode(', ') ?: '—' }}</dd>
                </dl>
            </x-ins.panel>
            <x-ins.panel title="Commercial">
                <dl class="os-kv">
                    <dt>PAN</dt><dd>{{ $vendor->pan ?: '—' }}</dd>
                    <dt>GST</dt><dd>{{ $vendor->gst_treatment ? ucfirst($vendor->gst_treatment) : '—' }}</dd>
                    <dt>TDS</dt><dd>{{ $vendor->tds_applicable ? (float) $vendor->tds_rate . '%' : 'No' }}</dd>
                    <dt>Credit</dt><dd>{{ $vendor->credit_days !== null ? $vendor->credit_days . ' days' : '—' }}</dd>
                    <dt>Bank</dt><dd>{{ $vendor->bank_name ? $vendor->bank_name . ' ' . $vendor->maskedBankAccount() . ' ' . $vendor->ifsc : '—' }}</dd>
                    <dt>Contact</dt><dd>{{ collect([$vendor->contact_person, $vendor->phone, $vendor->email])->filter()->implode(' · ') }}</dd>
                </dl>
            </x-ins.panel>
        </div>
    </div>
</x-ins.page>

@if($u->hasPermission('inventory_vendors.edit'))
<div class="modal fade" id="profileModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form method="POST" action="{{ route('admin.inventory-vendors.profile', $vendor) }}" class="modal-content" autocomplete="off">
            @csrf
            <div class="modal-header"><h5 class="modal-title">Supplier profile</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-4"><label class="form-label">Grade</label><select name="grade" class="form-select"><option value="">—</option>@foreach(\App\Models\InventoryVendor::GRADES as $k => $g)<option value="{{ $k }}" @selected($vendor->grade === $k)>{{ $g }}</option>@endforeach</select></div>
                    <div class="col-md-4"><label class="form-label">Approval</label><select name="approval_status" class="form-select">@foreach(['approved' => 'Approved', 'pending' => 'Pending', 'blacklisted' => 'Blacklisted'] as $k => $l)<option value="{{ $k }}" @selected($vendor->approval_status === $k)>{{ $l }}</option>@endforeach</select></div>
                    <div class="col-md-4"><label class="form-label">Credit days</label><input type="number" min="0" name="credit_days" class="form-control" value="{{ $vendor->credit_days }}"></div>
                    @foreach(['quality_rating' => 'Quality', 'delivery_rating' => 'Delivery', 'price_rating' => 'Price', 'credit_rating' => 'Credit'] as $k => $l)
                        <div class="col-md-3"><label class="form-label">{{ $l }} (1-5)</label><select name="{{ $k }}" class="form-select"><option value="">—</option>@for($i = 5; $i >= 1; $i--)<option value="{{ $i }}" @selected($vendor->{$k} == $i)>{{ $i }}</option>@endfor</select></div>
                    @endforeach
                    <div class="col-md-4"><label class="form-label">PAN</label><input name="pan" class="form-control text-uppercase" maxlength="10" value="{{ $vendor->pan }}"></div>
                    <div class="col-md-4"><label class="form-label">GST treatment</label><select name="gst_treatment" class="form-select"><option value="">—</option>@foreach(['registered', 'unregistered', 'composition', 'sez', 'overseas'] as $g)<option value="{{ $g }}" @selected($vendor->gst_treatment === $g)>{{ ucfirst($g) }}</option>@endforeach</select></div>
                    <div class="col-md-4"><label class="form-label">TDS</label><div class="d-flex gap-2 align-items-center"><label class="form-check mb-0 text-nowrap"><input type="checkbox" name="tds_applicable" value="1" class="form-check-input" @checked($vendor->tds_applicable)> Deduct</label>
                        <input type="number" step="0.01" min="0" max="20" name="tds_rate" class="form-control" value="{{ $vendor->tds_rate !== null ? (float) $vendor->tds_rate : '' }}" placeholder="%"></div></div>
                    <div class="col-md-4"><label class="form-label">Bank</label><input name="bank_name" class="form-control" value="{{ $vendor->bank_name }}"></div>
                    <div class="col-md-4"><label class="form-label">Account no.</label><input name="bank_account" class="form-control" inputmode="numeric" placeholder="{{ $vendor->maskedBankAccount() ?? '' }}" autocomplete="off"><div class="form-text">Stored encrypted. Blank keeps the current one.</div></div>
                    <div class="col-md-4"><label class="form-label">IFSC</label><input name="ifsc" class="form-control text-uppercase" maxlength="11" value="{{ $vendor->ifsc }}"></div>
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="ins-btn" data-bs-dismiss="modal">Cancel</button><button class="ins-btn ins-btn-primary">Save</button></div>
        </form>
    </div>
</div>
@endif
@endsection
