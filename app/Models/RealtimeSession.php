<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** V1.41.2 AM-040: a bounded H3 Max Reference Director session (reserve → consume → reconcile). */
class RealtimeSession extends Model
{
    protected $fillable = ['user_id', 'project_id', 'driver', 'idempotency_key', 'provider_session_id', 'status', 'end_reason', 'references', 'settings',
        'max_seconds', 'consumed_seconds', 'reserved_coins', 'reserve_split', 'charged_coins', 'usd_per_second', 'started_at', 'last_seen_at', 'ended_at'];

    protected $casts = ['references' => 'array', 'settings' => 'array', 'reserve_split' => 'array', 'consumed_seconds' => 'float',
        'started_at' => 'datetime', 'last_seen_at' => 'datetime', 'ended_at' => 'datetime'];

    protected $hidden = ['usd_per_second', 'provider_session_id'];

    public function isOpen(): bool
    {
        return in_array($this->status, ['reserved', 'live'], true);
    }
}
