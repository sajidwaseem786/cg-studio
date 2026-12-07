<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A recorded human performance (≤ 30 s, one piece — never segmented) for one shot. */
class PerformanceCapture extends Model
{
    public const MAX_SECONDS = 30;

    protected $fillable = [
        'project_id', 'shot_id', 'source_asset_id', 'identity_asset_id', 'character_id', 'duration_seconds', 'duration_source',
        'calibration', 'consent', 'consent_at', 'notes', 'ai_generation_id',
    ];

    protected $casts = ['calibration' => 'array', 'consent' => 'boolean', 'consent_at' => 'datetime', 'duration_seconds' => 'float'];

    public function shot(): BelongsTo
    {
        return $this->belongsTo(Shot::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'source_asset_id');
    }

    public function identity(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'identity_asset_id');
    }

    public function character(): BelongsTo
    {
        return $this->belongsTo(Character::class);
    }

    public function generation(): BelongsTo
    {
        return $this->belongsTo(AiGeneration::class, 'ai_generation_id');
    }
}
