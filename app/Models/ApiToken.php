<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** Bearer token for integrations. Only a SHA-256 hash is stored; the plain token is shown once when issued. */
class ApiToken extends Model
{
    public const ABILITIES = ['projects.read' => 'Read projects', 'catalogue.read' => 'Read catalogue & stock', 'leads.create' => 'Create leads (website forms)',
        'walk_ins.create' => 'Create experience-centre enquiries', 'metrics.read' => 'Read management metrics'];

    protected $fillable = ['name', 'user_id', 'token_hash', 'token_hint', 'abilities', 'last_used_at', 'last_ip', 'expires_at', 'revoked_at', 'created_by'];

    protected $casts = ['abilities' => 'array', 'last_used_at' => 'datetime', 'expires_at' => 'datetime', 'revoked_at' => 'datetime'];

    public function user() { return $this->belongsTo(User::class); }

    public function isLive(): bool { return !$this->revoked_at && (!$this->expires_at || $this->expires_at->isFuture()); }
    public function can(string $ability): bool { return in_array($ability, $this->abilities ?? [], true); }

    /** @return array{0: ApiToken, 1: string} the token and its plain text (show once) */
    public static function issue(string $name, User $actingAs, array $abilities, ?\Carbon\Carbon $expires = null): array
    {
        $plain = 'cw_' . Str::random(40);

        return [self::create(['name' => $name, 'user_id' => $actingAs->id, 'token_hash' => hash('sha256', $plain), 'token_hint' => substr($plain, -6), 'abilities' => array_values($abilities),
            'expires_at' => $expires, 'created_by' => auth()->id()]), $plain];
    }
}
