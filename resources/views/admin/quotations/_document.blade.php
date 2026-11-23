{{-- The quotation document. Plain table layout so it renders the same on screen and in DomPDF. $q, $groups, $forPdf --}}
@php
    $forPdf ??= false;
    $logo = setting('logo');
    $logoSrc = $logo && file_exists(public_path('storage/' . $logo)) ? ($forPdf ? public_path('storage/' . $logo) : asset('storage/' . $logo)) : null;
    $para = fn ($t) => nl2br(e($t));
    $lines = fn ($t) => collect(preg_split('/\r?\n/', (string) $t))->map(fn ($l) => trim($l, " \t-•"))->filter();
    $taxLabel = $q->gst_type === 'cgst_sgst' ? 'CGST ' . ((float) $q->gst_rate / 2) . '% + SGST ' . ((float) $q->gst_rate / 2) . '%' : 'IGST ' . (float) $q->gst_rate . '%';
    $n = 0;
@endphp
<div class="qd">
    <table class="qd-head" width="100%">
        <tr>
            <td style="vertical-align:top">
                @if($logoSrc)<img src="{{ $logoSrc }}" style="height:36px;margin-bottom:6px"><br>@endif
                <b style="font-size:15px">{{ setting('company_name') }}</b><br>
                <span class="qd-muted">{{ setting('company_address') }}<br>GSTIN {{ setting('gstin') }}</span>
            </td>
            <td style="vertical-align:top;text-align:right">
                <div class="qd-title">QUOTATION</div>
                <table class="qd-meta" align="right">
                    <tr><td>No.</td><td><b>{{ $q->quotation_no }}</b></td></tr>
                    <tr><td>Date</td><td>{{ $q->quotation_date->format('d M Y') }}</td></tr>
                    <tr><td>Valid until</td><td>{{ $q->valid_until->format('d M Y') }}</td></tr>
                    <tr><td>Ref.</td><td>{{ $q->estimate->estimate_no }} V{{ $q->version->version_no }}</td></tr>
                </table>
            </td>
        </tr>
    </table>

    <table width="100%" style="margin-top:14px"><tr><td class="qd-to">
        <span class="qd-muted">To</span><br>
        <b>{{ $q->to_name }}</b>@if($q->to_company)<br>{{ $q->to_company }}@endif
        @if($q->to_address)<br>{{ $q->to_address }}@endif
        @if($q->to_gstin)<br>GSTIN {{ $q->to_gstin }}@endif
    </td></tr></table>

    <p style="margin:16px 0 8px"><b>Subject: {{ $q->subject }}</b></p>
    @if($q->cover_letter)<p>{!! $para($q->cover_letter) !!}</p>@endif

    @if($q->scope)
        <h3 class="qd-h">{{ ++$n }}. Scope of work</h3>
        <p>{!! $para($q->scope) !!}</p>
    @endif

    <h3 class="qd-h">{{ ++$n }}. Bill of quantities</h3>
    <table class="qd-boq" width="100%" cellspacing="0">
        <thead>
        <tr><th style="width:7%">#</th><th>Description</th>
            @if($q->show_rates)<th style="width:9%" class="r">Qty</th><th style="width:8%">Unit</th><th style="width:14%" class="r">Rate (₹)</th>@endif
            <th style="width:16%" class="r">Amount (₹)</th></tr>
        </thead>
        <tbody>
        @foreach($groups as $g)
            <tr class="qd-sec"><td colspan="{{ $q->show_rates ? 5 : 2 }}">{{ $g['code'] !== '—' ? $g['code'] . ' · ' : '' }}{{ $g['name'] }}</td><td class="r">{{ number_format($g['total'], 2) }}</td></tr>
            @if($q->show_rates)
                @foreach($g['items'] as $it)
                    <tr>
                        <td>{{ $it->item_no }}</td>
                        <td><b>{{ $it->name }}</b>@if($it->specification)<br><span class="qd-muted">{{ $it->specification }}</span>@endif
                            @if($it->description)<br><span class="qd-muted">{{ $it->description }}</span>@endif</td>
                        <td class="r">{{ rtrim(rtrim(number_format($it->quantity, 3), '0'), '.') }}</td>
                        <td>{{ $it->uom }}</td>
                        <td class="r">{{ number_format($it->selling_rate, 2) }}</td>
                        <td class="r">{{ number_format($it->selling_amount, 2) }}</td>
                    </tr>
                @endforeach
            @endif
        @endforeach
        </tbody>
    </table>

    <table class="qd-total" width="46%" align="right" cellspacing="0">
        <tr><td>Sub-total</td><td class="r">{{ number_format($q->version->selling_value, 2) }}</td></tr>
        @if((float) $q->discount_amount > 0)<tr><td>Less: special discount</td><td class="r">− {{ number_format($q->discount_amount, 2) }}</td></tr>
            <tr><td>Taxable value</td><td class="r">{{ number_format($q->subtotal, 2) }}</td></tr>@endif
        <tr><td>{{ $taxLabel }}</td><td class="r">{{ number_format((float) $q->cgst + (float) $q->sgst + (float) $q->igst, 2) }}</td></tr>
        <tr class="qd-grand"><td>Total (₹)</td><td class="r">{{ number_format($q->grand_total, 2) }}</td></tr>
    </table>
    <div style="clear:both"></div>

    @if(!empty($q->payment_schedule))
        <h3 class="qd-h">{{ ++$n }}. Payment schedule</h3>
        <table class="qd-boq" width="100%" cellspacing="0">
            <thead><tr><th>Milestone</th><th class="r" style="width:12%">%</th><th class="r" style="width:22%">Amount incl. GST (₹)</th></tr></thead>
            <tbody>
            @foreach($q->payment_schedule as $p)
                <tr><td>{{ $p['milestone'] }}</td><td class="r">{{ rtrim(rtrim(number_format($p['percent'], 2), '0'), '.') }}%</td><td class="r">{{ number_format($q->grand_total * $p['percent'] / 100, 2) }}</td></tr>
            @endforeach
            </tbody>
        </table>
    @endif

    @if($q->timeline)<h3 class="qd-h">{{ ++$n }}. Timeline</h3><p>{{ $q->timeline }}</p>@endif

    @foreach(['exclusions' => 'Exclusions', 'assumptions' => 'Assumptions'] as $k => $label)
        @if($q->{$k})
            <h3 class="qd-h">{{ ++$n }}. {{ $label }}</h3>
            <ul class="qd-list">@foreach($lines($q->{$k}) as $l)<li>{{ $l }}</li>@endforeach</ul>
        @endif
    @endforeach

    @if($q->warranty)<h3 class="qd-h">{{ ++$n }}. Warranty</h3><p>{!! $para($q->warranty) !!}</p>@endif
    @if($q->variation_terms)<h3 class="qd-h">{{ ++$n }}. Variations</h3><p>{!! $para($q->variation_terms) !!}</p>@endif

    <h3 class="qd-h">{{ ++$n }}. Validity</h3>
    <p>This offer is valid until {{ $q->valid_until->format('d F Y') }}.</p>

    @if($q->terms)
        <h3 class="qd-h">{{ ++$n }}. Terms &amp; conditions</h3>
        <ul class="qd-list">@foreach($lines($q->terms) as $l)<li>{{ $l }}</li>@endforeach</ul>
    @endif

    <table width="100%" style="margin-top:34px"><tr>
        <td style="vertical-align:bottom" class="qd-muted">Accepted by client<br><br><br>_________________________<br>Name, signature &amp; date</td>
        <td style="text-align:right;vertical-align:bottom">For <b>{{ setting('company_name') }}</b><br><br><br>_________________________<br>Authorised signatory</td>
    </tr></table>
</div>
