<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EnvironmentView extends Model
{
    protected $fillable = ['environment_id', 'view_key', 'asset_id'];

    public function environment(): BelongsTo
    {
        return $this->belongsTo(Environment::class);
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }
}
