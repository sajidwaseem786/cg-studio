<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ScreenplayAnalysis extends Model
{
    public const STATUSES = [
        'queued' => 'Queued',
        'processing' => 'Analysing',
        'ready' => 'Ready for review',
        'failed' => 'Failed',
        'approved' => 'Approved',
        'superseded' => 'Superseded',
    ];

    protected $fillable = [
        'project_id', 'asset_id', 'asset_version_id', 'user_id', 'method', 'settings', 'status', 'progress', 'progress_label',
        'error', 'title', 'script_text', 'stats', 'started_at', 'finished_at', 'approved_at', 'approved_by', 'breakdown_asset_id', 'report_asset_id',
    ];

    protected $casts = [
        'settings' => 'array', 'stats' => 'array', 'started_at' => 'datetime', 'finished_at' => 'datetime', 'approved_at' => 'datetime',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(AssetVersion::class, 'asset_version_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function breakdownAsset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'breakdown_asset_id');
    }

    public function reportAsset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'report_asset_id');
    }

    public function scenes(): HasMany
    {
        return $this->hasMany(AnalysisScene::class)->orderBy('position');
    }

    public function characters(): HasMany
    {
        return $this->hasMany(AnalysisCharacter::class)->orderByDesc('dialogue_lines')->orderBy('name');
    }

    public function locations(): HasMany
    {
        return $this->hasMany(AnalysisLocation::class)->orderBy('name');
    }

    public function props(): HasMany
    {
        return $this->hasMany(AnalysisProp::class)->orderBy('name');
    }

    public function continuityNotes(): HasMany
    {
        return $this->hasMany(AnalysisContinuityNote::class)->orderBy('analysis_scene_id')->orderBy('id');
    }

    public function isEditable(): bool
    {
        return $this->status === 'ready';
    }

    public function isRunning(): bool
    {
        return in_array($this->status, ['queued', 'processing'], true);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }
}
