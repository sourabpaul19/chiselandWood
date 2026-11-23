{{-- Receipt against a service / RA tax invoice. Needs $inv, $banks, optional $tds (expected TDS) --}}
@php $due = $inv->balanceDue(); $tds = min($tds ?? 0, $due); @endphp
<form method="POST" action="{{ route('admin.collections.receive', $inv) }}" class="d-grid gap-2 receipt-form">@csrf
    <div class="d-flex gap-2"><input type="date" name="payment_date" class="form-control" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}">
        <select name="mode" class="form-select">@foreach(['NEFT', 'RTGS', 'IMPS', 'UPI', 'Cheque', 'Cash'] as $m)<option>{{ $m }}</option>@endforeach</select></div>
    <div class="d-flex gap-2">
        <div class="flex-fill"><label class="form-label mb-0 os-muted" style="font-size:12px">Received in bank</label><input type="number" step="0.01" min="1" name="amount" class="form-control" value="{{ round($due - $tds, 2) }}"></div>
        <div style="width:42%"><label class="form-label mb-0 os-muted" style="font-size:12px">TDS deducted</label><input type="number" step="0.01" min="0" name="tds_amount" class="form-control" value="{{ round($tds, 2) }}"></div>
    </div>
    <select name="bank_account_id" class="form-select">@foreach($banks as $a)<option value="{{ $a->id }}" @selected($a->system_key === 'bank_collections')>{{ $a->name }}</option>@endforeach</select>
    <input name="reference" class="form-control" placeholder="UTR / cheque no.">
    <div class="os-muted" style="font-size:12px">Due now {{ inr($due) }}. Received + TDS must not exceed it.</div>
    <button class="ins-btn ins-btn-primary">Record receipt</button>
</form>
