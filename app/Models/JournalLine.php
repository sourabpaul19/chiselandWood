<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class JournalLine extends Model
{
    protected $fillable = ['journal_entry_id', 'account_id', 'debit', 'credit', 'party_type', 'party_id', 'project_id', 'wbs_id', 'note', 'cleared_on'];

    protected $casts = ['debit' => 'decimal:2', 'credit' => 'decimal:2', 'cleared_on' => 'date'];

    public function entry() { return $this->belongsTo(JournalEntry::class, 'journal_entry_id'); }
    public function account() { return $this->belongsTo(Account::class); }
    public function project() { return $this->belongsTo(Project::class); }

    public static function partyLabel(?string $type, $id): ?string
    {
        static $cache = [];

        return $cache[$type . $id] ??= match ($type) {
            'client' => Client::with('user')->find($id)?->user?->name,
            'vendor' => Vendor::with('user')->find($id)?->displayName(),
            'supplier' => InventoryVendor::with('user')->find($id)?->user?->name,
            'employee' => Staff::with('user')->find($id)?->name(),
            'partner' => Partner::withoutGlobalScope('company')->find($id)?->label(),
            'retail' => ($o = RetailOrder::withoutGlobalScope('company')->find($id)) ? $o->customer_name . ' (' . $o->order_no . ')' : null,
            default => null,
        };
    }

    public function partyName(): ?string { return self::partyLabel($this->party_type, $this->party_id); }
}
