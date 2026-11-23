<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

/** A person at a client or lead - one record per decision maker (blueprint §5). */
class Contact extends Model
{
    use Auditable;

    public const DECISION_ROLES = ['Owner', 'Chairman', 'Director', 'General Manager', 'Purchase Head', 'Finance Head', 'Project Head',
        'Architect', 'PMC', 'Interior Designer', 'Site Engineer', 'Admin / Facilities', 'Other'];

    protected $fillable = ['contactable_type', 'contactable_id', 'name', 'designation', 'decision_role', 'phone', 'email',
        'is_decision_maker', 'is_primary', 'influence', 'notes'];

    protected $casts = ['is_decision_maker' => 'boolean', 'is_primary' => 'boolean'];

    public function contactable() { return $this->morphTo(); }

    public function initials(): string
    {
        return collect(explode(' ', $this->name))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('');
    }
}
