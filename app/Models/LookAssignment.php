<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LookAssignment extends Model
{
    protected $fillable = ['character_id', 'character_look_id', 'scope', 'scope_key', 'assigned_by'];

    public function look(): BelongsTo
    {
        return $this->belongsTo(CharacterLook::class, 'character_look_id');
    }
}
