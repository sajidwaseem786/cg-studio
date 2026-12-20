<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** V1.41.2 AM-029 / §07: one preset (or manual override) applied at a level; values are property => value. */
class PresetAssignment extends Model
{
    protected $fillable = ['project_id', 'user_id', 'level', 'scope_key', 'library_preset_id', 'preset_version', 'values', 'locked', 'created_by'];

    protected $casts = ['values' => 'array', 'locked' => 'boolean'];

    public function preset(): BelongsTo
    {
        return $this->belongsTo(LibraryPreset::class, 'library_preset_id');
    }

    /** Canonical id + version, never the display name. */
    public function source(): string
    {
        return $this->library_preset_id ? "preset:{$this->library_preset_id}@v{$this->preset_version}" : "{$this->level}:manual";
    }
}
