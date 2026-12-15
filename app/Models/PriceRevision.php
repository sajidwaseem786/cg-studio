<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A versioned provider price (USD) for one model, with reason and effective date. new_price null = unknown (blocks). */
class PriceRevision extends Model
{
    protected $fillable = ['model_key', 'variant', 'old_price', 'new_price', 'reason', 'effective_at', 'created_by'];

    protected $casts = ['effective_at' => 'datetime', 'old_price' => 'float', 'new_price' => 'float'];

    public function author()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
