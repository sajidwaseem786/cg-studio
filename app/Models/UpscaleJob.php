<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One upscaling request at a scope (beat, sequence, scene or movie). Its items are processed independently. */
class UpscaleJob extends Model
{
    public const SCOPES = [
        'beat' => ['Beat', 'A run of consecutive shots inside one scene (one shot or a few).'],
        'sequence' => ['Sequence', 'Every shot of one storyboard sequence (and its bridge shots).'],
        'scene' => ['Scene', 'Every shot of one scene.'],
        'movie' => ['Movie', 'The whole film: every shot and bridge shot, in edit order.'],
    ];

    public const STATUSES = [
        'queued' => 'Queued', 'running' => 'Running', 'paused' => 'Paused', 'completed' => 'Completed',
        'completed_with_errors' => 'Finished with errors', 'cancelled' => 'Cancelled',
    ];

    protected $fillable = [
        'project_id', 'user_id', 'scope', 'scope_ref', 'scope_label', 'model', 'settings', 'status', 'items_total', 'items_done',
        'items_failed', 'items_skipped', 'seconds_total', 'estimated_cost', 'error', 'started_at', 'paused_at', 'heartbeat_at', 'finished_at',
    ];

    protected $casts = [
        'scope_ref' => 'array', 'settings' => 'array', 'seconds_total' => 'float', 'estimated_cost' => 'float',
        'started_at' => 'datetime', 'paused_at' => 'datetime', 'heartbeat_at' => 'datetime', 'finished_at' => 'datetime',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(UpscaleItem::class)->orderBy('position');
    }

    public function isActive(): bool
    {
        return in_array($this->status, ['queued', 'running'], true);
    }

    public function isFinished(): bool
    {
        return in_array($this->status, ['completed', 'completed_with_errors', 'cancelled'], true);
    }

    /** Items that still count towards the work (skipped clips are listed but not processed). */
    public function workTotal(): int
    {
        return max(0, $this->items_total - $this->items_skipped);
    }

    public function percent(): int
    {
        $total = $this->workTotal();

        return $total ? (int) floor(($this->items_done + $this->items_failed) * 100 / $total) : 100;
    }

    public function scopeName(): string
    {
        return self::SCOPES[$this->scope][0] ?? $this->scope;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }
}
