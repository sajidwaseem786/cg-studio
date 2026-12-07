<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AnalysisContinuityNote extends Model
{
    public const CATEGORIES = [
        'wardrobe' => 'Wardrobe / look',
        'prop' => 'Prop',
        'character' => 'Character',
        'time' => 'Time / lighting',
        'general' => 'General',
    ];

    protected $fillable = ['screenplay_analysis_id', 'analysis_scene_id', 'category', 'subject', 'note', 'source'];

    public function analysis(): BelongsTo
    {
        return $this->belongsTo(ScreenplayAnalysis::class, 'screenplay_analysis_id');
    }

    public function scene(): BelongsTo
    {
        return $this->belongsTo(AnalysisScene::class, 'analysis_scene_id');
    }
}
