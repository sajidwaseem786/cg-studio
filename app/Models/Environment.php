<?php

namespace App\Models;

use App\Support\DisplayCodes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** V1.41.2 AM-022: a project location with its settings, approved master reference and generated / uploaded views. */
class Environment extends Model
{
    protected $fillable = ['project_id', 'analysis_location_id', 'display_code', 'name', 'description', 'settings', 'origin',
        'view_selection', 'selected_views', 'master_asset_id', 'is_location_preset'];

    protected $casts = ['settings' => 'array', 'origin' => 'array', 'selected_views' => 'array', 'is_location_preset' => 'boolean'];

    protected static function booted(): void
    {
        static::creating(fn (self $e) => DisplayCodes::assign($e, 'ENV'));
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function master(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'master_asset_id');
    }

    public function views(): HasMany
    {
        return $this->hasMany(EnvironmentView::class);
    }

    public function label(): string
    {
        return DisplayCodes::label($this->display_code, $this->name);
    }

    public function masterApproved(): bool
    {
        return (bool) $this->master?->approved_version_id;
    }
}
