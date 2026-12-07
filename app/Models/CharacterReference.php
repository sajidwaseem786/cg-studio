<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CharacterReference extends Model
{
    /** Reference roles with short guidance shown as tips. */
    public const ROLES = [
        'portrait_front' => ['Front portrait', 'Head and shoulders, looking at camera, neutral expression. The main identity image.'],
        'three_quarter' => ['Three-quarter view', 'Face turned about 45°. Helps AI keep the face consistent from other angles.'],
        'profile_left' => ['Left profile', 'Side view facing left. Shows nose, jaw and hairline shape.'],
        'profile_right' => ['Right profile', 'Side view facing right.'],
        'full_body' => ['Full body', 'Head to toe, standing. Shows height, build and full costume.'],
        'back' => ['Back view', 'From behind: hair length, costume back details.'],
        'expression' => ['Expression sheet', 'Several emotions of the same face (happy, sad, angry…).'],
        'wardrobe' => ['Wardrobe', 'The costume itself: coat, shoes, colours and materials.'],
        'hair' => ['Hair', 'Hairstyle and colour reference.'],
        'makeup' => ['Makeup / FX', 'Makeup, scars, tattoos, injuries.'],
        'accessories' => ['Accessories / props', 'Glasses, jewellery, bags or personal props.'],
        'user_photo' => ['Photo of a real person', 'A photo of an actor or yourself as a likeness reference. Permission required.'],
        'other' => ['Other reference', 'Mood, inspiration or any other reference.'],
    ];

    protected $fillable = ['character_id', 'character_look_id', 'asset_id', 'role', 'is_primary', 'source', 'consent_confirmed_at', 'consent_by', 'notes'];

    protected $casts = ['is_primary' => 'boolean', 'consent_confirmed_at' => 'datetime'];

    public function character(): BelongsTo
    {
        return $this->belongsTo(Character::class);
    }

    public function look(): BelongsTo
    {
        return $this->belongsTo(CharacterLook::class, 'character_look_id');
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function roleLabel(): string
    {
        return self::ROLES[$this->role][0] ?? $this->role;
    }
}
