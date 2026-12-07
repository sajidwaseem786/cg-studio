<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Optional bridge between two sequences: the END frame of the last shot of one
 * sequence and the START frame of the first shot of the next. "skip" means a
 * direct cut (no extra shot). No visual transition effects — those are done in DaVinci Resolve.
 */
class BridgeShot extends Model
{
    public const MODES = [
        'skip' => ['Direct cut — no bridge shot', 'Default. The sequences simply cut together; no extra shot is planned.'],
        'bridge' => ['Plan a bridge shot', 'A short extra shot that moves the camera from the last frame of one sequence to the first frame of the next.'],
    ];

    public const CONTINUITY = [
        'camera' => 'Camera position / movement', 'eyeline' => 'Screen direction / eyeline', 'action' => 'Motion / action match',
        'lighting' => 'Lighting / time of day', 'geography' => 'Environment / geography',
    ];

    protected $fillable = [
        'project_id', 'from_storyboard_id', 'to_storyboard_id', 'from_shot_id', 'to_shot_id', 'mode', 'duration_seconds',
        'continuity', 'notes', 'status', 'approved_at', 'video_asset_id', 'master_asset_id',
    ];

    protected $casts = ['continuity' => 'array', 'duration_seconds' => 'float', 'approved_at' => 'datetime'];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function fromStoryboard(): BelongsTo
    {
        return $this->belongsTo(Storyboard::class, 'from_storyboard_id');
    }

    public function toStoryboard(): BelongsTo
    {
        return $this->belongsTo(Storyboard::class, 'to_storyboard_id');
    }

    public function fromShot(): BelongsTo
    {
        return $this->belongsTo(Shot::class, 'from_shot_id');
    }

    public function toShot(): BelongsTo
    {
        return $this->belongsTo(Shot::class, 'to_shot_id');
    }

    /** Upscaled master (Module 7); each upscale is a new version. */
    public function masterAsset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'master_asset_id');
    }

    public function reviewComments(): \Illuminate\Database\Eloquent\Relations\MorphMany
    {
        return $this->morphMany(ReviewComment::class, 'subject')->latest('id');
    }

    public function videoAsset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'video_asset_id');
    }

    public function generations(): \Illuminate\Database\Eloquent\Relations\MorphMany
    {
        return $this->morphMany(AiGeneration::class, 'subject')->latest('id');
    }

    /** Approved bridge with both boundary frames approved: ready for video generation. */
    public function readyForVideo(): bool
    {
        return $this->mode === 'bridge' && $this->status === 'approved'
            && $this->fromShot?->endFrame?->status === 'approved' && $this->toShot?->startFrame?->status === 'approved';
    }

    public function label(): string
    {
        return ($this->fromStoryboard?->name ?? '?').' → '.($this->toStoryboard?->name ?? '?');
    }
}
