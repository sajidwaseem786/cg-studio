<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** V1.43 owner decision 1: a sound / SFX cue, music direction or blocking note saved in its production module. */
class ProductionCue extends Model
{
    public const DEPARTMENTS = ['sound' => 'Sound & SFX', 'music' => 'Music', 'blocking' => 'Blocking & Camera Rehearsal'];

    public const KINDS = ['sfx' => 'Sound effect', 'ambience' => 'Ambience', 'foley' => 'Foley'];

    protected $fillable = ['project_id', 'department', 'kind', 'natural_key', 'scene_number', 'analysis_scene_id', 'shot_id', 'character_id',
        'text', 'rehearsal', 'source_version_id', 'prepared_import_id', 'origin', 'status'];

    protected $casts = ['origin' => 'array'];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function scene(): BelongsTo
    {
        return $this->belongsTo(AnalysisScene::class, 'analysis_scene_id');
    }

    public function shot(): BelongsTo
    {
        return $this->belongsTo(Shot::class);
    }

    public function character(): BelongsTo
    {
        return $this->belongsTo(Character::class);
    }

    /** Cues for one shot: linked to it, or to its scene without a shot. */
    public static function forShot(Shot $shot, ?string $department = null)
    {
        return self::where('project_id', $shot->project_id)
            ->when($department, fn ($q) => $q->where('department', $department))
            ->where(fn ($q) => $q->where('shot_id', $shot->id)->orWhere(fn ($w) => $w->whereNull('shot_id')->where('scene_number', $shot->scene_number)))
            ->orderBy('department')->orderBy('id')->get();
    }
}
