<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AnalysisLocation extends Model
{
    protected $fillable = ['screenplay_analysis_id', 'name', 'setting', 'times', 'scene_count'];

    protected $casts = ['times' => 'array'];

    public function analysis(): BelongsTo
    {
        return $this->belongsTo(ScreenplayAnalysis::class, 'screenplay_analysis_id');
    }
}
