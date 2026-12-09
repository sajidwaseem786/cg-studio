<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A recorded / imported motion reference version of a shot (stored as a version of the shot's previz video asset). */
class PrevizMotion extends Model
{
    protected $fillable = ['project_id', 'shot_id', 'asset_version_id', 'version', 'name', 'source', 'duration', 'status', 'block_rev', 'snapshot'];

    protected $casts = ['snapshot' => 'array', 'duration' => 'float', 'block_rev' => 'integer', 'version' => 'integer'];

    public function shot(): BelongsTo
    {
        return $this->belongsTo(Shot::class);
    }

    public function assetVersion(): BelongsTo
    {
        return $this->belongsTo(AssetVersion::class);
    }
}
