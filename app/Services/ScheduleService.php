<?php

namespace App\Services;

use App\Models\DailyReport;
use App\Models\Project;
use App\Models\ScheduleActivity;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Project schedule (blueprint §42-43).
 *  - critical path by CPM over finish-to-start dependencies (zero float = critical)
 *  - DPR progress rolls up into activity quantities, actual start / finish and the project's progress %
 */
class ScheduleService
{
    /**
     * @return array{rows: Collection, finish: ?\Carbon\Carbon, critical: array<int>}
     *  rows: activity => {es, ef, ls, lf, float (days), critical}
     */
    public function analyse(Project $project): array
    {
        $acts = ScheduleActivity::with(['wbs', 'responsible'])->where('project_id', $project->id)->orderBy('sort')->orderBy('start_date')->get();
        if ($acts->isEmpty()) {
            return ['rows' => collect(), 'finish' => null, 'critical' => []];
        }
        $origin = $acts->min('start_date')->copy()->startOfDay();
        $byId = $acts->keyBy('id');
        $dur = $acts->mapWithKeys(fn ($a) => [$a->id => $a->durationDays()]);
        $preds = $acts->mapWithKeys(fn ($a) => [$a->id => array_values(array_filter(array_map('intval', $a->predecessors ?? []), fn ($p) => $byId->has($p) && $p !== $a->id))]);

        // Forward pass in dependency order (topological; cycles fall back to planned dates)
        $es = $ef = [];
        $order = $this->topo($acts->pluck('id')->all(), $preds->all());
        foreach ($order as $id) {
            $plannedStart = (int) $origin->diffInDays($byId[$id]->start_date);
            $after = collect($preds[$id])->map(fn ($p) => ($ef[$p] ?? 0) + 1)->max() ?? 0;
            $es[$id] = max($plannedStart, $after);
            $ef[$id] = $es[$id] + $dur[$id] - 1;
        }
        $finish = max($ef);

        // Backward pass
        $succ = [];
        foreach ($preds as $id => $ps) {
            foreach ($ps as $p) {
                $succ[$p][] = $id;
            }
        }
        $ls = $lf = [];
        foreach (array_reverse($order) as $id) {
            $lf[$id] = isset($succ[$id]) ? min(array_map(fn ($s) => $ls[$s] - 1, $succ[$id])) : $finish;
            $ls[$id] = $lf[$id] - $dur[$id] + 1;
        }

        $rows = $acts->map(function ($a) use ($es, $ef, $ls, $lf, $origin) {
            $float = $ls[$a->id] - $es[$a->id];

            return (object) ['activity' => $a, 'es' => $origin->copy()->addDays($es[$a->id]), 'ef' => $origin->copy()->addDays($ef[$a->id]),
                'float' => $float, 'critical' => $float <= 0];
        });

        return ['rows' => $rows, 'finish' => $origin->copy()->addDays($finish), 'critical' => $rows->where('critical', true)->pluck('activity.id')->all()];
    }

    private function topo(array $ids, array $preds): array
    {
        $out = [];
        $state = [];
        $visit = function ($id) use (&$visit, &$out, &$state, $preds) {
            if (($state[$id] ?? 0) === 2) {
                return;
            }
            if (($state[$id] ?? 0) === 1) {
                return; // cycle - ignore the back edge
            }
            $state[$id] = 1;
            foreach ($preds[$id] ?? [] as $p) {
                $visit($p);
            }
            $state[$id] = 2;
            $out[] = $id;
        };
        foreach ($ids as $id) {
            $visit($id);
        }

        return $out;
    }

    /** Post a submitted DPR's progress into the activities and the project %. */
    public function applyReport(DailyReport $r): void
    {
        DB::transaction(function () use ($r) {
            foreach ($r->progress()->with('activity')->get() as $p) {
                $a = $p->activity;
                $done = (float) $a->completed_qty + (float) $p->quantity;
                $a->update([
                    'completed_qty' => $done,
                    'actual_start' => $a->actual_start ?? $r->report_date,
                    'actual_finish' => (float) $a->planned_qty > 0 && $done >= (float) $a->planned_qty ? ($a->actual_finish ?? $r->report_date) : $a->actual_finish,
                ]);
            }
            $this->rollUp($r->project);
        });
    }

    /** Project progress = activities' actual % weighted by duration. */
    public function rollUp(Project $project): int
    {
        $acts = ScheduleActivity::where('project_id', $project->id)->get();
        if ($acts->isEmpty()) {
            return (int) $project->progress;
        }
        $w = $acts->sum(fn ($a) => $a->durationDays());
        $pct = $w ? (int) round($acts->sum(fn ($a) => $a->actualPct() * $a->durationDays()) / $w) : 0;
        $project->update(['progress' => $pct]);

        return $pct;
    }
}
