<?php

namespace App\Models;

use App\Support\PresetArt;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LibraryPreset extends Model
{
    // [key => [icon, label]] in the prototype's order.
    public const CATEGORIES = [
        'camera' => ['◎', 'Camera & movement'],
        'visual' => ['▧', 'Visual style & lighting'],
        'character' => ['♙', 'Character & appearance'],
        'environment' => ['◇', 'Environment & props'],
        'action' => ['▷', 'Action & performance'],
        'voice' => ['♫', 'Emotion, voice & delivery'],
        'audio' => ['♬', 'Sound & music'],
        'continuity' => ['⇄', 'Continuity & transitions'],
        'editorial' => ['✂', 'Editorial & finishing'],
        'story' => ['▤', 'Story, dialogue & text'],
        'labels' => ['#', 'Names, tags & labels'],
        'character_voice' => ['♪', 'Character voice presets'], // V1.40.1 I12
    ];

    protected $fillable = ['user_id', 'category', 'field', 'field_label', 'name', 'value', 'tags', 'svg', 'meta', 'media', 'is_public', 'position'];

    protected $casts = ['tags' => 'array', 'meta' => 'array', 'media' => 'array', 'is_public' => 'boolean'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isStandard(): bool
    {
        return $this->user_id === null;
    }

    /** Standard presets, plus the user's own and published custom ones. */
    public function scopeVisibleTo(Builder $q, ?int $userId): Builder
    {
        return $q->where(fn ($w) => $w->whereNull('user_id')->orWhere('user_id', $userId)->orWhere('is_public', true));
    }

    public function art(): string
    {
        return $this->svg ?: PresetArt::svg($this->category, $this->name);
    }

    public function mediaUrl(string $kind): ?string
    {
        return ! empty($this->media[$kind]) ? route('presets.media', [$this, $kind]).'?v='.$this->updated_at?->timestamp : null;
    }

    /** Card picture: the preset's own reference image if it has one, else the schematic art. */
    public function visual(): string
    {
        $img = $this->mediaUrl('image');

        return $img ? '<img src="'.e($img).'" alt="'.e($this->name).' visual reference">' : $this->art();
    }

    public function deleteMedia(?string $kind = null): void
    {
        foreach ($this->media ?? [] as $k => $path) {
            if ($kind === null || $k === $kind) {
                \Illuminate\Support\Facades\Storage::disk('local')->delete($path);
            }
        }
    }
}
