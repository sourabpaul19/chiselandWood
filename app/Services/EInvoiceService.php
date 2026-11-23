<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\ServiceInvoice;
use Illuminate\Support\Facades\DB;

/**
 * E-invoice (IRN) for B2B tax invoices. Builds the NIC IRP JSON (schema 1.1) for upload on the IRP / offline tool
 * and records the IRN and acknowledgement that the IRP returns. Direct generation needs a GSP account (not configured).
 */
class EInvoiceService
{
    /** Invoices that need an IRN: final, not cancelled, buyer registered for GST. */
    public function register()
    {
        $svc = ServiceInvoice::with(['client.user', 'project'])->where('is_final', 1)->where('status', '!=', 'cancelled')->latest('invoice_date')->get();
        $prod = Invoice::with(['client.user', 'project'])->where('is_final', 1)->where('status', '!=', 'cancelled')->latest('invoice_date')->get();

        return $svc->map(fn ($i) => (object) ['inv' => $i, 'kind' => 'service'])->concat($prod->map(fn ($i) => (object) ['inv' => $i, 'kind' => 'product']))
            ->map(function ($r) {
                $r->b2b = (bool) $r->inv->client?->gstin;
                $r->issues = $r->b2b ? $this->issues($r->inv, $r->kind) : [];
                $r->status = $r->inv->irn ? 'generated' : ($r->b2b ? ($r->issues ? 'blocked' : 'pending') : 'not_applicable');

                return $r;
            })->sortBy(fn ($r) => ['pending' => 0, 'blocked' => 1, 'generated' => 2, 'not_applicable' => 3][$r->status] . $r->inv->invoice_date)->values();
    }

    public function seller(): array
    {
        $co = DB::table('companies')->where('is_default', true)->first();
        $br = DB::table('branches')->where('company_id', $co->id)->where('is_head_office', true)->first() ?? DB::table('branches')->where('company_id', $co->id)->first();

        return ['Gstin' => $br?->gstin, 'LglNm' => $co->legal_name, 'TrdNm' => $co->trade_name ?: null, 'Addr1' => mb_substr($br?->address ?? $co->address ?? '', 0, 100),
            'Loc' => self::place($br?->address ?? $co->address), 'Pin' => (int) ($br?->pincode ?? $co->pincode), 'Stcd' => substr((string) $br?->gstin, 0, 2) ?: '19'];
    }

    /** Town / city for the IRP 'Loc' field: the last part of the address. */
    public static function place(?string $address): string
    {
        $p = trim(preg_replace('/\s*-?\s*\d{6}\s*$/', '', (string) \Illuminate\Support\Str::afterLast((string) $address, ',')));

        return mb_substr(strlen($p) >= 3 ? $p : 'NA', 0, 50);
    }

    /** What would make the IRP reject this invoice. */
    public function issues($inv, string $kind): array
    {
        $s = $this->seller();
        $c = $inv->client;
        $out = [];
        if (!preg_match('/^\d{2}[A-Z]{5}\d{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/', (string) $s['Gstin'])) { $out[] = 'Our GSTIN is missing or invalid (Organisation → branches).'; }
        if (!preg_match('/^\d{6}$/', (string) $s['Pin'])) { $out[] = 'Our PIN code is missing.'; }
        if (!preg_match('/^\d{2}[A-Z]{5}\d{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/', (string) $c?->gstin)) { $out[] = 'Client GSTIN is invalid.'; }
        if (!preg_match('/^\d{6}$/', (string) $c?->pincode)) { $out[] = 'Client PIN code is missing.'; }
        if (!trim((string) $c?->address)) { $out[] = 'Client address is missing.'; }
        if ($kind === 'product' && $inv->items()->where(fn ($q) => $q->whereNull('hsn')->orWhere('hsn', ''))->exists()) { $out[] = 'Some lines have no HSN code.'; }
        if (mb_strlen((string) $inv->invoice_no) > 16) { $out[] = "Invoice number is longer than 16 characters (IRP limit)."; }
        if ($inv->invoice_date && \Carbon\Carbon::parse($inv->invoice_date)->lt(today()->subDays(30))) { $out[] = 'Older than 30 days - the IRP will not accept it (reporting time limit).'; }

        return $out;
    }

    /** NIC e-invoice JSON (schema 1.1). */
    public function payload($inv, string $kind): array
    {
        $c = $inv->client;
        $intra = (float) $inv->igst == 0;
        $sac = setting('einvoice_default_sac', '995419');
        $items = [];
        foreach ($inv->items as $i => $it) {
            if ($kind === 'service') {
                $ass = round((float) $it->taxable_amount, 2);
                $items[] = ['SlNo' => (string) ($i + 1), 'PrdDesc' => mb_substr($it->service_name, 0, 300), 'IsServc' => 'Y', 'HsnCd' => $sac, 'Qty' => 1, 'Unit' => 'OTH',
                    'UnitPrice' => $ass, 'TotAmt' => $ass, 'Discount' => 0, 'AssAmt' => $ass, 'GstRt' => (float) $it->gst_rate,
                    'CgstAmt' => round((float) $it->cgst, 2), 'SgstAmt' => round((float) $it->sgst, 2), 'IgstAmt' => round((float) $it->igst, 2), 'TotItemVal' => round((float) $it->total_price, 2)];
            } else {
                $ass = round((float) $it->taxable_amount, 2);
                $items[] = ['SlNo' => (string) ($i + 1), 'PrdDesc' => mb_substr($it->inventoryItem?->name ?? 'Item', 0, 300), 'IsServc' => 'N', 'HsnCd' => (string) $it->hsn, 'Qty' => (float) $it->quantity,
                    'Unit' => 'NOS', 'UnitPrice' => round((float) $it->unit_price, 2), 'TotAmt' => round((float) $it->item_subtotal, 2), 'Discount' => round((float) $it->discount_amount, 2),
                    'AssAmt' => $ass, 'GstRt' => (float) $it->gst_rate, 'CgstAmt' => round((float) $it->cgst, 2), 'SgstAmt' => round((float) $it->sgst, 2),
                    'IgstAmt' => round((float) $it->igst, 2), 'TotItemVal' => round($ass + (float) $it->cgst + (float) $it->sgst + (float) $it->igst, 2)];
            }
        }
        $ass = round(array_sum(array_column($items, 'AssAmt')), 2);

        return [
            'Version' => '1.1',
            'TranDtls' => ['TaxSch' => 'GST', 'SupTyp' => 'B2B', 'RegRev' => 'N', 'IgstOnIntra' => 'N'],
            'DocDtls' => ['Typ' => 'INV', 'No' => $inv->invoice_no, 'Dt' => \Carbon\Carbon::parse($inv->invoice_date)->format('d/m/Y')],
            'SellerDtls' => array_filter($this->seller(), fn ($v) => $v !== null),
            'BuyerDtls' => ['Gstin' => $c?->gstin, 'LglNm' => $c?->company_name ?: $c?->user?->name, 'Pos' => substr((string) $c?->gstin, 0, 2),
                'Addr1' => mb_substr((string) $c?->address, 0, 100), 'Loc' => self::place($c?->address), 'Pin' => (int) $c?->pincode, 'Stcd' => substr((string) $c?->gstin, 0, 2)],
            'ItemList' => $items,
            'ValDtls' => ['AssVal' => $ass, 'CgstVal' => round((float) $inv->cgst, 2), 'SgstVal' => round((float) $inv->sgst, 2), 'IgstVal' => round((float) $inv->igst, 2),
                'Discount' => 0, 'TotInvVal' => round((float) $inv->grand_total, 2)],
        ];
    }
}
