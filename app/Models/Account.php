<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Chart of accounts. system_key identifies the accounts the posting engine uses. */
class Account extends Model
{
    public const TYPES = ['asset' => 'Asset', 'liability' => 'Liability', 'equity' => 'Equity', 'income' => 'Income', 'expense' => 'Expense'];

    protected $fillable = ['code', 'name', 'type', 'group', 'system_key', 'is_bank', 'is_cash', 'bank_name', 'account_last4', 'ifsc', 'opening_balance', 'opening_date', 'company_id', 'status'];

    protected $casts = ['is_bank' => 'boolean', 'is_cash' => 'boolean', 'opening_balance' => 'decimal:2', 'opening_date' => 'date'];

    public function lines() { return $this->hasMany(JournalLine::class); }

    public function label(): string { return $this->code . ' · ' . $this->name; }

    /** Assets and expenses carry debit balances. */
    public function isDebitNature(): bool { return in_array($this->type, ['asset', 'expense'], true); }

    private static array $cache = [];

    public static function key(string $key): self
    {
        return self::$cache[$key] ??= self::where('system_key', $key)->firstOrFail();
    }

    public static function flushCache(): void { self::$cache = []; }

    /** Bank and cash accounts for payment forms. */
    public static function money()
    {
        return self::where(fn ($q) => $q->where('is_bank', true)->orWhere('is_cash', true))->where('status', 'active')->orderBy('code')->get();
    }
}
