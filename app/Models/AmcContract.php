<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class AmcContract extends Model
{
    use BelongsToCompany, Auditable;

    protected $fillable = ['company_id', 'amc_no', 'client_id', 'project_id', 'starts_on', 'ends_on', 'value', 'visits_included', 'scope', 'status', 'service_invoice_id', 'created_by'];

    protected $casts = ['starts_on' => 'date', 'ends_on' => 'date'];

    public function client() { return $this->belongsTo(Client::class); }
    public function project() { return $this->belongsTo(Project::class); }
    public function invoice() { return $this->belongsTo(ServiceInvoice::class, 'service_invoice_id'); }
    public function tickets() { return $this->hasMany(ServiceTicket::class); }
    public function isActive(): bool { return $this->status === 'active' && $this->starts_on->lte(today()) && $this->ends_on->gte(today()); }
    public function visitsUsed(): int { return ServiceVisit::whereIn('service_ticket_id', $this->tickets()->pluck('id'))->count(); }

    protected static function booted()
    {
        static::creating(function (AmcContract $a) {
            $a->amc_no ??= 'AMC-' . str_pad((string) ((static::withoutGlobalScope('company')->max('id') ?? 0) + 1), 4, '0', STR_PAD_LEFT);
            $a->created_by ??= auth()->id();
        });
    }
}
