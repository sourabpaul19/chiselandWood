<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Services\FinanceControls;
use App\Services\FinancialStatements;
use Carbon\Carbon;

/** Budget vs actual with forecast at completion, project P&L and the 13-week cash-flow forecast (blueprint §43-45). */
class FinanceControlController extends Controller
{
    public function __construct(private FinanceControls $fc) {}

    public function portfolio()
    {
        $rows = $this->fc->portfolio();

        return view('admin.finance.portfolio', ['rows' => $rows]);
    }

    public function project(Project $project)
    {
        $pl = $this->fc->projectPl($project);
        $cc = $this->fc->costControl($project);
        $tl = app(FinancialStatements::class)->profitAndLoss(Carbon::parse('2000-04-01'), today(), null, $project->id);

        return view('admin.finance.project', ['project' => $project->load(['contract', 'client.user']), 'pl' => $pl, 'cc' => $cc, 'lines' => $tl]);
    }

    public function cashFlow()
    {
        return view('admin.finance.cash-flow', $this->fc->cashFlow());
    }
}
