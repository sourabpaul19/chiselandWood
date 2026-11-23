<?php 

use App\Models\Setting;

function setting($key, $default = null)
{
    return Setting::get($key, $default);
}

/**
 * Format an amount in Indian digit grouping, e.g. inr(1500000) => "₹15,00,000".
 */
function inr($amount, int $decimals = 0): string
{
    $amount   = round((float) $amount, $decimals);
    $negative = $amount < 0;
    [$int, $dec] = array_pad(explode('.', number_format(abs($amount), $decimals, '.', '')), 2, null);

    $last3 = substr($int, -3);
    $rest  = substr($int, 0, -3);
    $int   = $rest !== '' && $rest !== false
        ? preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest) . ',' . $last3
        : $last3;

    return ($negative ? '-' : '') . '₹' . $int . ($dec !== null ? '.' . $dec : '');
}

/**
 * Compact Indian amount for headline figures: 1234 => ₹1.2K, 1250000 => ₹12.5L, 32000000 => ₹3.2Cr.
 */
function inr_short($amount): string
{
    $amount = (float) $amount;
    $abs    = abs($amount);
    $sign   = $amount < 0 ? '-' : '';
    $fmt    = fn ($x) => rtrim(rtrim(number_format($x, $x >= 100 ? 0 : 1, '.', ''), '0'), '.');

    return match (true) {
        $abs >= 1e7 => $sign . '₹' . $fmt($abs / 1e7) . 'Cr',
        $abs >= 1e5 => $sign . '₹' . $fmt($abs / 1e5) . 'L',
        $abs >= 1e3 => $sign . '₹' . $fmt($abs / 1e3) . 'K',
        default     => inr($amount),
    };
}

/**
 * Percentage change from $previous to $current, or null when there is no base to compare with.
 */
function pct_change($current, $previous): ?float
{
    $previous = (float) $previous;

    return abs($previous) < 0.005 ? null : ((float) $current - $previous) / abs($previous) * 100;
}

/**
 * Two-letter state code in a consistent form, so "wb", " WB " and "WB" compare equal.
 */
function state_code($state): string
{
    return strtoupper(trim((string) $state));
}

/**
 * GST split for a sale/purchase with a party in $partyState:
 * same state as the company => 'cgst_sgst', otherwise 'igst'.
 */
function gst_type_for($partyState): string
{
    $company = state_code(setting('company_state', 'WB')) ?: 'WB';

    return state_code($partyState) === $company ? 'cgst_sgst' : 'igst';
}

/**
 * Next GST-compliant invoice number: a consecutive series per financial year, at most 16 characters (CGST Rule 46),
 * e.g. next_invoice_no('INV') => "INV/26-27/0007". Each prefix is its own series across invoices and service invoices.
 */
function next_invoice_no(string $prefix, $date = null): string
{
    $d = \Carbon\Carbon::parse($date ?? today());
    $fyStart = $d->month >= 4 ? $d->year : $d->year - 1;
    $series = $prefix . '/' . substr((string) $fyStart, 2) . '-' . substr((string) ($fyStart + 1), 2) . '/';
    $max = 0;
    foreach (['invoices', 'service_invoices', 'retail_orders'] as $t) {
        foreach (\Illuminate\Support\Facades\DB::table($t)->where('invoice_no', 'like', $series . '%')->pluck('invoice_no') as $no) {
            $max = max($max, (int) substr($no, strlen($series)));
        }
    }

    return $series . str_pad((string) ($max + 1), 4, '0', STR_PAD_LEFT);
}

/** Next running document number such as SO-0007: one more than the highest number already used (no gaps after a rolled-back save). */
function next_doc_no(string $table, string $column, string $prefix, int $pad = 4): string
{
    $max = (int) \Illuminate\Support\Facades\DB::table($table)->where($column, 'like', $prefix . '%')
        ->selectRaw('MAX(CAST(SUBSTRING(' . $column . ', ' . (strlen($prefix) + 1) . ') AS UNSIGNED)) m')->value('m');

    return $prefix . str_pad((string) ($max + 1), $pad, '0', STR_PAD_LEFT);
}

/** A document number made safe for a download filename (GST series like "SRV/26-27/0009" contain slashes, which browsers reject). */
function file_safe(?string $s): string
{
    return trim(preg_replace('#[\\\\/:*?"<>|]+#', '-', (string) $s), '-');
}

/** Link to a file on the private "secure" disk (served by FileController after an access check). */
function secure_file_url(?string $path): ?string
{
    return $path ? route('files.show', ['path' => ltrim($path, '/')]) : null;
}
