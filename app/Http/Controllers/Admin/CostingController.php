<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CostCode;
use App\Models\ProjectType;
use App\Models\WbsTemplate;
use App\Models\WbsTemplateItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Cost codes (what money is spent on) and WBS templates (how a project is broken down).
 * Every expense and purchase order can be tagged with project -> WBS line -> cost code.
 */
class CostingController extends Controller
{
    public function index()
    {
        $codes = CostCode::with('parent')->orderBy('sort')->orderBy('code')->get();

        // Spend booked against each cost code (expenses + purchase orders, excluding cancelled POs)
        $spend = DB::table('expenses')->selectRaw('cost_code_id, SUM(amount) amt')->whereNotNull('cost_code_id')->groupBy('cost_code_id')->pluck('amt', 'cost_code_id');
        foreach (DB::table('purchase_orders')->selectRaw('cost_code_id, SUM(total_amount) amt')->whereNotNull('cost_code_id')
            ->where('status', '!=', 'cancelled')->groupBy('cost_code_id')->pluck('amt', 'cost_code_id') as $id => $amt) {
            $spend[$id] = ($spend[$id] ?? 0) + $amt;
        }
        $budget = DB::table('project_wbs')->selectRaw('cost_code_id, SUM(budget_amount) amt')->whereNotNull('cost_code_id')->groupBy('cost_code_id')->pluck('amt', 'cost_code_id');

        return view('admin.costing.index', [
            'codes' => $codes,
            'spend' => $spend,
            'budget' => $budget,
            'templates' => WbsTemplate::with(['items.costCode', 'projectType'])->orderByDesc('is_default')->orderBy('name')->get(),
            'projectTypes' => ProjectType::orderBy('name')->get(['id', 'name']),
        ]);
    }

    /* ------------------------------ Cost codes ------------------------------ */

    public function storeCode(Request $request)
    {
        $data = $this->validateCode($request);
        $data['sort'] ??= (int) CostCode::max('sort') + 1;
        CostCode::create($data);

        return back()->with('success', 'Cost code ' . $data['code'] . ' added.');
    }

    public function updateCode(Request $request, CostCode $costCode)
    {
        $costCode->update($this->validateCode($request, $costCode));

        return back()->with('success', 'Cost code ' . $costCode->code . ' updated.');
    }

    public function destroyCode(CostCode $costCode)
    {
        $used = DB::table('expenses')->where('cost_code_id', $costCode->id)->count()
            + DB::table('purchase_orders')->where('cost_code_id', $costCode->id)->count()
            + DB::table('project_wbs')->where('cost_code_id', $costCode->id)->count();
        if ($used) {
            return back()->with('error', $costCode->label() . ' is used on ' . $used . ' records. Mark it inactive instead.');
        }
        $costCode->delete();

        return back()->with('success', 'Cost code removed.');
    }

    private function validateCode(Request $request, ?CostCode $code = null): array
    {
        $request->merge(['code' => strtoupper(trim((string) $request->code))]);

        return $request->validate([
            'code' => ['required', 'alpha_dash', 'max:10', Rule::unique('cost_codes', 'code')->ignore($code?->id)],
            'name' => 'required|string|max:255',
            'parent_id' => ['nullable', 'exists:cost_codes,id', Rule::notIn([$code?->id])],
            'description' => 'nullable|string|max:500',
            'sort' => 'nullable|integer|min:0|max:9999',
            'status' => 'required|in:active,inactive',
        ]);
    }

    /* ------------------------------ WBS templates ------------------------------ */

    public function storeTemplate(Request $request)
    {
        $data = $this->validateTemplate($request);
        DB::transaction(function () use ($data, $request) {
            if ($data['is_default']) {
                WbsTemplate::query()->update(['is_default' => false]);
            }
            $tpl = WbsTemplate::create($data);
            // Start from a copy of another template when asked
            if ($from = WbsTemplate::find($request->copy_from)) {
                foreach ($from->items as $item) {
                    $tpl->items()->create($item->only(['code', 'name', 'cost_code_id', 'sort']));
                }
            }
        });

        return back()->with('success', 'WBS template ' . $data['name'] . ' added.');
    }

    public function updateTemplate(Request $request, WbsTemplate $wbsTemplate)
    {
        $data = $this->validateTemplate($request, true);
        $rows = collect($request->input('items', []))->filter(fn ($r) => trim((string) ($r['name'] ?? '')) !== '')->values();
        $request->merge(['items' => $rows->all()]);
        $request->validate([
            'items.*.code' => 'required|string|max:20|distinct',
            'items.*.name' => 'required|string|max:255',
            'items.*.cost_code_id' => 'nullable|exists:cost_codes,id',
        ], ['items.*.code.distinct' => 'Each WBS code must be unique within the template.', 'items.*.code.required' => 'Every line needs a code.']);

        DB::transaction(function () use ($wbsTemplate, $data, $rows) {
            if ($data['is_default']) {
                WbsTemplate::where('id', '!=', $wbsTemplate->id)->update(['is_default' => false]);
            }
            $wbsTemplate->update($data);
            WbsTemplateItem::where('wbs_template_id', $wbsTemplate->id)->delete();
            foreach ($rows as $i => $r) {
                $wbsTemplate->items()->create(['code' => strtoupper(trim($r['code'])), 'name' => trim($r['name']),
                    'cost_code_id' => $r['cost_code_id'] ?: null, 'sort' => $i + 1]);
            }
        });

        return back()->with('success', $wbsTemplate->name . ' saved with ' . $rows->count() . ' lines.');
    }

    public function destroyTemplate(WbsTemplate $wbsTemplate)
    {
        if ($wbsTemplate->is_default) {
            return back()->with('error', 'Make another template the default first.');
        }
        $wbsTemplate->delete();

        return back()->with('success', 'WBS template removed.');
    }

    private function validateTemplate(Request $request, bool $updating = false): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'project_type_id' => 'nullable|exists:project_types,id',
            'description' => 'nullable|string|max:500',
        ]);
        $data['is_default'] = $request->boolean('is_default');

        return $data;
    }
}
