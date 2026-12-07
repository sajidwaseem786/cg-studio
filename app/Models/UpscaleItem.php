<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** One clip of an upscale job — the unit that is sent, checked, retried and saved (a checkpoint). */
class UpscaleItem extends Model
{
    public const STATUSES = [
        'pending' => 'Waiting', 'running' => 'Upscaling', 'completed' => 'Done', 'failed' => 'Failed',
        'skipped' => 'Skipped', 'cancelled' => 'Cancelled',
    ];

    protected $fillable = [
        'upscale_job_id', 'project_id', 'position', 'subject_type', 'subject_id', 'label', 'source_asset_id', 'source_version_id',
        'duration_seconds', 'source_height', 'upscale_factor', 'status', 'attempts', 'ai_generation_id', 'result_asset_id',
        'result_version_id', 'estimated_cost', 'error', 'started_at', 'finished_at',
    ];

    protected $casts = [
        'duration_seconds' => 'float', 'upscale_factor' => 'float', 'estimated_cost' => 'float',
        'started_at' => 'datetime', 'finished_at' => 'datetime',
    ];

    public function job(): BelongsTo
    {
        return $this->belongsTo(UpscaleJob::class, 'upscale_job_id');
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function sourceVersion(): BelongsTo
    {
        return $this->belongsTo(AssetVersion::class, 'source_version_id');
    }

    public function resultVersion(): BelongsTo
    {
        return $this->belongsTo(AssetVersion::class, 'result_version_id');
    }

    public function generation(): BelongsTo
    {
        return $this->belongsTo(AiGeneration::class, 'ai_generation_id');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }
}
