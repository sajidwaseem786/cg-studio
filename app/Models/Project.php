<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Project extends Model
{
    use SoftDeletes;

    public const TYPES = [
        'short_film' => 'Short film',
        'feature_film' => 'Feature film',
        'series_episode' => 'Series episode',
        'documentary' => 'Documentary',
    ];

    public const LANGUAGES = [
        'en' => 'English',
        'fr' => 'Français',
        'ht' => 'Kreyòl ayisyen',
        'es' => 'Español',
    ];

    public const VISIBILITIES = [
        'private' => 'Private',
        'invite_only' => 'Invite-only (future)',
    ];

    public const ASPECT_RATIOS = ['16:9', '2.39:1', '9:16'];
    public const FRAME_RATES = [24, 25, 30];
    public const STATUSES = ['draft', 'active', 'archived'];

    public const STAGES = [
        'story' => 'Story / Synopsis',
        'script' => 'Script',
        'breakdown' => 'Breakdown',
        'storyboard' => 'Storyboard / Animatic',
        'shot_planning' => 'Shot Planning',
        'assets' => 'Requirements / Assets',
    ];

    protected $fillable = [
        'title',
        'type',
        'duration_minutes',
        'primary_language',
        'aspect_ratio',
        'frame_rate',
        'genre_preset_id',
        'target_audience_preset_id',
        'brief_preset_id',
        'visual_approach_preset_id',
        'target_budget_coins',
        'target_delivery_date',
        'visibility',
        'status',
    ];

    protected $casts = [
        'target_delivery_date' => 'date:Y-m-d',
        'duration_minutes' => 'integer',
        'frame_rate' => 'integer',
        'target_budget_coins' => 'integer',
    ];

    protected static function booted(): void
    {
        static::created(function (Project $project) {
            $project->stages()->createMany(
                collect(array_keys(self::STAGES))->map(fn($s) => ['stage' => $s])->all()
            );
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function stages(): HasMany
    {
        return $this->hasMany(ProductionStage::class);
    }

    public function genre(): BelongsTo
    {
        return $this->belongsTo(Preset::class, 'genre_preset_id');
    }

    public function targetAudience(): BelongsTo
    {
        return $this->belongsTo(Preset::class, 'target_audience_preset_id');
    }

    public function brief(): BelongsTo
    {
        return $this->belongsTo(Preset::class, 'brief_preset_id');
    }

    public function visualApproach(): BelongsTo
    {
        return $this->belongsTo(Preset::class, 'visual_approach_preset_id');
    }

    public function progressPercent(): int
    {
        $total = $this->stages->count();

        return $total ? (int) round($this->stages->where('status', 'approved')->count() / $total * 100) : 0;
    }

    public function nextAction(): ?string
    {
        $pending = $this->stages->firstWhere('status', 'pending');

        return $pending ? 'Approve ' . strtolower(self::STAGES[$pending->stage]) : null;
    }
}