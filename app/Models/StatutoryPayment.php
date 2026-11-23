<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class StatutoryPayment extends Model
{
    use BelongsToCompany;

    public const KINDS = ['pf' => 'Provident fund (ECR)', 'esi' => 'ESI', 'pt' => 'Professional tax'];
    public const ACCOUNTS = ['pf' => 'pf_payable', 'esi' => 'esi_payable', 'pt' => 'pt_payable'];

    protected $fillable = ['company_id', 'kind', 'period', 'amount', 'paid_on', 'reference', 'bank_account_id', 'created_by'];

    protected $casts = ['paid_on' => 'date'];

    public function bank() { return $this->belongsTo(Account::class, 'bank_account_id'); }
}
