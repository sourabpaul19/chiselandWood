<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Asset;
use App\Models\DepreciationRun;
use App\Models\Project;
use App\Models\Staff;
use App\Models\Warehouse;
use App\Services\AssetService;
use App\Services\FinancialStatements;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Asset register (blueprint §67): machinery, tools, vehicles, computers, site equipment, furniture, factory equipment. */
class AssetController extends Controller
{
    public function __construct(private AssetService $svc) {}

    public function index(Request $r)
    {
        $q = Asset::with(['warehouse', 'project', 'custodian.user'])
            ->when($r->filled('category'), fn ($w) => $w->where('category', $r->category))
            ->when($r->input('status', 'live') === 'live', fn ($w) => $w->where('status', '!=', 'disposed'), fn ($w) => $w->when($r->status !== 'all', fn ($x) => $x->where('status', $r->status)))
            ->orderBy('asset_code')->get();
        $live = Asset::where('status', '!=', 'disposed')->get();

        return view('admin.assets.index', ['assets' => $q, 'live' => $live, 'runs' => DepreciationRun::latest('period_to')->get(), 'form' => $this->formData(),
            'due' => $live->filter(fn ($a) => $a->maintenanceDue())->sortBy('next_maintenance_on')]);
    }

    private function formData(): array
    {
        return ['warehouses' => Warehouse::where('status', 'active')->orderBy('name')->get(), 'projects' => Project::where('status', 'active')->orderBy('name')->get(['id', 'name']),
            'staff' => Staff::with('user')->where('status', 'active')->get()->sortBy(fn ($s) => $s->name()), 'banks' => Account::money()];
    }

    public function store(Request $r)
    {
        $d = $r->validate([
            'name' => 'required|string|max:255', 'category' => ['required', Rule::in(array_keys(config('assets.categories')))], 'make_model' => 'nullable|string|max:255',
            'serial_no' => 'nullable|string|max:80', 'purchase_date' => 'required|date|before_or_equal:today', 'supplier' => 'nullable|string|max:255', 'invoice_ref' => 'nullable|string|max:60',
            'cost' => 'required|numeric|min:1', 'warehouse_id' => 'nullable|exists:warehouses,id', 'project_id' => 'nullable|exists:projects,id', 'custodian_staff_id' => 'nullable|exists:staff,id',
            'warranty_until' => 'nullable|date', 'capitalise_now' => 'nullable|boolean', 'bank_account_id' => 'nullable|required_if:capitalise_now,1|exists:accounts,id', 'notes' => 'nullable|string|max:1000',
        ], ['bank_account_id.required_if' => 'Pick the account it was paid from.']);
        $cat = config('assets.categories.' . $d['category']);
        [$fyStart] = FinancialStatements::fy();
        $after = Carbon::parse($d['purchase_date'])->gte($fyStart);
        $a = Asset::create($d + ['opening_wdv' => $d['cost'], 'opening_date' => $d['purchase_date'], 'depreciation_rate' => $cat['rate'],
            'maintenance_interval_days' => $cat['maintenance_days'], 'next_maintenance_on' => $cat['maintenance_days'] ? Carbon::parse($d['purchase_date'])->addDays($cat['maintenance_days']) : null,
            'status' => !empty($d['project_id']) ? 'at_site' : 'in_use', 'capitalise_now' => $after && $r->boolean('capitalise_now')]);

        return redirect()->route('admin.assets.show', $a)->with('success', $a->asset_code . ' added' . ($a->capitalise_now ? ' and posted to fixed assets.' : '.'));
    }

    public function show(Asset $asset)
    {
        return view('admin.assets.show', ['a' => $asset->load(['events.user', 'warehouse', 'project', 'custodian.user']), 'form' => $this->formData()]);
    }

    public function move(Request $r, Asset $asset)
    {
        abort_if($asset->status === 'disposed', 422);
        $d = $r->validate(['warehouse_id' => 'nullable|exists:warehouses,id', 'project_id' => 'nullable|exists:projects,id', 'custodian_staff_id' => 'nullable|exists:staff,id',
            'event_date' => 'required|date|before_or_equal:today', 'status' => 'nullable|in:in_use,in_store', 'note' => 'nullable|string|max:255']);
        abort_if(empty($d['warehouse_id']) && empty($d['project_id']), 422, 'Choose where it is going.');
        $this->svc->move($asset, $d);

        return back()->with('success', $asset->asset_code . ' moved to ' . $asset->fresh()->location() . '.');
    }

    public function maintain(Request $r, Asset $asset)
    {
        $d = $r->validate(['type' => 'required|in:maintenance,repair,note', 'event_date' => 'required|date|before_or_equal:today', 'summary' => 'required|string|max:255',
            'cost' => 'nullable|numeric|min:0', 'vendor' => 'nullable|string|max:255', 'still_under_repair' => 'nullable|boolean']);
        $this->svc->maintain($asset, $d);

        return back()->with('success', 'Logged on ' . $asset->asset_code . '.');
    }

    public function dispose(Request $r, Asset $asset)
    {
        $d = $r->validate(['disposed_on' => 'required|date|before_or_equal:today', 'disposal_value' => 'required|numeric|min:0', 'bank_account_id' => 'nullable|required_unless:disposal_value,0|exists:accounts,id',
            'disposal_note' => 'required|string|max:255']);
        $this->svc->dispose($asset, Carbon::parse($d['disposed_on']), (float) $d['disposal_value'], $d['bank_account_id'] ?? null, $d['disposal_note']);

        return back()->with('success', $asset->asset_code . ' disposed and taken off the books.');
    }

    public function depreciation(Request $r)
    {
        $d = $r->validate(['period_from' => 'required|date', 'period_to' => 'required|date|after:period_from|before_or_equal:today', 'post' => 'nullable|boolean']);
        $res = $this->svc->depreciation(Carbon::parse($d['period_from']), Carbon::parse($d['period_to']), $r->boolean('post'));
        if (!$r->boolean('post')) {
            return back()->with('preview', $res + ['from' => $d['period_from'], 'to' => $d['period_to']]);
        }

        return back()->with('success', 'Depreciation of ' . inr($res['total']) . ' posted for ' . count($res['lines']) . ' assets.');
    }
}
