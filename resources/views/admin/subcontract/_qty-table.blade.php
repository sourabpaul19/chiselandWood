{{-- Quantity claim table, shared by the admin RA form and the contractor portal. Needs $wo (items loaded) and $certified [itemId => qty]. --}}
<div class="ins-table-wrap">
    <table class="ins-table" id="qty-table">
        <thead><tr><th>Item</th><th class="text-end">WO qty</th><th class="text-end">Billed so far</th><th class="text-end">Balance</th><th class="text-end" style="width:140px">This bill</th><th class="text-end">Rate</th><th class="text-end">Amount</th></tr></thead>
        <tbody>
        @foreach($wo->items as $it)
            @php $prev = (float) ($certified[$it->id] ?? 0); $bal = max(0, (float) $it->quantity - $prev); @endphp
            <tr>
                <td>{{ $it->description }}</td>
                <td class="text-end">{{ (float) $it->quantity }} {{ $it->uom }}</td>
                <td class="text-end os-muted">{{ $prev }}</td>
                <td class="text-end">{{ $bal }}</td>
                <td><input type="number" step="0.001" min="0" max="{{ $bal }}" name="qty[{{ $it->id }}]" value="{{ old('qty.' . $it->id) }}" class="form-control form-control-sm text-end qty" data-rate="{{ (float) $it->rate }}" @disabled($bal <= 0)></td>
                <td class="text-end">{{ inr($it->rate) }}</td>
                <td class="text-end amt"></td>
            </tr>
        @endforeach
        </tbody>
        <tfoot><tr><th colspan="6" class="text-end">Gross this bill</th><th class="text-end" id="qty-total">₹0</th></tr></tfoot>
    </table>
</div>
@push('scripts')
<script>
(function () {
    var t = document.getElementById('qty-table'); if (!t) return;
    function calc() {
        var s = 0;
        t.querySelectorAll('.qty').forEach(function (i) { var a = (parseFloat(i.value) || 0) * parseFloat(i.dataset.rate); s += a; i.closest('tr').querySelector('.amt').textContent = a ? Insights.inr(a) : ''; });
        document.getElementById('qty-total').textContent = Insights.inr(s);
    }
    t.addEventListener('input', calc); calc();
})();
</script>
@endpush
