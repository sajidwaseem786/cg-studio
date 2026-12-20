<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Character extends Model
{
    public const ROLES = [
        'lead' => 'Lead',
        'supporting' => 'Supporting',
        'minor' => 'Minor',
        'background' => 'Background / extra',
    ];

    public const STATUSES = [
        'draft' => 'Draft',
        'under_review' => 'Under Review',
        'approved' => 'Approved',
    ];

    protected $fillable = [
        'project_id', 'analysis_character_id', 'folder_id', 'name', 'role', 'age_range', 'description', 'personality',
        'appearance', 'continuity_notes', 'status', 'approved_at', 'approved_by', 'position', 'voice', 'default_voice_preset_id',
        'display_code', 'origin', // V1.41.2 AM-028 / AM-030
    ];

    protected $casts = ['approved_at' => 'datetime', 'voice' => 'array', 'origin' => 'array'];

    protected static function booted(): void
    {
        static::creating(fn (self $c) => \App\Support\DisplayCodes::assign($c, 'CHR')); // AM-028
    }

    public function label(): string
    {
        return \App\Support\DisplayCodes::label($this->display_code, $this->name);
    }

    public function lookAssignments(): HasMany
    {
        return $this->hasMany(LookAssignment::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function folder(): BelongsTo
    {
        return $this->belongsTo(ProjectFolder::class, 'folder_id');
    }

    public function analysisCharacter(): BelongsTo
    {
        return $this->belongsTo(AnalysisCharacter::class);
    }

    public function looks(): HasMany
    {
        return $this->hasMany(CharacterLook::class)->orderByDesc('is_default')->orderBy('position')->orderBy('id');
    }

    public function references(): HasMany
    {
        return $this->hasMany(CharacterReference::class)->orderByDesc('is_primary')->orderBy('id');
    }

    public function generations(): MorphMany
    {
        return $this->morphMany(AiGeneration::class, 'subject')->latest('id');
    }

    public function defaultLook(): ?CharacterLook
    {
        return $this->looks->firstWhere('is_default', true) ?? $this->looks->first();
    }

    /** Main identity image (primary reference of the default look, else any primary). */
    public function primaryReference(): ?CharacterReference
    {
        $refs = $this->relationLoaded('references') ? $this->references : $this->references()->with('asset.currentVersion')->get();
        $default = $this->defaultLook();

        return $refs->first(fn ($r) => $r->is_primary && $default && $r->character_look_id === $default->id)
            ?? $refs->firstWhere('is_primary', true) ?? $refs->first();
    }

    /**
     * Approved reference images for later modules (storyboards, shots, generation):
     * references of approved looks whose asset is approved.
     */
    public function approvedReferences()
    {
        return $this->references()->with(['asset.currentVersion', 'look'])
            ->whereHas('asset', fn ($q) => $q->where('status', 'approved'))
            ->where(fn ($q) => $q->whereNull('character_look_id')->orWhereHas('look', fn ($l) => $l->where('status', 'approved')))
            ->get();
    }

    /** Scenes from the approved screenplay breakdown in which this character appears. */
    public function scenes()
    {
        $analysis = $this->project->approvedAnalysis;

        return $analysis ? $analysis->scenes()->get()->filter(fn ($s) => in_array(mb_strtoupper($this->name), $s->characters ?? [], true))->values() : collect();
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }
}
