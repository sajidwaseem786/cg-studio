<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A DaVinci Resolve handoff package (ZIP): FCPXML timeline, media, cue sheets, README. No transitions. */
class ResolveExport extends Model
{
    public const STATUSES = ['queued' => 'Queued', 'building' => 'Building', 'ready' => 'Ready', 'failed' => 'Failed'];

    protected $fillable = [
        'target',
        'project_id', 'user_id', 'scope', 'scope_ref', 'scope_label', 'settings', 'status', 'progress', 'clips_total',
        'missing_count', 'file_path', 'file_size', 'report', 'error', 'finished_at',
    ];

    protected $casts = ['scope_ref' => 'array', 'settings' => 'array', 'report' => 'array', 'finished_at' => 'datetime'];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function fileName(): string
    {
        return sprintf('P%03d_%s_%s_%d.zip', $this->project_id, $this->target === 'invideo' ? 'InVideo' : 'Resolve', ucfirst($this->scope), $this->id);
    }
}
