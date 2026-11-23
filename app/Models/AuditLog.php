<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'company_id', 'event', 'auditable_type', 'auditable_id', 'label', 'old_values', 'new_values', 'ip', 'url'];

    protected $casts = ['old_values' => 'array', 'new_values' => 'array'];

    public function user() { return $this->belongsTo(User::class); }
    public function company() { return $this->belongsTo(Company::class); }

    public function modelName(): string
    {
        return $this->auditable_type ? Str::headline(class_basename($this->auditable_type)) : '—';
    }

    /** Write a free-form entry (login, approval decision…). */
    public static function record(string $event, ?string $label, $subject = null, array $new = []): void
    {
        $req = app()->runningInConsole() ? null : request();
        static::create([
            'user_id' => auth()->id() ?? ($subject instanceof User ? $subject->id : null),
            'company_id' => \App\Support\CompanyContext::id(),
            'event' => $event,
            'auditable_type' => $subject ? get_class($subject) : null,
            'auditable_id' => $subject?->getKey(),
            'label' => $label,
            'new_values' => $new ?: null,
            'ip' => $req?->ip(),
            'url' => $req ? Str::limit($req->fullUrl(), 490, '') : null,
        ]);
    }
}
