<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** One character's own audio/voice track in a shot (independent of the other characters). */
class ShotAudioTrack extends Model
{
    protected $fillable = ['project_id', 'shot_id', 'character_id', 'character_name', 'text', 'voice', 'asset_id', 'offset_seconds', 'volume', 'position'];

    protected $casts = ['voice' => 'array', 'offset_seconds' => 'float', 'volume' => 'integer'];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function shot(): BelongsTo
    {
        return $this->belongsTo(Shot::class);
    }

    public function character(): BelongsTo
    {
        return $this->belongsTo(Character::class);
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function generations(): MorphMany
    {
        return $this->morphMany(AiGeneration::class, 'subject')->latest('id');
    }

    /** Track voice, falling back to the character's default voice. */
    public function effectiveVoice(): ?array
    {
        return $this->voice ?: $this->character?->voice;
    }
}
