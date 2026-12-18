<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** A server-side quote (AM-013 / engineering contract "Quote"). The USD amount never leaves the server. */
class GenerationQuote extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $hidden = ['usd'];

    protected $casts = ['expires_at' => 'datetime', 'used_at' => 'datetime', 'usd' => 'float', 'coins' => 'integer'];
}
