<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\InventoryItem;
use App\Models\Lead;
use App\Models\Project;
use App\Models\WalkIn;
use App\Services\ControlTower;
use App\Services\FinanceControls;
use Illuminate\Http\Request;

/** Read / write API v1 for integrations (website, mobile apps, BI tools). JSON only. */
class V1Controller extends Controller
{
    public function projects(Request $r)
    {
        $q = Project::with(['client.user', 'projectStatus'])->when($r->filled('status'), fn ($w) => $w->where('status', $r->status))->orderBy('id');

        return response()->json(['data' => $q->paginate(min(100, (int) $r->input('per_page', 25)))->through(fn ($p) => [
            'id' => $p->id, 'code' => $p->project_id, 'name' => $p->name, 'client' => $p->client?->user?->name, 'status' => $p->projectStatus?->name,
            'progress' => (int) $p->progress, 'start_date' => optional($p->start_date)->toDateString(), 'due_date' => optional($p->dueDate())->toDateString(),
            'contract_value' => (float) $p->contract_value, 'rag' => $p->rag_status,
        ])]);
    }

    public function project(Project $project, FinanceControls $fc)
    {
        $pl = $fc->projectPl($project);

        return response()->json(['data' => ['id' => $project->id, 'code' => $project->project_id, 'name' => $project->name, 'progress' => (int) $project->progress,
            'contract_value' => $pl['contract'], 'revenue_booked' => $pl['revenue'], 'cost_booked' => $pl['cost'], 'forecast_cost' => $pl['eac'],
            'forecast_margin_pct' => $pl['forecast_margin_pct'], 'receivable' => $pl['receivable'], 'retention_held' => $pl['retention']]]);
    }

    public function catalogue(Request $r)
    {
        $q = InventoryItem::with(['category', 'unit'])->where('status', 'active')->where('is_catalogue', true)
            ->when($r->filled('sku'), fn ($w) => $w->where('sku', $r->sku))->when($r->filled('q'), fn ($w) => $w->where('name', 'like', '%' . $r->q . '%'))->orderBy('name');

        return response()->json(['data' => $q->get()->map(fn ($i) => ['id' => $i->id, 'sku' => $i->sku, 'name' => $i->name, 'category' => $i->category?->name, 'unit' => $i->unit?->name,
            'mrp' => (float) $i->selling_price, 'gst_rate' => (float) $i->gst_rate, 'in_stock' => $i->sellableStock()])]);
    }

    public function storeLead(Request $r)
    {
        $d = $r->validate(['name' => 'required|string|max:255', 'phone' => 'required|string|max:20', 'email' => 'nullable|email', 'city' => 'nullable|string|max:60',
            'requirements' => 'nullable|string|max:2000', 'budget' => 'nullable|numeric|min:0', 'source' => 'nullable|string|max:60',
            'lead_type' => 'nullable|string|max:100']);
        $sourceId = \Illuminate\Support\Facades\DB::table('lead_sources')->where('name', 'like', '%' . ($d['source'] ?? 'Website') . '%')->value('id')
            ?? \Illuminate\Support\Facades\DB::table('lead_sources')->orderBy('id')->value('id');
        $lead = Lead::create(['name' => $d['name'], 'phone' => $d['phone'], 'email' => $d['email'] ?? null, 'city' => $d['city'] ?? null, 'requirements' => $d['requirements'] ?? null,
            'estimated_value' => $d['budget'] ?? null, 'lead_source_id' => $sourceId, 'lead_type' => $d['lead_type'] ?? 'Residential', 'lead_status_id' => \Illuminate\Support\Facades\DB::table('lead_statuses')->where('name', 'New')->value('id'),
            'inquiry_date' => today(), 'status' => 'active', 'notes' => 'Created through the API by token "' . $r->attributes->get('api_token')->name . '"']);

        return response()->json(['data' => ['id' => $lead->id, 'lead_id' => $lead->lead_id]], 201);
    }

    public function storeWalkIn(Request $r)
    {
        $d = $r->validate(['name' => 'required|string|max:255', 'phone' => 'required|string|max:20', 'email' => 'nullable|email', 'city' => 'nullable|string|max:60',
            'requirement' => 'nullable|string|max:2000', 'budget' => 'nullable|numeric|min:0', 'visit_date' => 'nullable|date']);
        $w = WalkIn::create($d + ['visit_date' => $d['visit_date'] ?? today(), 'source' => 'online', 'stage' => 'visited',
            'company_id' => \Illuminate\Support\Facades\DB::table('companies')->where('is_default', true)->value('id')]);

        return response()->json(['data' => ['id' => $w->id, 'visit_no' => $w->visit_no]], 201);
    }

    public function metrics(ControlTower $ct)
    {
        $b = $ct->business();
        $cash = $ct->cash();

        return response()->json(['data' => ['as_of' => now()->toIso8601String(), 'revenue_ytd' => $b['revenue'], 'order_book' => $b['order_book'], 'pipeline_weighted' => $b['pipeline'],
            'receivable' => $cash['receivable'], 'overdue' => $cash['overdue'], 'payable' => $cash['payable'], 'cash' => $cash['bank'],
            'red_projects' => $ct->projects()->where('rag', 'red')->count()]]);
    }
}
