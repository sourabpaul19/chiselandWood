<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Warranty extends Model
{
    protected $fillable = ['client_id', 'project_id', 'title', 'starts_on', 'ends_on', 'scope'];

    protected $casts = ['starts_on' => 'date', 'ends_on' => 'date'];

    public function client() { return $this->belongsTo(Client::class); }
    public function project() { return $this->belongsTo(Project::class); }
    public function isActive(): bool { return $this->starts_on->lte(today()) && $this->ends_on->gte(today()); }
}
