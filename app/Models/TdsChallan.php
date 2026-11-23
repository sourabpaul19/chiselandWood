<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

class TdsChallan extends Model
{
    use BelongsToCompany;

    public const SECTIONS = ['192' => '192 · salaries', '194C' => '194C · contractors', '194Q' => '194Q · purchase of goods'];
    public const ACCOUNTS = ['192' => 'tds_192', '194C' => 'tds_194c', '194Q' => 'tds_194q'];

    protected $fillable = ['company_id', 'section', 'period', 'amount', 'interest', 'challan_no', 'bsr_code', 'deposited_on', 'bank_account_id', 'created_by'];

    protected $casts = ['deposited_on' => 'date', 'amount' => 'decimal:2', 'interest' => 'decimal:2'];

    public function bank() { return $this->belongsTo(Account::class, 'bank_account_id'); }

    /** TDS deducted in a month is due by the 7th of the next month (30 April for March). */
    public static function dueDate(string $period): Carbon
    {
        $m = Carbon::createFromFormat('Y-m-d', $period . '-01')->startOfDay();

        return $m->month === 3 ? $m->copy()->setDate($m->year, 4, 30) : $m->copy()->addMonthNoOverflow()->day(7);
    }
}
