<?php

namespace App\Models;

use App\Support\DisplayCodes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** V1.41.2 AM-028 / AM-030: a production prop (PRP-001 …) prepopulated from the approved screenplay. */
class Prop extends Model
{
    protected $fillable = ['project_id', 'analysis_prop_id', 'display_code', 'name', 'description', 'character_id', 'scenes', 'origin'];

    protected $casts = ['scenes' => 'array', 'origin' => 'array'];

    protected static function booted(): void
    {
        static::creating(fn (self $p) => DisplayCodes::assign($p, 'PRP'));
    }

    public function character(): BelongsTo
    {
        return $this->belongsTo(Character::class);
    }

    public function label(): string
    {
        return DisplayCodes::label($this->display_code, $this->name);
    }
}
