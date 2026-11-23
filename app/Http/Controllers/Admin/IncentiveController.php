<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\IncentiveAward;
use App\Models\IncentivePlan;
use App\Notifications\AppNotification;
use App\Services\IncentiveEngine;
use Carbon\Carbon;
use Illuminate\Http\Request;

/** Incentive engine (blueprint §55): plans with configurable weights, calculated awards with full breakdown, approval into payroll. */
class IncentiveController extends Controller
{
    public function index(Request $r)
    {
        [$label, $from, $to] = IncentiveEngine::quarter($r->filled('period_date') ? Carbon::parse($r->period_date) : today());
        $periods = collect(range(0, 3))->map(fn ($i) => IncentiveEngine::quarter(today()->startOfMonth()->subMonths($i * 3)));

        return view('admin.incentives.index', ['plans' => IncentivePlan::orderBy('id')->get(), 'period' => $label, 'from' => $from, 'to' => $to, 'periods' => $periods,
            'awards' => IncentiveAward::with(['plan', 'staff.user', 'approver'])->where('period', $label)->orderByDesc('amount')->get(),
            'history' => IncentiveAward::with(['plan', 'staff.user'])->where('period', '!=', $label)->latest('period_to')->limit(30)->get()]);
    }

    public function calculate(Request $r, IncentivePlan $plan, IncentiveEngine $engine)
    {
        [$label, $from, $to] = IncentiveEngine::quarter(Carbon::parse($r->input('period_date', today()->toDateString())));
        $awards = $engine->calculate($plan, $label, $from, $to);

        return back()->with('success', $plan->name . ' for ' . $label . ': ' . count($awards) . ' award(s) worked out' . ($to->isFuture() ? ' (provisional - the quarter is not over)' : '') . '.');
    }

    public function show(IncentiveAward $award)
    {
        return view('admin.incentives.award', ['a' => $award->load(['plan', 'staff.user', 'approver'])]);
    }

    public function decide(Request $r, IncentiveAward $award)
    {
        abort_unless($award->status === 'calculated', 422, 'Already ' . $award->status . '.');
        abort_if($award->staff?->user_id === $r->user()->id, 422, 'You cannot approve your own incentive.');
        abort_if($award->period_to->isFuture() && $r->input('decision') === 'approved', 422, 'The quarter is not over yet - approve after ' . $award->period_to->format('d M Y') . '.');
        $d = $r->validate(['decision' => 'required|in:approved,rejected', 'note' => 'nullable|required_if:decision,rejected|string|max:500']);
        $award->update(['status' => $d['decision'], 'approved_by' => $r->user()->id, 'approved_at' => now(), 'note' => $d['note'] ?? null]);
        $award->staff?->user?->notify(new AppNotification($d['decision'] === 'approved' ? 'approved' : 'rejected', $award->plan->name . ' ' . $award->period . ' ' . $d['decision'],
            $d['decision'] === 'approved' ? inr($award->amount) . ' - paid with your next salary' : ($d['note'] ?? ''), route('me.index')));

        return back()->with('success', $award->staff->name() . "'s incentive " . $d['decision'] . ($d['decision'] === 'approved' ? ' - it goes into the next payroll.' : '.'));
    }

    /** Edit the plan's numbers (weights must add up to 100%). */
    public function updatePlan(Request $r, IncentivePlan $plan)
    {
        $cfg = $plan->config;
        $in = $r->input('config', []);
        $walk = function (array $base, array $in) use (&$walk) {
            foreach ($base as $k => $v) {
                if (is_array($v)) {
                    $base[$k] = $walk($v, $in[$k] ?? []);
                } elseif (array_key_exists($k, $in) && is_numeric($in[$k])) {
                    $base[$k] = (float) $in[$k];
                }
            }

            return $base;
        };
        $cfg = $walk($cfg, $in);
        if (abs(array_sum($cfg['weights']) - 1) > 0.001) {
            return back()->withErrors(['config' => 'Weights add up to ' . round(array_sum($cfg['weights']) * 100) . '% - they must add up to 100%.']);
        }
        $plan->update(['config' => $cfg, 'is_active' => $r->boolean('is_active')]);

        return back()->with('success', $plan->name . ' rules saved. Recalculate the period to apply them.');
    }
}
