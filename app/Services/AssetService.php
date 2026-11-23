<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\AssetEvent;
use App\Models\DepreciationRun;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Asset register (blueprint §67): moves, maintenance, depreciation (written-down value, pro rata by days) and disposal,
 * with the ledger kept in step (Dr depreciation / Cr accumulated depreciation; disposal with gain or loss).
 */
class AssetService
{
    /** Depreciation for every asset held in the period - preview (no save) or post. */
    public function depreciation(Carbon $from, Carbon $to, bool $post = false, ?int $companyId = null): array
    {
        if ($post && DepreciationRun::where('period_to', '>=', $from->toDateString())->where('period_from', '<=', $to->toDateString())->exists()) {
            throw ValidationException::withMessages(['period' => 'Depreciation already posted for part of this period.']);
        }
        $lines = [];
        foreach (Asset::where('purchase_date', '<=', $to->toDateString())->where(fn ($q) => $q->whereNull('disposed_on')->orWhere('disposed_on', '>=', $from->toDateString()))->get() as $a) {
            $start = Carbon::parse(max($from->toDateString(), $a->opening_date->toDateString(), $a->purchase_date->toDateString()));
            $end = $a->disposed_on && $a->disposed_on->lt($to) ? $a->disposed_on->copy() : $to->copy();
            if ($end->lt($start)) {
                continue;
            }
            $days = (int) $start->diffInDays($end) + 1;
            $opening = $a->bookValue();
            $amount = round($opening * (float) $a->depreciation_rate / 100 * $days / 365, 0);
            if ($amount <= 0) {
                continue;
            }
            $lines[$a->id] = ['asset' => $a->asset_code . ' · ' . $a->name, 'category' => $a->category, 'opening' => $opening, 'rate' => (float) $a->depreciation_rate,
                'days' => $days, 'amount' => $amount, 'closing' => round($opening - $amount, 2)];
        }
        if (!$post) {
            return ['lines' => $lines, 'total' => array_sum(array_column($lines, 'amount'))];
        }

        return DB::transaction(function () use ($lines, $from, $to, $companyId) {
            foreach ($lines as $id => $l) {
                $a = Asset::find($id);
                $a->increment('depreciation_to_date', $l['amount']);
                AssetEvent::create(['asset_id' => $id, 'type' => 'depreciation', 'event_date' => $to, 'cost' => $l['amount'], 'user_id' => auth()->id(),
                    'summary' => 'Depreciation ' . $from->format('d M') . ' - ' . $to->format('d M Y') . ' at ' . $l['rate'] . '% (' . $l['days'] . ' days)']);
            }
            $run = DepreciationRun::create(['company_id' => $companyId ?? DB::table('companies')->where('is_default', true)->value('id'), 'period_from' => $from, 'period_to' => $to,
                'amount' => array_sum(array_column($lines, 'amount')), 'lines' => $lines, 'created_by' => auth()->id()]);

            return ['lines' => $lines, 'total' => (float) $run->amount, 'run' => $run];
        });
    }

    public function move(Asset $a, array $d): void
    {
        $from = $a->location() . ($a->custodian ? ' (' . $a->custodian->name() . ')' : '');
        $a->update(['warehouse_id' => $d['warehouse_id'] ?? null, 'project_id' => $d['project_id'] ?? null, 'custodian_staff_id' => $d['custodian_staff_id'] ?? null,
            'status' => $d['project_id'] ?? null ? 'at_site' : ($d['status'] ?? ($a->status === 'at_site' ? 'in_use' : $a->status))]);
        $a->refresh();
        AssetEvent::create(['asset_id' => $a->id, 'type' => 'transfer', 'event_date' => $d['event_date'] ?? today(), 'user_id' => auth()->id(),
            'summary' => 'Moved from ' . $from . ' to ' . $a->location() . ($a->custodian ? ' (' . $a->custodian->name() . ')' : '') . (!empty($d['note']) ? ' - ' . $d['note'] : '')]);
    }

    public function maintain(Asset $a, array $d): void
    {
        AssetEvent::create(['asset_id' => $a->id, 'type' => $d['type'], 'event_date' => $d['event_date'], 'summary' => $d['summary'], 'cost' => $d['cost'] ?? 0,
            'vendor' => $d['vendor'] ?? null, 'user_id' => auth()->id()]);
        $a->update(['next_maintenance_on' => $a->maintenance_interval_days ? Carbon::parse($d['event_date'])->addDays($a->maintenance_interval_days) : $a->next_maintenance_on,
            'status' => $d['type'] === 'repair' && !empty($d['still_under_repair']) ? 'under_repair' : ($a->status === 'under_repair' ? 'in_use' : $a->status)]);
    }

    /** Sell or scrap: depreciation up to the day, then the ledger takes out its book value with gain / loss. */
    public function dispose(Asset $a, Carbon $date, float $proceeds, ?int $bankAccountId, string $note): void
    {
        abort_if($a->status === 'disposed', 422, 'Already disposed.');
        DB::transaction(function () use ($a, $date, $proceeds, $bankAccountId, $note) {
            $last = DepreciationRun::max('period_to');
            $from = $last ? Carbon::parse($last)->addDay() : $a->opening_date;
            if ($date->gte($from)) {
                $days = (int) Carbon::parse(max($from->toDateString(), $a->purchase_date->toDateString()))->diffInDays($date) + 1;
                $dep = round($a->bookValue() * (float) $a->depreciation_rate / 100 * $days / 365, 0);
                if ($dep > 0) {
                    $a->increment('depreciation_to_date', $dep);
                    AssetEvent::create(['asset_id' => $a->id, 'type' => 'depreciation', 'event_date' => $date, 'cost' => $dep, 'user_id' => auth()->id(),
                        'summary' => 'Depreciation to the date of disposal (' . $days . ' days) - posted with the disposal']);
                }
            }
            $a->refresh()->update(['status' => 'disposed', 'disposed_on' => $date, 'disposal_value' => $proceeds, 'disposal_note' => $note, 'bank_account_id' => $bankAccountId ?? $a->bank_account_id]);
            AssetEvent::create(['asset_id' => $a->id, 'type' => 'disposal', 'event_date' => $date, 'cost' => $proceeds, 'user_id' => auth()->id(),
                'summary' => ($proceeds > 0 ? 'Sold for ' . inr($proceeds) : 'Scrapped') . ' · book value ' . inr($a->bookValue()) . ' · ' . ($proceeds - $a->bookValue() >= 0 ? 'gain ' : 'loss ') . inr(abs($proceeds - $a->bookValue())) . ' · ' . $note]);
            app(AccountingService::class)->postAssetDisposal($a->fresh(), $bankAccountId);
        });
    }
}
