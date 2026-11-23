<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ServiceVisit extends Model
{
    protected $fillable = ['service_ticket_id', 'staff_id', 'visit_date', 'hours', 'notes', 'outcome'];

    protected $casts = ['visit_date' => 'date'];

    public function ticket() { return $this->belongsTo(ServiceTicket::class, 'service_ticket_id'); }
    public function staff() { return $this->belongsTo(Staff::class); }
}
