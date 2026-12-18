<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Asset extends Model
{
    public const STATUSES = [
        'draft' => 'Draft',
        'processing' => 'Processing',
        'under_review' => 'Under Review',
        'approved' => 'Approved',
        'rejected' => 'Rejected',
    ];

    /** Allowed manual status changes. "processing" is set by background jobs only. */
    public const TRANSITIONS = [
        'draft' => ['under_review'],
        'processing' => [],
        'under_review' => ['approved', 'rejected', 'draft'],
        'approved' => ['under_review'],
        'rejected' => ['draft', 'under_review'],
    ];

    public const CONTEXTS = [
        'reference' => 'General reference',
        'screenplay' => 'Screenplay / script',
        'character' => 'Character reference',
        'storyboard' => 'Storyboard panel',
        'scene' => 'Scene',
        'shot' => 'Shot',
        'start_frame' => 'Start frame',
        'end_frame' => 'End frame',
        'generated_video' => 'Generated video',
        'audio' => 'Audio / voice',
        'final' => 'Final output',
    ];

    public const RELATIONS = [
        'references' => 'Uses as reference',
        'storyboard_for' => 'Is storyboard for',
        'start_frame_of' => 'Is start frame of',
        'end_frame_of' => 'Is end frame of',
        'generated_from' => 'Was generated from',
        'audio_for' => 'Is audio for',
        'related' => 'Related to',
    ];

    protected $fillable = [
        'project_id', 'folder_id', 'user_id', 'type', 'title', 'base_name', 'original_filename', 'status',
        'description', 'tags', 'context', 'script_ref', 'character_ref', 'scene_ref', 'shot_ref',
        'current_version_id', 'approved_version_id', 'status_changed_at',
        'rating', 'display_name', 'origin', // V1.41 AM-006 / AM-012 / AM-007
    ];

    protected $casts = ['tags' => 'array', 'status_changed_at' => 'datetime', 'origin' => 'array', 'rating' => 'integer'];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function folder(): BelongsTo
    {
        return $this->belongsTo(ProjectFolder::class, 'folder_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function versions(): HasMany
    {
        return $this->hasMany(AssetVersion::class)->orderByDesc('version');
    }

    public function currentVersion(): BelongsTo
    {
        return $this->belongsTo(AssetVersion::class, 'current_version_id');
    }

    public function approvedVersion(): BelongsTo
    {
        return $this->belongsTo(AssetVersion::class, 'approved_version_id');
    }

    public function outgoingLinks(): HasMany
    {
        return $this->hasMany(AssetLink::class, 'asset_id');
    }

    public function incomingLinks(): HasMany
    {
        return $this->hasMany(AssetLink::class, 'linked_asset_id');
    }

    public function scopeSearch(Builder $q, string $term): Builder
    {
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';

        return $q->where(fn ($q) => $q->where('title', 'like', $like)
            ->orWhere('base_name', 'like', $like)
            ->orWhere('original_filename', 'like', $like)
            ->orWhere('tags', 'like', $like)
            ->orWhere('character_ref', 'like', $like)
            ->orWhere('scene_ref', 'like', $like)
            ->orWhere('shot_ref', 'like', $like)
            ->orWhereHas('versions', fn ($v) => $v->where('original_filename', 'like', $like)));
    }

    public function canTransitionTo(string $status): bool
    {
        return in_array($status, self::TRANSITIONS[$this->status] ?? [], true);
    }

    public function typeMeta(string $key)
    {
        return config("cgstudio.asset_types.{$this->type}.{$key}");
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }
}
