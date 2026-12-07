<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** A title card (opening, chapter or end title). Its animation is an asset; every take is a version. */
class TitleAnimation extends Model
{
    public const PLACEMENTS = [
        'opening' => 'Opening title (before the first shot)',
        'chapter' => 'Chapter card (exported as a separate clip)',
        'end' => 'End title (after the last shot)',
    ];

    /** Look presets: words added to the prompt. */
    public const STYLES = [
        'storybook' => ['Storybook', 'hand-painted storybook lettering, warm watercolour textures, gentle bounce-in animation, soft sunlight'],
        'cinematic' => ['Cinematic', 'elegant serif lettering, slow push-in, subtle light sweep across the letters, dark film background'],
        'playful' => ['Playful 3D', 'chunky rounded 3D letters that pop in one by one with a squash-and-stretch bounce, bright cheerful colours'],
        'minimal' => ['Minimal', 'clean modern sans-serif lettering, smooth fade and slight slide up, plain background, lots of space'],
    ];

    protected $fillable = ['project_id', 'user_id', 'title', 'subtitle', 'placement', 'style', 'duration_seconds', 'notes', 'asset_id', 'position'];

    protected $casts = ['duration_seconds' => 'float'];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function generations(): MorphMany
    {
        return $this->morphMany(AiGeneration::class, 'subject')->latest('id');
    }

    public function placementLabel(): string
    {
        return self::PLACEMENTS[$this->placement] ?? $this->placement;
    }

    public function styleLabel(): string
    {
        return self::STYLES[$this->style][0] ?? $this->style;
    }
}
