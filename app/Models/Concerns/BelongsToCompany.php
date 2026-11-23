<?php

namespace App\Models\Concerns;

use App\Models\Company;
use App\Support\CompanyContext;
use Illuminate\Database\Eloquent\Builder;

/**
 * Every transaction belongs to a company (legal entity).
 *  - New records are stamped with the company the user is working in.
 *  - When the user has picked one company in the header switcher, lists only show that company.
 */
trait BelongsToCompany
{
    public static function bootBelongsToCompany(): void
    {
        static::creating(function ($model) {
            if (empty($model->company_id)) {
                $model->company_id = CompanyContext::id();
            }
        });

        static::addGlobalScope('company', function (Builder $q) {
            if ($id = CompanyContext::filterId()) {
                $q->where(fn ($w) => $w->where($q->qualifyColumn('company_id'), $id)->orWhereNull($q->qualifyColumn('company_id')));
            }
        });
    }

    public function initializeBelongsToCompany(): void
    {
        $this->mergeFillable(['company_id']);
    }

    public function company()
    {
        return $this->belongsTo(Company::class);
    }
}
