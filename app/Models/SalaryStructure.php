<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Monthly salary components in force from a date. */
class SalaryStructure extends Model
{
    protected $fillable = ['staff_id', 'effective_from', 'basic', 'hra', 'conveyance', 'special_allowance', 'other_allowance', 'pf_applicable', 'pt_applicable', 'note', 'created_by'];

    protected $casts = ['effective_from' => 'date', 'pf_applicable' => 'boolean', 'pt_applicable' => 'boolean'];

    public function staff() { return $this->belongsTo(Staff::class); }

    public function gross(): float
    {
        return round((float) $this->basic + (float) $this->hra + (float) $this->conveyance + (float) $this->special_allowance + (float) $this->other_allowance, 2);
    }

    /** Monthly cost to company incl. employer PF / ESI at full attendance. */
    public function ctcMonthly(): float
    {
        $pf = config('payroll.pf');
        $esi = config('payroll.esi');
        $pfBase = $pf['cap_at_ceiling'] ? min((float) $this->basic, $pf['wage_ceiling']) : (float) $this->basic;
        $er = $this->pf_applicable ? round($pfBase * $pf['employer_rate'] / 100) : 0;
        $esiEr = $this->gross() <= $esi['threshold'] ? round($this->gross() * $esi['employer_rate'] / 100) : 0;

        return round($this->gross() + $er + $esiEr, 2);
    }
}
