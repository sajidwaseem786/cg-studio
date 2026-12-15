<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class AiGeneration extends Model
{
    public const STATUSES = [
        'queued' => 'Queued',
        'submitted' => 'Sent to fal.ai',
        'running' => 'Generating',
        'completed' => 'Completed',
        'failed' => 'Failed',
        'cancelled' => 'Cancelled',
    ];

    public const PURPOSES = [
        'character_portrait' => 'Character image', 'storyboard_panel' => 'Storyboard frame', 'shot_frame' => 'Start / end frame',
        'shot_video' => 'Shot video', 'voice_line' => 'Voice / dialogue', 'performance_video' => 'Performance capture', 'bridge_video' => 'Bridge shot video',
        'upscale' => 'Upscale (Topaz)', 'title_animation' => 'Title animation',
    ];

    /**
     * FI-04: a paid request may not start when an admin price or model change took effect after the screen
     * the user confirmed was rendered (TrackPriceVersion). The next screen shows the refreshed quote.
     */
    protected static function booted(): void
    {
        static::creating(function () {
            $seen = app()->bound('request') ? request()->attributes->get(\App\Http\Middleware\TrackPriceVersion::SEEN) : null;
            if ($seen !== null && $seen !== \App\Support\Admin\PriceBook::fingerprint()) {
                throw new \RuntimeException('AI prices or models were updated after this quote was shown. Review the refreshed quote and confirm again — nothing was charged.');
            }
        });
    }

    protected $fillable = [
        'project_id', 'user_id', 'subject_type', 'subject_id', 'purpose', 'provider', 'model', 'prompt', 'params', 'reference_asset_ids',
        'status', 'provider_request_id', 'status_url', 'response_url', 'cancel_url', 'estimated_cost', 'error', 'result_asset_ids',
        'polls', 'submitted_at', 'finished_at', 'attempt', 'retry_of_id',
    ];

    protected $casts = [
        'params' => 'array', 'reference_asset_ids' => 'array', 'result_asset_ids' => 'array',
        'submitted_at' => 'datetime', 'finished_at' => 'datetime', 'estimated_cost' => 'float',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function retryOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'retry_of_id');
    }

    public function canRetry(): bool
    {
        return in_array($this->status, ['failed', 'cancelled'], true);
    }

    public function purposeLabel(): string
    {
        return self::PURPOSES[$this->purpose] ?? str_replace('_', ' ', $this->purpose);
    }

    public function isRunning(): bool
    {
        return in_array($this->status, ['queued', 'submitted', 'running'], true);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }
}
