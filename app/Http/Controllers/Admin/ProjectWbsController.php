<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\ProjectWbs;
use App\Models\WbsTemplate;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * A project's work breakdown: WBS lines with a budget each. Spend booked against a line
 * (expenses + purchase orders) is shown next to its budget on the project page.
 */
class ProjectWbsController extends Controller
{
    public function applyTemplate(Request $request, Project $project)
    {
        $tpl = WbsTemplate::with('items')->find($request->wbs_template_id) ?? WbsTemplate::forProject($project);
        if (!$tpl) {
            return back()->with('error', 'Create a WBS template first (Setup → Cost codes & WBS).');
        }
        $added = ProjectWbs::applyTemplate($project, $tpl);

        return redirect(route('admin.projects.show', $project) . '#wbs')
            ->with('success', $added ? "Added $added WBS lines from {$tpl->name}." : 'The project already has every line in that template.');
    }

    public function store(Request $request, Project $project)
    {
        $data = $this->validated($request, $project);
        $data['sort'] = (int) ProjectWbs::where('project_id', $project->id)->max('sort') + 1;
        $project->wbs()->create($data);

        return redirect(route('admin.projects.show', $project) . '#wbs')->with('success', 'WBS line ' . $data['code'] . ' added.');
    }

    public function update(Request $request, ProjectWbs $projectWb)
    {
        $projectWb->update($this->validated($request, $projectWb->project, $projectWb));

        return redirect(route('admin.projects.show', $projectWb->project_id) . '#wbs')->with('success', 'WBS line ' . $projectWb->code . ' updated.');
    }

    /** Save every line's budget at once from the budget table. */
    public function budgets(Request $request, Project $project)
    {
        $data = $request->validate(['budget' => 'array', 'budget.*' => 'nullable|numeric|min:0|max:9999999999']);
        foreach ($data['budget'] ?? [] as $id => $amount) {
            ProjectWbs::where('project_id', $project->id)->where('id', $id)->first()?->update(['budget_amount' => (float) $amount]);
        }

        return redirect(route('admin.projects.show', $project) . '#wbs')->with('success', 'Budgets saved.');
    }

    public function destroy(ProjectWbs $projectWb)
    {
        $used = $projectWb->expenses()->count() + $projectWb->purchaseOrders()->count() + $projectWb->tasks()->count();
        if ($used) {
            return redirect(route('admin.projects.show', $projectWb->project_id) . '#wbs')
                ->with('error', $projectWb->label() . ' has ' . $used . ' expenses, POs or tasks booked to it. Mark it inactive instead.');
        }
        $projectId = $projectWb->project_id;
        $projectWb->delete();

        return redirect(route('admin.projects.show', $projectId) . '#wbs')->with('success', 'WBS line removed.');
    }

    /** JSON list of a project's active WBS lines (for the expense / PO forms). */
    public function options(Project $project)
    {
        return response()->json($project->wbs()->where('status', 'active')->with('costCode:id,code,name')->get(['id', 'code', 'name', 'cost_code_id'])
            ->map(fn ($w) => ['id' => $w->id, 'label' => $w->label(), 'cost_code_id' => $w->cost_code_id]));
    }

    private function validated(Request $request, Project $project, ?ProjectWbs $line = null): array
    {
        $request->merge(['code' => strtoupper(trim((string) $request->code))]);

        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', Rule::unique('project_wbs', 'code')->where('project_id', $project->id)->ignore($line?->id)],
            'name' => 'required|string|max:255',
            'cost_code_id' => 'nullable|exists:cost_codes,id',
            'budget_amount' => 'nullable|numeric|min:0|max:9999999999',
            'owner_user_id' => 'nullable|exists:users,id',
            'status' => 'nullable|in:active,inactive',
        ]);
        $data['status'] = $data['status'] ?? 'active';
        $data['budget_amount'] = (float) ($data['budget_amount'] ?? 0);

        return $data;
    }
}
