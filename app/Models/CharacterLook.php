<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CharacterLook extends Model
{
    protected $fillable = ['character_id', 'name', 'description', 'wardrobe', 'hair', 'facial_hair', 'makeup', 'accessories', 'conditions', 'scenes', 'is_default', 'status', 'approved_at', 'position'];

    protected $casts = ['scenes' => 'array', 'is_default' => 'boolean', 'approved_at' => 'datetime'];

    public function character(): BelongsTo
    {
        return $this->belongsTo(Character::class);
    }

    public function references(): HasMany
    {
        return $this->hasMany(CharacterReference::class)->orderByDesc('is_primary')->orderBy('id');
    }

    /** Key image of this look. The default look falls back to identity images not tied to a look. */
    public function primaryReference(): ?CharacterReference
    {
        $own = $this->references->firstWhere('is_primary', true) ?? $this->references->first();
        if ($own || ! $this->is_default) {
            return $own;
        }
        $identity = $this->character->references()->with('asset.currentVersion')->whereNull('character_look_id')->get();

        return $identity->firstWhere('is_primary', true) ?? $identity->first();
    }
}
