<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class StoryboardPanel extends Model
{
    /** Shot sizes with plain-language tips (shown on the panel editor). */
    public const FRAMINGS = [
        'ews' => ['Extreme wide', 'EWS', 'Whole location; people are tiny. Shows where we are.'],
        'ws' => ['Wide', 'WS', 'Full scene and characters head to toe.'],
        'ms' => ['Medium', 'MS', 'Waist up. Good for conversation and gestures.'],
        'mcu' => ['Medium close-up', 'MCU', 'Chest up. Most dialogue is shot like this.'],
        'cu' => ['Close-up', 'CU', 'Face fills the frame. Emotion and reactions.'],
        'ecu' => ['Extreme close-up', 'ECU', 'Eyes, hands or a small detail.'],
        'ots' => ['Over the shoulder', 'OTS', 'Seen past one character’s shoulder toward another.'],
        'pov' => ['Point of view', 'POV', 'What a character sees.'],
        'two' => ['Two-shot', '2S', 'Two characters together in frame.'],
        'insert' => ['Insert', 'INS', 'A close shot of an object, e.g. the letter.'],
    ];

    public const ANGLES = [
        'eye' => 'Eye level', 'high' => 'High angle', 'low' => 'Low angle', 'overhead' => 'Overhead', 'dutch' => 'Dutch (tilted)',
    ];

    public const MOVEMENTS = [
        'static' => 'Static', 'pan' => 'Pan', 'tilt' => 'Tilt', 'dolly_in' => 'Dolly in', 'dolly_out' => 'Dolly out',
        'tracking' => 'Tracking', 'handheld' => 'Handheld', 'crane' => 'Crane', 'zoom' => 'Zoom',
    ];

    public const STATUSES = ['draft' => 'Draft', 'under_review' => 'Under Review', 'approved' => 'Approved', 'rejected' => 'Rejected'];

    protected $fillable = [
        'storyboard_id', 'project_id', 'analysis_scene_id', 'scene_number', 'shot_number', 'position', 'framing', 'angle', 'movement',
        'action', 'dialogue', 'characters', 'location', 'time_of_day', 'notes', 'duration_seconds', 'asset_id', 'status', 'approved_at',
    ];

    protected $casts = ['characters' => 'array', 'duration_seconds' => 'float', 'approved_at' => 'datetime'];

    public function storyboard(): BelongsTo
    {
        return $this->belongsTo(Storyboard::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function scene(): BelongsTo
    {
        return $this->belongsTo(AnalysisScene::class, 'analysis_scene_id');
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function generations(): MorphMany
    {
        return $this->morphMany(AiGeneration::class, 'subject')->latest('id');
    }

    public static function pad(string $n): string
    {
        return ctype_digit($n) ? str_pad($n, 2, '0', STR_PAD_LEFT) : strtoupper($n);
    }

    public function sceneCode(): string
    {
        return 'SC'.self::pad($this->scene_number);
    }

    public function shotCode(): string
    {
        return 'SH'.self::pad($this->shot_number);
    }

    /** e.g. SC01 / SH03 */
    public function code(): string
    {
        return $this->sceneCode().' / '.$this->shotCode();
    }

    public function framingLabel(): string
    {
        return self::FRAMINGS[$this->framing][0] ?? $this->framing;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }
}
