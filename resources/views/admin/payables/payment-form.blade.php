@extends('layouts.admin')
@section('title', 'Record supplier payment')

@section('content')
<x-ins.page title="Record supplier payment" eyebrow="Payables" :printable="false"
            subtitle="Record a payment already made from the bank, and choose which approved bills it settles. This does not send money.">
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    @if(!$vendor)
        <x-ins.panel title="Pay which supplier?">
            <form method="GET" class="d-flex gap-2"><select name="vendor" class="form-select" style="max-width:420px">@foreach($vendors as $v)<option value="{{ $v->id }}">{{ $v->displayName() }}</option>@endforeach</select>
                <button class="ins-btn ins-btn-primary">Show approved bills</button></form>
            @if($vendors->isEmpty())<p class="os-muted mt-2 mb-0">No supplier has approved, unpaid bills.</p>@endif
        </x-ins.panel>
    @else
        <form method="POST" action="{{ route('admin.vendor-payments.store') }}">
            @csrf
            <input type="hidden" name="inventory_vendor_id" value="{{ $vendor->id }}">
            <div class="ins-grid ins-g-main" style="align-items:start">
                <x-ins.panel :title="'Approved bills · ' . $vendor->displayName()" :flush="true">
                    <table class="ins-table">
                        <thead><tr><th>Bill</th><th>Due</th><th class="text-end">Balance</th><th style="width:160px">Pay now ₹</th></tr></thead>
                        <tbody>
                        @forelse($bills as $b)
                            <tr>
                                <td><a href="{{ route('admin.vendor-bills.show', $b) }}" target="_blank">{{ $b->bill_no }}</a><div class="os-muted">inv {{ $b->vendor_invoice_no }}</div></td>
                                <td class="{{ $b->isOverdue() ? 'ins-neg' : '' }}">{{ $b->due_date?->format('d M Y') }}</td>
                                <td class="text-end">{{ inr($b->balance()) }}</td>
                                <td><input type="number" step="0.01" min="0" max="{{ $b->balance() }}" name="alloc[{{ $b->id }}]" class="form-control form-control-sm alloc" data-max="{{ $b->balance() }}" value="{{ old('alloc.' . $b->id, $preselect === $b->id ? $b->balance() : '') }}"></td>
                            </tr>
                        @empty
                            <tr><td colspan="4"><div class="ins-empty">No approved, unpaid bills for this supplier.</div></td></tr>
                        @endforelse
                        </tbody>
                        <tfoot><tr class="fw-semibold"><td colspan="3" class="text-end">Payment total</td><td id="p-total">—</td></tr></tfoot>
                    </table>
                    <div class="p-3"><button type="button" class="ins-btn" id="pay-all">Pay all in full</button></div>
                </x-ins.panel>
                <div style="display:grid;gap:16px">
                    <x-ins.panel title="Payment">
                        <div class="d-grid gap-3">
                            <div><label class="form-label">Date *</label><input type="date" name="payment_date" class="form-control" required max="{{ today()->toDateString() }}" value="{{ old('payment_date', today()->toDateString()) }}"></div>
                            <div><label class="form-label">Mode *</label><select name="mode" class="form-select">@foreach(\App\Models\VendorPayment::MODES as $m)<option @selected(old('mode') === $m)>{{ $m }}</option>@endforeach</select></div>
                            <div><label class="form-label">UTR / cheque no.</label><input name="reference" class="form-control" maxlength="80" value="{{ old('reference') }}"></div>
                            <div><label class="form-label">Notes</label><input name="notes" class="form-control" maxlength="500" value="{{ old('notes') }}"></div>
                            @if($vendor->maskedBankAccount())<p class="os-muted mb-0">Paid to {{ $vendor->bank_name }} {{ $vendor->maskedBankAccount() }} {{ $vendor->ifsc }}</p>@endif
                        </div>
                    </x-ins.panel>
                    <div class="d-flex gap-2 justify-content-end"><a href="{{ route('admin.vendor-payments.index') }}" class="ins-btn">Cancel</a><button class="ins-btn ins-btn-primary">Record payment</button></div>
                </div>
            </div>
        </form>
    @endif
</x-ins.page>
@endsection

@push('scripts')
<script>
(function () {
    function total() { var t = 0; document.querySelectorAll('.alloc').forEach(function (i) { t += parseFloat(i.value) || 0; }); var el = document.getElementById('p-total'); if (el) el.textContent = Insights.inr(t); }
    document.addEventListener('input', total);
    var all = document.getElementById('pay-all');
    if (all) all.addEventListener('click', function () { document.querySelectorAll('.alloc').forEach(function (i) { i.value = i.dataset.max; }); total(); });
    total();
})();
</script>
@endpush
