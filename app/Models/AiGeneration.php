<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class AiGeneration extends Model
{
    public const STATUSES = [
        'queued' => 'Queued',
        'submitted' => 'Sent for generation',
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

    /** V1.41 AM-002: the shared progress stages, in order. */
    public const STAGES = [
        'quote_confirmed' => 'Quote confirmed', 'preparing' => 'Preparing references', 'submitted' => 'Submitted', 'queued' => 'Queued',
        'generating' => 'Generating', 'retrieving' => 'Retrieving', 'saving' => 'Saving to origin', 'ready' => 'Ready for review',
    ];

    /**
     * FI-04: a paid request may not start when an admin price or model change took effect after the screen
     * the user confirmed was rendered (TrackPriceVersion). The next screen shows the refreshed quote.
     */
    protected static function booted(): void
    {
        static::creating(function (self $gen) {
            $gen->display_id ??= \App\Support\JobIds::next(); // AM-017
            $gen->stage ??= 'quote_confirmed';
            $gen->stage_log ??= [['stage' => 'quote_confirmed', 'at' => now()->toIso8601String()]];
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
        'display_id', 'idempotency_key', 'quote_id', 'depends_on_id', 'stage', 'stage_log', 'progress', 'route_mode', 'route_log',
        'coins', 'coin_state', 'provider_cost', 'purged_at',
    ];

    /** Provider cost never reaches filmmaker clients through model serialization (AM-013). */
    protected $hidden = ['estimated_cost', 'provider_cost'];

    protected $casts = [
        'params' => 'array', 'reference_asset_ids' => 'array', 'result_asset_ids' => 'array',
        'submitted_at' => 'datetime', 'finished_at' => 'datetime', 'estimated_cost' => 'float',
        'stage_log' => 'array', 'route_log' => 'array', 'purged_at' => 'datetime', 'provider_cost' => 'float',
    ];

    /** Records a progress stage once (AM-002). Stages are persisted, so progress survives navigation and reload. */
    public function markStage(string $stage, ?int $progress = null): void
    {
        if (! isset(self::STAGES[$stage])) {
            return;
        }
        $log = $this->stage_log ?? [];
        if (! collect($log)->contains('stage', $stage)) {
            $log[] = ['stage' => $stage, 'at' => now()->toIso8601String()];
        }
        $this->forceFill(['stage' => $stage, 'stage_log' => $log, 'progress' => $progress])->save();
    }

    /** Job history excludes purged records (AM-017). */
    public function scopeInHistory($q)
    {
        return $q->whereNull('purged_at');
    }

    public function dependsOn(): BelongsTo
    {
        return $this->belongsTo(self::class, 'depends_on_id');
    }

    /** Coins are settled or released exactly once (conditional update on coin_state). */
    public function settleCoins(): void
    {
        if ($this->coin_state === 'reserved' && self::whereKey($this->id)->where('coin_state', 'reserved')->update(['coin_state' => 'settled'])) {
            $this->coin_state = 'settled';
        }
    }

    public function releaseCoins(): void
    {
        if ($this->coin_state !== 'reserved' || ! self::whereKey($this->id)->where('coin_state', 'reserved')->update(['coin_state' => 'released'])) {
            return;
        }
        $this->coin_state = 'released';
        if ($this->user && ($split = $this->params['coin_split'] ?? null)) {
            \App\Services\CoinWallet::release($this->user, $split, 'Released: '.$this->display_id.' did not complete', $this->project);
        }
    }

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
