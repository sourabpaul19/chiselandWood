<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PartnerRequest extends Model
{
    public const TYPES = ['quotation' => 'Quotation', 'sample' => 'Samples', 'design_help' => 'Design assistance'];
    public const STATUSES = ['open' => 'Received', 'in_progress' => 'Being worked on', 'done' => 'Done', 'declined' => 'Declined'];
    public const TONES = ['open' => 'warn', 'in_progress' => 'info', 'done' => 'pos', 'declined' => 'muted'];

    protected $fillable = ['request_no', 'partner_id', 'type', 'project_name', 'client_name', 'details', 'items', 'status', 'response', 'retail_order_id', 'handled_by'];

    protected $casts = ['items' => 'array'];

    public function partner() { return $this->belongsTo(Partner::class); }
    public function order() { return $this->belongsTo(RetailOrder::class, 'retail_order_id'); }
    public function handler() { return $this->belongsTo(User::class, 'handled_by'); }

    protected static function booted()
    {
        static::creating(fn (PartnerRequest $r) => $r->request_no ??= next_doc_no('partner_requests', 'request_no', 'PRQ-'));
    }
}
