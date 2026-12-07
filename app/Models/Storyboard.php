<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Storyboard extends Model
{
    protected $fillable = ['project_id', 'screenplay_analysis_id', 'name', 'description', 'scene_numbers', 'status', 'approved_at', 'approved_by', 'position'];

    protected $casts = ['scene_numbers' => 'array', 'approved_at' => 'datetime'];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function analysis(): BelongsTo
    {
        return $this->belongsTo(ScreenplayAnalysis::class, 'screenplay_analysis_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function panels(): HasMany
    {
        return $this->hasMany(StoryboardPanel::class)->orderBy('position')->orderBy('id');
    }

    public function shots(): HasMany
    {
        return $this->hasMany(Shot::class)->orderBy('position')->orderBy('id');
    }

    /** True when the breakdown it was built from is no longer the approved one. */
    public function isOutdated(): bool
    {
        return $this->screenplay_analysis_id && $this->project->approvedAnalysis?->id !== $this->screenplay_analysis_id;
    }
}
