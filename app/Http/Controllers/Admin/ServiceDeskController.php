<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AmcContract;
use App\Models\Client;
use App\Models\InventoryItem;
use App\Models\Project;
use App\Models\ServiceTicket;
use App\Models\Staff;
use App\Models\Warehouse;
use App\Models\Warranty;
use App\Services\ServiceDesk;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** After-sales desk (blueprint §66): service requests, technicians, parts, charges, warranties and AMC. */
class ServiceDeskController extends Controller
{
    public function __construct(private ServiceDesk $desk) {}

    public function index(Request $r)
    {
        $q = ServiceTicket::with(['client.user', 'project', 'technician.user'])
            ->when($r->input('status', 'open') === 'open', fn ($w) => $w->whereNotIn('status', ['closed', 'cancelled']), fn ($w) => $w->when($r->status !== 'all', fn ($x) => $x->where('status', $r->status)))
            ->orderByRaw("FIELD(priority, 'high', 'medium', 'low')")->orderBy('sla_due_at')->get();
        $all = ServiceTicket::get();
        $closed = $all->where('status', 'closed');

        return view('admin.service.index', ['tickets' => $q, 'counts' => $all->groupBy('status')->map->count(),
            'stats' => ['open' => $all->whereNotIn('status', ['closed', 'cancelled', 'resolved'])->count(), 'breached' => $all->filter->slaBreached()->count(),
                'on_time' => $all->whereNotNull('resolved_at')->count() ? round($all->whereNotNull('resolved_at')->reject->slaBreached()->count() / $all->whereNotNull('resolved_at')->count() * 100) : null,
                'csat' => $closed->whereNotNull('feedback_rating')->avg('feedback_rating'), 'cost' => $all->sum(fn ($t) => $t->totalCost()), 'billed' => (float) $all->sum('charge_amount')],
            'clients' => Client::with('user')->get()->sortBy(fn ($c) => $c->user?->name), 'projects' => Project::orderBy('name')->get(['id', 'name', 'client_id'])]);
    }

    public function store(Request $r)
    {
        $d = $r->validate(['client_id' => 'required|exists:clients,id', 'project_id' => 'nullable|exists:projects,id', 'category' => ['required', Rule::in(array_keys(ServiceTicket::CATEGORIES))],
            'priority' => 'required|in:high,medium,low', 'title' => 'required|string|max:255', 'description' => 'required|string|max:3000', 'source' => 'required|in:phone,visit,preventive']);
        $t = $this->desk->open(collect($d)->except('source')->all(), $d['source']);

        return redirect()->route('admin.service.show', $t)->with('success', $t->ticket_no . ' logged as ' . $t->coverage . '.');
    }

    public function show(ServiceTicket $ticket)
    {
        return view('admin.service.show', ['t' => $ticket->load(['client.user', 'project', 'warranty', 'amc', 'technician.user', 'visits.staff.user', 'parts.item', 'parts.warehouse', 'invoice', 'photos']),
            'techs' => Staff::with('user')->where('status', 'active')->get()->sortBy(fn ($s) => $s->name()),
            'items' => InventoryItem::where('status', 'active')->orderBy('name')->get(['id', 'name', 'purchase_price']), 'warehouses' => Warehouse::where('status', 'active')->orderBy('name')->get()]);
    }

    public function assign(Request $r, ServiceTicket $ticket)
    {
        $d = $r->validate(['technician_staff_id' => 'required|exists:staff,id', 'scheduled_for' => 'nullable|date|after_or_equal:today']);
        $this->desk->assign($ticket, Staff::findOrFail($d['technician_staff_id']), $d['scheduled_for'] ?? null);

        return back()->with('success', 'Assigned to ' . $ticket->fresh()->technician->name() . '.');
    }

    public function visit(Request $r, ServiceTicket $ticket)
    {
        // the office records it on behalf of the assigned technician
        $this->desk->visit($ticket, $this->visitData($r), $ticket->technician ?? Staff::forUser($r->user()));

        return back()->with('success', 'Visit recorded.');
    }

    public static function visitData(Request $r): array
    {
        return $r->validate(['visit_date' => 'required|date|before_or_equal:today', 'hours' => 'required|numeric|min:0.25|max:24', 'notes' => 'required|string|max:1000',
            'outcome' => 'required|in:in_progress,resolved,revisit', 'warehouse_id' => 'required|exists:warehouses,id', 'parts' => 'nullable|array',
            'parts.*.inventory_item_id' => 'nullable|exists:inventory_items,id', 'parts.*.quantity' => 'nullable|numeric|min:0']);
    }

    public function charge(Request $r, ServiceTicket $ticket)
    {
        $d = $r->validate(['charge_amount' => 'required|numeric|min:1']);
        $inv = $this->desk->invoice($ticket, (float) $d['charge_amount']);

        return back()->with('success', 'Invoice ' . $inv->invoice_no . ' raised for ' . inr($inv->grand_total) . '.');
    }

    public function close(Request $r, ServiceTicket $ticket)
    {
        $d = $r->validate(['action' => 'required|in:close,cancel', 'note' => 'nullable|string|max:500']);
        abort_unless($d['action'] === 'cancel' ? $ticket->isOpen() : $ticket->status === 'resolved', 422);
        $ticket->update($d['action'] === 'cancel' ? ['status' => 'cancelled', 'resolution' => $d['note']] : ['status' => 'closed', 'closed_at' => now(), 'feedback_comment' => $ticket->feedback_comment ?? ('Closed by office: ' . ($d['note'] ?? 'no feedback given'))]);

        return back()->with('success', $ticket->ticket_no . ' ' . ($d['action'] === 'cancel' ? 'cancelled' : 'closed') . '.');
    }

    public function warranties()
    {
        $this->desk->syncWarranties();

        return view('admin.service.warranties', ['warranties' => Warranty::with(['client.user', 'project'])->orderByDesc('ends_on')->get(),
            'amcs' => AmcContract::with(['client.user', 'project', 'invoice'])->latest('starts_on')->get(),
            'clients' => Client::with('user')->get()->sortBy(fn ($c) => $c->user?->name), 'projects' => Project::orderBy('name')->get(['id', 'name', 'client_id'])]);
    }

    public function storeAmc(Request $r)
    {
        $d = $r->validate(['client_id' => 'required|exists:clients,id', 'project_id' => 'nullable|exists:projects,id', 'starts_on' => 'required|date', 'ends_on' => 'required|date|after:starts_on',
            'value' => 'required|numeric|min:0', 'visits_included' => 'required|integer|min:0|max:24', 'scope' => 'nullable|string|max:1000']);
        $a = AmcContract::create($d + ['status' => 'active']);

        return back()->with('success', $a->amc_no . ' set up for ' . $a->client->user?->name . '.');
    }
}
