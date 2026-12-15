<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/** Append-only admin action audit (Admin Panel "Roles & audit"). Rows are never updated or deleted. */
class AdminAudit extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'role', 'action', 'target', 'reason', 'changes', 'ip'];

    protected $casts = ['changes' => 'array', 'created_at' => 'datetime'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('The admin audit trail is append-only.'));
        static::deleting(fn () => throw new LogicException('The admin audit trail is append-only.'));
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
