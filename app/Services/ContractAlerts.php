<?php

namespace App\Services;

use App\Models\BillingMilestone;
use App\Models\Contract;
use Illuminate\Support\Collection;

/**
 * Automatic contract alerts (blueprint §19): payment due, contract expiry / completion deadline,
 * warranty expiry, insurance expiry, performance guarantee expiry and retention release.
 */
class ContractAlerts
{
    public const WINDOW_DAYS = 30;

    /** @return Collection<int, array{key:string, level:string, type:string, title:string, detail:string, date:\Carbon\Carbon, url:string, contract_id:int}> */
    public static function all(?int $contractId = null): Collection
    {
        $out = collect();
        $soon = today()->addDays(self::WINDOW_DAYS);
        $contracts = Contract::with(['client.user', 'project'])->whereIn('status', ['active', 'completed'])
            ->when($contractId, fn ($q) => $q->where('id', $contractId))->get();

        $add = function (Contract $c, string $type, string $title, $date, string $detail, ?string $level = null) use ($out) {
            if (!$date) {
                return;
            }
            $days = (int) today()->diffInDays($date, false);
            $out->push([
                'key' => "$type:{$c->id}:" . $date->toDateString(),
                'level' => $level ?? ($days < 0 ? 'red' : ($days <= 7 ? 'amber' : 'info')),
                'type' => $type,
                'title' => $title,
                'detail' => $detail . ' · ' . ($days < 0 ? abs($days) . ' days overdue' : ($days === 0 ? 'today' : 'in ' . $days . ' days')),
                'date' => $date,
                'days' => $days,
                'url' => route('admin.contracts.show', $c),
                'contract_id' => $c->id,
                'contract' => $c->contract_no . ' · ' . $c->title,
            ]);
        };

        foreach ($contracts as $c) {
            $active = $c->status === 'active';
            if ($active && ($end = $c->revisedCompletion()) && $end->lte($soon)) {
                $add($c, 'completion', 'Completion deadline', $end, 'Complete by ' . $end->format('d M Y') . ($c->ld_pct_per_week ? ' - LD ' . (float) $c->ld_pct_per_week . '%/week after' : ''));
            }
            if ($c->insurance_expiry_date && $c->insurance_expiry_date->lte($soon) && $active) {
                $add($c, 'insurance', 'Insurance expiring', $c->insurance_expiry_date, ($c->insurance_policy ?: 'Policy') . ' expires ' . $c->insurance_expiry_date->format('d M Y'));
            }
            if ($c->pg_expiry_date && $c->pg_expiry_date->lte($soon) && $c->performance_guarantee_amount) {
                $add($c, 'guarantee', 'Performance guarantee expiring', $c->pg_expiry_date, inr($c->performance_guarantee_amount) . ' BG expires ' . $c->pg_expiry_date->format('d M Y'));
            }
            if (($w = $c->warrantyExpiry()) && $w->lte($soon) && $w->gte(today()->subDays(60))) {
                $add($c, 'warranty', 'Warranty expiring', $w, $c->warranty_months . '-month warranty ends ' . $w->format('d M Y'), $w->isPast() ? 'info' : null);
            }
            if (($r = $c->retentionReleaseDate()) && $r->lte($soon) && (float) $c->retention_pct > 0) {
                $add($c, 'retention', 'Retention release due', $r, inr($c->retentionAmount()) . ' retention to be released / claimed', $r->isPast() ? 'amber' : 'info');
            }
        }

        $milestones = BillingMilestone::with('contract')->whereIn('status', ['planned', 'due'])->whereNotNull('due_date')->where('due_date', '<=', $soon)
            ->whereHas('contract', fn ($q) => $q->where('status', 'active'))
            ->when($contractId, fn ($q) => $q->where('contract_id', $contractId))->get();
        foreach ($milestones as $m) {
            $add($m->contract, 'payment', 'Payment due: ' . $m->milestone, $m->due_date, inr($m->amountWithGst()) . ' incl. GST to be billed');
        }

        return $out->sortBy('days')->values();
    }
}
