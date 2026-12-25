<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends Model
{
    protected static function booted(): void
    {
        static::updating(fn () => throw new \\LogicException('Audit logs are append-only. Record a compensating event instead.'));
        static::deleting(fn () => throw new \\LogicException('Audit logs cannot be deleted through the application.'));
    }

    protected $fillable = [
        'tenant_id', 'user_id', 'event', 'subject_type', 'subject_id',
        'properties', 'ip_address', 'user_agent',
    ];

    protected function casts(): array
    {
        return ['properties' => 'array'];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
