<?php

namespace App\Models\Concerns;

use App\Models\AuditLog;
use App\Support\CompanyContext;
use Illuminate\Support\Str;

/**
 * Writes an audit_logs row whenever the model is created, changed, deleted or restored.
 * Secrets (passwords, tokens, Aadhaar) and hidden attributes are never recorded.
 */
trait Auditable
{
    /** Never stored in the audit trail. */
    protected static array $auditNever = ['password', 'remember_token', 'aadhaar_encrypted', 'aadhaar_hash', 'aadhaar',
        'created_at', 'updated_at', 'deleted_at', 'signature'];

    public static function bootAuditable(): void
    {
        static::created(fn ($m) => $m->writeAudit('created', [], $m->auditClean($m->getAttributes())));

        static::updated(function ($m) {
            $new = $m->auditClean($m->getChanges());
            if (!$new) {
                return;
            }
            $old = array_intersect_key($m->auditClean($m->getOriginal()), $new);
            $m->writeAudit('updated', $old, $new);
        });

        static::deleted(function ($m) {
            $event = method_exists($m, 'isForceDeleting') && !$m->isForceDeleting() ? 'trashed' : 'deleted';
            $m->writeAudit($event, $m->auditClean($m->getAttributes()), []);
        });

        if (method_exists(static::class, 'restored')) {
            static::restored(fn ($m) => $m->writeAudit('restored', [], []));
        }
    }

    protected function auditClean(array $values): array
    {
        $skip = array_merge(static::$auditNever, $this->getHidden(), property_exists($this, 'auditExclude') ? $this->auditExclude : []);
        $out = [];
        foreach (array_diff_key($values, array_flip($skip)) as $k => $v) {
            if (is_string($v) && strlen($v) > 500) {
                $v = Str::limit($v, 500);
            }
            $out[$k] = $v instanceof \DateTimeInterface ? $v->format('Y-m-d H:i:s') : $v;
        }

        return $out;
    }

    /** Short human name for the record: "PO-0012", "Ritwik Mitra"… */
    public function auditLabel(): string
    {
        foreach (['po_number', 'invoice_number', 'expense_number', 'credit_note_number', 'receipt_number', 'grn_number',
            'project_code', 'lead_code', 'code', 'title', 'name', 'legal_name', 'email'] as $f) {
            if (!empty($this->attributes[$f])) {
                return (string) $this->attributes[$f];
            }
        }

        return '#' . $this->getKey();
    }

    protected function writeAudit(string $event, array $old, array $new): void
    {
        // Seeders, migrations and console jobs would flood the trail - only record real user activity.
        if (app()->runningInConsole() && !auth()->check()) {
            return;
        }
        try {
            $req = app()->runningInConsole() ? null : request();
            AuditLog::create([
                'user_id' => auth()->id(),
                'company_id' => $this->attributes['company_id'] ?? CompanyContext::id(),
                'event' => $event,
                'auditable_type' => static::class,
                'auditable_id' => $this->getKey(),
                'label' => Str::limit($this->auditLabel(), 250),
                'old_values' => $old ?: null,
                'new_values' => $new ?: null,
                'ip' => $req?->ip(),
                'url' => $req ? Str::limit($req->fullUrl(), 490, '') : null,
            ]);
        } catch (\Throwable $e) {
            report($e); // an audit failure must never block the user's save
        }
    }
}
