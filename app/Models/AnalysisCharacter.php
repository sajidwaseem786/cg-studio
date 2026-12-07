<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AnalysisCharacter extends Model
{
    protected $fillable = ['screenplay_analysis_id', 'name', 'description', 'first_scene', 'scene_count', 'dialogue_lines', 'included'];

    protected $casts = ['included' => 'boolean'];

    public function analysis(): BelongsTo
    {
        return $this->belongsTo(ScreenplayAnalysis::class, 'screenplay_analysis_id');
    }
}
