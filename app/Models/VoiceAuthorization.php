<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Speaker consent for a voice clone. Confidential: never exposed through presets or public pages. */
class VoiceAuthorization extends Model
{
    public const RELATIONSHIPS = ['self' => 'I am the speaker', 'performer' => 'Performer with written consent', 'estate' => 'Legal representative / estate'];

    protected $guarded = ['id'];

    protected $casts = ['project_usage' => 'boolean', 'commercial_usage' => 'boolean', 'cross_project_usage' => 'boolean', 'sharing_permission' => 'boolean',
        'expires_at' => 'date', 'revoked_at' => 'datetime', 'history' => 'array'];

    public function profile(): BelongsTo
    {
        return $this->belongsTo(VoiceProfile::class, 'voice_profile_id');
    }

    public function state(): string
    {
        return match (true) {
            $this->revoked_at !== null => 'revoked',
            $this->expires_at !== null && $this->expires_at->endOfDay()->isPast() => 'expired',
            default => 'active',
        };
    }

    public function audit(string $event, ?User $by = null, string $detail = ''): void
    {
        $h = $this->history ?? [];
        $h[] = ['at' => now()->toIso8601String(), 'event' => $event, 'by' => $by?->id, 'detail' => $detail];
        $this->history = $h;
        $this->save();
    }
}
