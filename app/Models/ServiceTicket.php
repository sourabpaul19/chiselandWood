<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/** After-sales service request (blueprint §66): complaint -> assigned technician -> visit -> resolution -> parts & cost -> feedback -> closure. */
class ServiceTicket extends Model
{
    use BelongsToCompany, Auditable;

    public const STATUSES = ['open' => 'Open', 'assigned' => 'Assigned', 'scheduled' => 'Visit scheduled', 'in_progress' => 'In progress', 'resolved' => 'Resolved - awaiting feedback',
        'closed' => 'Closed', 'cancelled' => 'Cancelled'];
    public const TONES = ['open' => 'neg', 'assigned' => 'warn', 'scheduled' => 'info', 'in_progress' => 'info', 'resolved' => 'pos', 'closed' => 'muted', 'cancelled' => 'muted'];
    public const CATEGORIES = ['carpentry' => 'Carpentry / furniture', 'hardware' => 'Hinges, channels & hardware', 'electrical' => 'Electrical & lighting', 'plumbing' => 'Plumbing',
        'painting' => 'Paint & polish', 'false_ceiling' => 'False ceiling', 'other' => 'Other'];
    public const SLA_HOURS = ['high' => 24, 'medium' => 72, 'low' => 168];

    protected $fillable = ['company_id', 'ticket_no', 'client_id', 'project_id', 'warranty_id', 'amc_contract_id', 'coverage', 'source', 'category', 'title', 'description', 'priority',
        'sla_due_at', 'status', 'technician_staff_id', 'scheduled_for', 'resolved_at', 'resolution', 'labour_cost', 'parts_cost', 'charge_amount', 'service_invoice_id',
        'feedback_rating', 'feedback_comment', 'closed_at', 'created_by'];

    protected $casts = ['sla_due_at' => 'datetime', 'scheduled_for' => 'date', 'resolved_at' => 'datetime', 'closed_at' => 'datetime'];

    public function client() { return $this->belongsTo(Client::class); }
    public function project() { return $this->belongsTo(Project::class); }
    public function warranty() { return $this->belongsTo(Warranty::class); }
    public function amc() { return $this->belongsTo(AmcContract::class, 'amc_contract_id'); }
    public function technician() { return $this->belongsTo(Staff::class, 'technician_staff_id'); }
    public function visits() { return $this->hasMany(ServiceVisit::class)->latest('visit_date'); }
    public function parts() { return $this->hasMany(ServicePart::class); }
    public function invoice() { return $this->belongsTo(ServiceInvoice::class, 'service_invoice_id'); }
    public function photos() { return $this->morphMany(SitePhoto::class, 'photoable'); }
    public function creator() { return $this->belongsTo(User::class, 'created_by'); }

    public function isOpen(): bool { return !in_array($this->status, ['resolved', 'closed', 'cancelled'], true); }
    public function slaBreached(): bool { return $this->sla_due_at && ($this->resolved_at ? $this->resolved_at->gt($this->sla_due_at) : ($this->isOpen() && $this->sla_due_at->isPast())); }
    public function totalCost(): float { return round((float) $this->labour_cost + (float) $this->parts_cost, 2); }

    protected static function booted()
    {
        static::creating(function (ServiceTicket $t) {
            $t->ticket_no ??= 'SRQ-' . str_pad((string) ((static::withoutGlobalScope('company')->max('id') ?? 0) + 1), 4, '0', STR_PAD_LEFT);
            $t->sla_due_at ??= now()->addHours(self::SLA_HOURS[$t->priority ?? 'medium'] ?? 72);
            $t->created_by ??= auth()->id();
        });
    }
}
