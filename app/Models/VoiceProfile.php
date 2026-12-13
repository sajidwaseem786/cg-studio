<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** I12 voice identity being prepared, cloned or trained. */
class VoiceProfile extends Model
{
    public const STATUSES = [
        'draft' => 'Draft', 'ready' => 'Ready', 'queued' => 'Queued', 'preparing' => 'Preparing', 'cloning' => 'Cloning', 'training' => 'Training',
        'processing' => 'Processing', 'ready_for_testing' => 'Ready for Testing', 'failed' => 'Failed', 'cancelled' => 'Cancelled',
        'needs_improvement' => 'Needs Improvement', 'rejected' => 'Rejected', 'approved' => 'Approved',
    ];

    public const STEPS = [1 => 'Create voice identity', 'Select creation method', 'Prepare recording environment', 'Prepare training dialogue',
        'Record or upload samples', 'Validate audio quality', 'Training coverage', 'Configure cloning or training', 'Confirm and start',
        'Test and compare', 'Review and approve', 'Save as voice preset'];

    public const LANGUAGES = ['en' => 'English', 'fr' => 'French', 'es' => 'Spanish', 'ht' => 'Haitian Kreyòl'];

    protected $guarded = ['id'];

    protected $attributes = ['primary_language' => 'en', 'method' => 'instant', 'status' => 'draft', 'step' => 1, 'voice_version' => 0];

    protected $casts = ['secondary_languages' => 'array', 'characteristics' => 'array', 'checklist' => 'array', 'script' => 'array',
        'review' => 'array', 'approved_at' => 'datetime', 'archived_at' => 'datetime'];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function character(): BelongsTo
    {
        return $this->belongsTo(Character::class);
    }

    public function samples(): HasMany
    {
        return $this->hasMany(VoiceSample::class);
    }

    public function authorizations(): HasMany
    {
        return $this->hasMany(VoiceAuthorization::class);
    }

    public function generation(): BelongsTo
    {
        return $this->belongsTo(AiGeneration::class, 'ai_generation_id');
    }

    public function previewAsset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'preview_asset_id');
    }

    public function authorization(): ?VoiceAuthorization
    {
        return $this->authorizations()->latest('id')->first();
    }

    /** Mirror the provider job state onto the profile (failed / cancelled are never reported as success). */
    public function syncStatus(): void
    {
        $g = $this->ai_generation_id ? AiGeneration::find($this->ai_generation_id) : null;
        if (! $g || ! in_array($this->status, ['queued', 'preparing', 'cloning', 'training', 'processing'], true)) {
            return;
        }
        $status = match ($g->status) {
            'failed' => 'failed', 'cancelled' => 'cancelled',
            'submitted', 'running' => $this->method === 'professional' ? 'training' : 'cloning',
            default => $this->status,
        };
        if ($status !== $this->status) {
            $this->update(['status' => $status]);
        }
    }

    public function languages(): array
    {
        return array_values(array_unique(array_merge([$this->primary_language], $this->secondary_languages ?? [])));
    }
}
