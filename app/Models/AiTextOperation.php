<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** V1.43: one quoted, confirmed request to the integrated writing assistant. USD and provider ids stay server-side. */
class AiTextOperation extends Model
{
    protected $fillable = ['user_id', 'project_id', 'quote_id', 'idempotency_key', 'driver', 'model', 'operation', 'input_hash', 'status',
        'reserved_coins', 'reserve_split', 'charged_coins', 'usd_estimate', 'usd_actual', 'usage', 'provider_response_id', 'output', 'error',
        'prepared_import_id', 'sent_at', 'finished_at'];

    protected $casts = ['reserve_split' => 'array', 'usage' => 'array', 'sent_at' => 'datetime', 'finished_at' => 'datetime'];

    protected $hidden = ['usd_estimate', 'usd_actual', 'provider_response_id', 'output'];

    public function isOpen(): bool
    {
        return in_array($this->status, ['reserved', 'sent'], true);
    }
}
