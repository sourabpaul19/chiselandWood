<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LeadActivity extends Model
{
    public const UPDATED_AT = null;

    /** Activity types people log by hand, with their icon and label. */
    public const LOGGABLE = [
        'note'       => ['fa-note-sticky', 'Note'],
        'call'       => ['fa-phone', 'Call'],
        'whatsapp'   => ['fa-comment-dots', 'WhatsApp'],
        'email'      => ['fa-envelope', 'Email'],
        'meeting'    => ['fa-handshake', 'Meeting'],
        'site_visit' => ['fa-house-chimney', 'Site visit'],
        'quotation'  => ['fa-file-invoice', 'Quotation'],
    ];

    /** Types the system records automatically. */
    public const SYSTEM = [
        'created'    => ['fa-plus', 'Created'],
        'stage'      => ['fa-arrow-right-arrow-left', 'Stage change'],
        'follow_up'  => ['fa-calendar-check', 'Follow-up'],
        'assignment' => ['fa-user-tag', 'Assignment'],
        'converted'  => ['fa-trophy', 'Converted'],
        'updated'    => ['fa-pen', 'Details updated'],
    ];

    protected $fillable = ['lead_id', 'user_id', 'type', 'body', 'outcome', 'meta'];

    protected $casts = ['meta' => 'array'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function icon(): string
    {
        return (self::LOGGABLE + self::SYSTEM)[$this->type][0] ?? 'fa-circle';
    }

    public function label(): string
    {
        return (self::LOGGABLE + self::SYSTEM)[$this->type][1] ?? ucfirst($this->type);
    }

    public function isManual(): bool
    {
        return array_key_exists($this->type, self::LOGGABLE);
    }

    public static function log(int $leadId, string $type, ?string $body = null, ?string $outcome = null, array $meta = []): self
    {
        return static::create([
            'lead_id' => $leadId, 'user_id' => auth()->id(), 'type' => $type,
            'body' => $body, 'outcome' => $outcome, 'meta' => $meta ?: null,
        ]);
    }
}
