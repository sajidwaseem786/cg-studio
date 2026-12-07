<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssetLink extends Model
{
    protected $fillable = ['asset_id', 'linked_asset_id', 'relation'];

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function linkedAsset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'linked_asset_id');
    }
}
