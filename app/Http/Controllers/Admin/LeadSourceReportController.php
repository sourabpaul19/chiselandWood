<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\Quotation;
use App\Support\ReportPeriod;
use Illuminate\Http\Request;

/**
 * Lead source analytics (blueprint §12): which source produces the highest-value and highest-margin projects?
 *
 * Per source, for leads received in the period: count, open, won, lost, conversion, pipeline (open estimated value),
 * quoted value, won value (accepted quotations, else estimated value of converted leads) and margin on won/quoted work
 * (from the estimate versions behind the quotations).
 */
class LeadSourceReportController extends Controller
{
    public function index(Request $request)
    {
        $period = ReportPeriod::fromRequest($request, 'this_fy');
        $leads = Lead::with(['leadStatus', 'quotations.version'])
            ->whereBetween(\DB::raw('COALESCE(inquiry_date, DATE(created_at))'), [$period->from->toDateString(), $period->to->toDateString()])
            ->get();

        $rows = LeadSource::orderBy('name')->get()->map(function ($src) use ($leads) {
            $g = $leads->where('lead_source_id', $src->id);
            $won = $g->filter(fn ($l) => $l->converted_type === 'client' || $l->leadStatus?->is_won || $l->quotations->contains('status', 'accepted'));
            $lost = $g->filter(fn ($l) => $l->leadStatus?->is_lost);
            $open = $g->reject(fn ($l) => $won->contains('id', $l->id) || $lost->contains('id', $l->id));
            $quotes = $g->flatMap->quotations->whereIn('status', ['sent', 'accepted']);
            $accepted = $g->flatMap->quotations->where('status', 'accepted');
            $wonValue = $won->sum(fn ($l) => (float) ($l->quotations->where('status', 'accepted')->sum('subtotal') ?: $l->budgetValue()));
            $sell = $quotes->sum(fn ($q) => (float) $q->subtotal);
            $cost = $quotes->sum(fn ($q) => (float) $q->version?->total_cost);

            return (object) [
                'source' => $src->name,
                'leads' => $g->count(),
                'open' => $open->count(),
                'won' => $won->count(),
                'lost' => $lost->count(),
                'conversion' => ($won->count() + $lost->count()) ? round($won->count() / ($won->count() + $lost->count()) * 100) : null,
                'pipeline' => $open->sum(fn ($l) => $l->budgetValue()),
                'weighted' => $open->sum(fn ($l) => $l->weightedValue()),
                'quoted' => $sell,
                'won_value' => $wonValue,
                'avg_deal' => $won->count() ? $wonValue / $won->count() : null,
                'margin' => $sell > 0 ? round(($sell - $cost) / $sell * 100, 1) : null,
                'accepted' => $accepted->count(),
            ];
        })->filter(fn ($r) => $r->leads > 0)->sortByDesc('won_value')->values();

        $bestValue = $rows->where('won', '>', 0)->sortByDesc('avg_deal')->first();
        $bestMargin = $rows->whereNotNull('margin')->sortByDesc('margin')->first();
        $bestConv = $rows->where('leads', '>=', 2)->whereNotNull('conversion')->sortByDesc('conversion')->first();

        return view('admin.reports.lead-sources', compact('period', 'rows', 'bestValue', 'bestMargin', 'bestConv') + [
            'totals' => (object) ['leads' => $rows->sum('leads'), 'won' => $rows->sum('won'), 'lost' => $rows->sum('lost'), 'pipeline' => $rows->sum('pipeline'),
                'won_value' => $rows->sum('won_value'), 'quoted' => $rows->sum('quoted')],
        ]);
    }
}
