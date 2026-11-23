<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\ControlTower;

/** CEO morning screen and the management control tower (blueprint §68-69). */
class ControlTowerController extends Controller
{
    public function __construct(private ControlTower $ct) {}

    public function morning()
    {
        $projects = $this->ct->projects();
        $cash = $this->ct->cash();
        $proc = $this->ct->procurement();
        $live = $projects->filter(fn ($p) => $p->contract > 0 && $p->margin !== null);

        return view('admin.control-tower.morning', [
            'b' => $this->ct->business(), 'cash' => $cash, 'projects' => $projects,
            'margin' => $live->sum('contract') ? round($live->sum('forecast_profit') / $live->sum('contract') * 100, 1) : null,
            'approvals' => $this->ct->approvals(auth()->user()), 'alerts' => $this->ct->alerts($projects, $cash, $proc),
        ]);
    }

    public function tower()
    {
        $projects = $this->ct->projects();

        return view('admin.control-tower.tower', ['b' => $this->ct->business(), 'projects' => $projects, 'cash' => $this->ct->cash(), 'proc' => $this->ct->procurement(),
            'people' => $this->ct->people()]);
    }
}
