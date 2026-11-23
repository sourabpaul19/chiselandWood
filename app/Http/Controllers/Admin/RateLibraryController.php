<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CostCode;
use App\Models\InventoryItem;
use App\Models\InventoryVendor;
use App\Models\RateItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Rate library (blueprint §16): material, labour, subcontract, equipment, transport and overhead rates with history. */
class RateLibraryController extends Controller
{
    public function index(Request $request)
    {
        $q = RateItem::with(['costCode:id,code,name', 'inventoryItem:id,name'])
            ->when($request->filled('type'), fn ($w) => $w->where('type', $request->type))
            ->when($request->filled('cost_code'), fn ($w) => $w->where('cost_code_id', $request->cost_code))
            ->when($request->filled('q'), fn ($w) => $w->where(fn ($x) => $x->where('name', 'like', '%' . $request->q . '%')->orWhere('code', 'like', '%' . $request->q . '%')))
            ->orderBy('type')->orderBy('code');
        $items = $q->paginate(30)->withQueryString();

        // History stats for the page in two queries
        $ids = $items->pluck('id');
        $avg = DB::table('rate_history')->whereIn('rate_item_id', $ids)->where('effective_from', '>=', now()->subYear())
            ->selectRaw('rate_item_id, AVG(rate) a, COUNT(*) n')->groupBy('rate_item_id')->get()->keyBy('rate_item_id');
        $first = DB::table('rate_history as h')->whereIn('h.rate_item_id', $ids)->where('h.effective_from', '>=', now()->subYear())
            ->whereRaw('h.id = (SELECT h2.id FROM rate_history h2 WHERE h2.rate_item_id = h.rate_item_id AND h2.effective_from >= ? ORDER BY h2.effective_from, h2.id LIMIT 1)', [now()->subYear()->toDateString()])
            ->pluck('h.rate', 'h.rate_item_id');
        $spark = DB::table('rate_history')->whereIn('rate_item_id', $ids)->orderBy('effective_from')->orderBy('id')
            ->get(['rate_item_id', 'rate'])->groupBy('rate_item_id')->map(fn ($g) => $g->pluck('rate')->map(fn ($r) => (float) $r)->take(-12)->values());

        return view('admin.rates.index', [
            'items' => $items, 'avg' => $avg, 'first' => $first, 'spark' => $spark,
            'counts' => RateItem::selectRaw('type, COUNT(*) n')->groupBy('type')->pluck('n', 'type'),
            'costCodes' => CostCode::options(),
            'inventoryItems' => InventoryItem::orderBy('name')->get(['id', 'name', 'purchase_price']),
            'stats' => [
                'total' => RateItem::where('status', 'active')->count(),
                'changed_30' => DB::table('rate_history')->where('created_at', '>=', now()->subDays(30))->distinct('rate_item_id')->count('rate_item_id'),
                'stale' => RateItem::where('status', 'active')->whereNotIn('id', DB::table('rate_history')->where('effective_from', '>=', now()->subMonths(6))->select('rate_item_id'))->count(),
            ],
        ]);
    }

    public function show(RateItem $rate)
    {
        $rate->load(['history.vendor.user', 'history.user', 'costCode', 'inventoryItem']);

        return view('admin.rates.show', [
            'rate' => $rate,
            'lastPurchase' => $rate->lastPurchaseRate(),
            'average' => $rate->averageRate(),
            'trend' => $rate->trendPct(),
            'vendorRates' => $rate->vendorRates(),
            'vendors' => InventoryVendor::with('user:id,name')->get(['id', 'user_id']),
            'usedIn' => DB::table('estimate_items as i')->join('estimate_versions as v', 'v.id', '=', 'i.estimate_version_id')
                ->join('estimates as e', 'e.id', '=', 'v.estimate_id')->where('i.rate_item_id', $rate->id)->whereNull('e.deleted_at')
                ->select('e.id', 'e.estimate_no', 'e.title')->distinct()->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $rate = DB::transaction(function () use ($data) {
            $rate = RateItem::create($data);
            $rate->history()->create(['rate' => $data['current_rate'], 'effective_from' => now()->toDateString(), 'source' => 'manual',
                'user_id' => auth()->id(), 'note' => 'Opening rate']);

            return $rate;
        });

        return redirect()->route('admin.rates.show', $rate)->with('success', $rate->code . ' added to the rate library.');
    }

    /** Update the description fields. Rate changes go through addRate so history is kept. */
    public function update(Request $request, RateItem $rate)
    {
        $data = $this->validated($request, $rate);
        unset($data['current_rate']);
        $rate->update($data);

        return back()->with('success', $rate->code . ' updated.');
    }

    public function addRate(Request $request, RateItem $rate)
    {
        $data = $request->validate([
            'rate' => 'required|numeric|min:0|max:99999999',
            'effective_from' => 'required|date|before_or_equal:today',
            'source' => 'required|in:manual,quote,purchase',
            'inventory_vendor_id' => 'nullable|exists:inventory_vendors,id',
            'vendor_name' => 'nullable|string|max:255',
            'note' => 'nullable|string|max:255',
        ]);
        $old = (float) $rate->current_rate;
        $rate->setRate((float) $data['rate'], $data + ['user_id' => auth()->id()]);
        $rate->refresh();

        $msg = (float) $rate->current_rate === (float) $data['rate'] && $old != (float) $data['rate']
            ? 'Rate changed from ' . inr($old) . ' to ' . inr($data['rate']) . ' (' . ($old > 0 ? sprintf('%+.1f%%', ($data['rate'] - $old) / $old * 100) : 'new') . ').'
            : 'Rate recorded in history.';

        return back()->with('success', $msg);
    }

    public function destroy(RateItem $rate)
    {
        if (DB::table('estimate_items')->where('rate_item_id', $rate->id)->exists()) {
            $rate->update(['status' => 'inactive']);

            return redirect()->route('admin.rates.index')->with('success', $rate->code . ' is used in estimates, so it was made inactive instead of deleted.');
        }
        $rate->delete();

        return redirect()->route('admin.rates.index')->with('success', 'Rate removed.');
    }

    /** JSON search for the BOQ editor. */
    public function search(Request $request)
    {
        $items = RateItem::where('status', 'active')
            ->when($request->filled('q'), fn ($w) => $w->where(fn ($x) => $x->where('name', 'like', '%' . $request->q . '%')->orWhere('code', 'like', '%' . $request->q . '%')))
            ->when($request->filled('type'), fn ($w) => $w->where('type', $request->type))
            ->orderBy('type')->orderBy('name')->limit(25)->get(['id', 'code', 'name', 'type', 'uom', 'current_rate', 'wastage_pct', 'cost_code_id', 'specification']);

        return response()->json($items);
    }

    private function validated(Request $request, ?RateItem $rate = null): array
    {
        $request->merge(['code' => $request->code ? strtoupper(trim($request->code)) : null]);

        $data = $request->validate([
            'code' => ['nullable', 'alpha_dash', 'max:20', Rule::unique('rate_items', 'code')->ignore($rate?->id)],
            'name' => 'required|string|max:255',
            'type' => ['required', Rule::in(array_keys(RateItem::TYPES))],
            'uom' => 'required|string|max:20',
            'cost_code_id' => 'nullable|exists:cost_codes,id',
            'inventory_item_id' => 'nullable|exists:inventory_items,id',
            'current_rate' => ($rate ? 'nullable' : 'required') . '|numeric|min:0|max:99999999',
            'wastage_pct' => 'nullable|numeric|min:0|max:100',
            'gst_rate' => 'nullable|numeric|min:0|max:28',
            'specification' => 'nullable|string|max:500',
            'status' => 'nullable|in:active,inactive',
        ]);
        $data['status'] = $data['status'] ?? 'active';
        $data['wastage_pct'] = (float) ($data['wastage_pct'] ?? 0);
        if (empty($data['code'])) {
            unset($data['code']); // generated on create, kept on update
        }

        return $data;
    }
}
