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

    protected $fillable = ['user_id', 'category', 'field', 'field_label', 'name', 'value', 'version', 'tags', 'svg', 'meta', 'media', 'is_public', 'position'];

    /** Admin Panel moderation states (PR-10): sharing a custom preset submits it; only "public" is visible to others. */
    public const MODERATION = ['private' => 'Private', 'pending' => 'Pending review', 'public' => 'Public', 'rejected' => 'Rejected', 'flagged' => 'Flagged'];

    protected static function booted(): void
    {
        static::creating(fn (self $p) => $p->version ??= 1);
        static::saving(function (self $p) {
            // V1.41.2 AM-024: canonical id (preset:{id}) + version; any content change is a new version.
            if ($p->exists && $p->isDirty(['name', 'value', 'svg', 'media', 'meta']) && ! $p->isDirty('version')) {
                $p->version = (int) $p->getOriginal('version') + 1;
            }
            if ($p->user_id === null || $p->isDirty('moderation_status')) {
                return; // standard presets and moderator decisions
            }
            if (! $p->isDirty('is_public')) {
                // An approved public preset whose content changes goes back to moderation.
                if ($p->exists && $p->is_public && $p->isDirty(['name', 'value', 'svg', 'media']) && $p->moderation_status === 'public') {
                    $p->moderation_status = 'pending';
                }

                return;
            }
            if ($p->is_public && ! \App\Support\Admin\Platform::get('public_sharing')) {
                if ($p->exists) {
                    throw new \RuntimeException('Public preset sharing is currently closed by the platform administrator.');
                }
                $p->is_public = false; // new preset: kept private while sharing is closed
            }
            // A filmmaker can never approve their own submission.
            $p->moderation_status = $p->is_public ? 'pending' : 'private';
        });
    }

    /** What the owner sees about sharing. */
    public function sharingLabel(): string
    {
        return match ($this->moderation_status) {
            'pending' => 'Submitted · pending moderation',
            'public' => 'Shared with all studio users',
            'rejected' => 'Not approved for sharing',
            'flagged' => 'Flagged · under review',
            default => 'Private · only you',
        };
    }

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
        return $q->where(fn ($w) => $w->whereNull('user_id')->orWhere('user_id', $userId)
            ->orWhere(fn ($pub) => $pub->where('is_public', true)->where('moderation_status', 'public')));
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
