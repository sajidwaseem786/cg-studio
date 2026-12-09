<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * A production shot (Module 5). Framing / angle / movement share the storyboard
 * vocabulary so a shot created from a panel keeps the same meaning.
 */
class Shot extends Model
{
    public const STATUSES = ['draft' => 'Draft', 'under_review' => 'Under Review', 'approved' => 'Approved', 'rejected' => 'Rejected'];

    public const LENSES = [14, 18, 24, 28, 35, 40, 50, 65, 85, 100, 135];

    /** What the shot is for — quick picks; free text is allowed too. */
    public const PURPOSES = [
        'Establish the location', 'Introduce a character', 'Show the action', 'Dialogue coverage', 'Reaction',
        'Reveal a detail', 'Point of view', 'Transition into the next scene', 'Build tension', 'Emotional beat',
    ];

    public const FRAMES = ['start' => 'Start frame', 'end' => 'End frame'];

    /** Typical lens and camera distance for each shot size (starting values only). */
    public const FRAMING_DEFAULTS = [
        'ews' => [18, 14.0], 'ws' => [24, 7.0], 'ms' => [35, 3.2], 'mcu' => [50, 2.2], 'cu' => [85, 1.6],
        'ecu' => [100, 0.6], 'ots' => [50, 2.4], 'pov' => [35, 2.5], 'two' => [35, 3.6], 'insert' => [100, 0.5],
    ];

    protected $fillable = [
        'project_id', 'storyboard_id', 'storyboard_panel_id', 'analysis_scene_id', 'scene_number', 'shot_number', 'position',
        'purpose', 'subject', 'framing', 'angle', 'lens_mm', 'movement', 'duration_seconds', 'action', 'dialogue', 'characters',
        'location', 'time_of_day', 'director_notes', 'start_frame_asset_id', 'end_frame_asset_id',
        'camera_path', 'lighting', 'exposure', 'calibration', 'status', 'approved_at', 'video_asset_id', 'master_asset_id', 'previz_motion_id',
    ];

    protected $casts = [
        'characters' => 'array', 'camera_path' => 'array', 'lighting' => 'array', 'exposure' => 'array', 'calibration' => 'array',
        'duration_seconds' => 'float', 'lens_mm' => 'float', 'approved_at' => 'datetime',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function storyboard(): BelongsTo
    {
        return $this->belongsTo(Storyboard::class);
    }

    public function panel(): BelongsTo
    {
        return $this->belongsTo(StoryboardPanel::class, 'storyboard_panel_id');
    }

    public function scene(): BelongsTo
    {
        return $this->belongsTo(AnalysisScene::class, 'analysis_scene_id');
    }

    /** Approved 3D World & Action Previz motion reference linked to this shot. */
    public function previzMotion(): BelongsTo
    {
        return $this->belongsTo(PrevizMotion::class, 'previz_motion_id');
    }

    public function startFrame(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'start_frame_asset_id');
    }

    public function endFrame(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'end_frame_asset_id');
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

    public function audioTracks(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ShotAudioTrack::class)->orderBy('position')->orderBy('id');
    }

    public function performances(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(PerformanceCapture::class)->latest('id');
    }

    /** Ready for video generation: approved shot with both frames approved. */
    public function readyForVideo(): bool
    {
        return $this->status === 'approved' && $this->framesApproved();
    }

    public function generations(): MorphMany
    {
        return $this->morphMany(AiGeneration::class, 'subject')->latest('id');
    }

    public function frame(string $which): ?Asset
    {
        return $which === 'end' ? $this->endFrame : $this->startFrame;
    }

    public function sceneCode(): string
    {
        return 'SC'.StoryboardPanel::pad((string) $this->scene_number);
    }

    public function shotCode(): string
    {
        return 'SH'.StoryboardPanel::pad((string) $this->shot_number);
    }

    public function code(): string
    {
        return $this->sceneCode().' / '.$this->shotCode();
    }

    public function framingLabel(): string
    {
        return StoryboardPanel::FRAMINGS[$this->framing][0] ?? $this->framing;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    /** Both frames exist and are approved — required before the shot can be approved. */
    public function framesApproved(): bool
    {
        return $this->startFrame?->status === 'approved' && $this->endFrame?->status === 'approved';
    }

    /** Short readable summary of the cinematography, used in lists and future generation prompts. */
    public function cameraSummary(): string
    {
        return collect([
            StoryboardPanel::FRAMINGS[$this->framing][1] ?? null,
            $this->lens_mm ? rtrim(rtrim(number_format($this->lens_mm, 1), '0'), '.').'mm' : null,
            StoryboardPanel::ANGLES[$this->angle] ?? null,
            StoryboardPanel::MOVEMENTS[$this->movement] ?? null,
        ])->filter()->implode(' · ');
    }
}
