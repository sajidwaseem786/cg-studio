<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FrameAnnotation extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['marks' => 'array', 'findings' => 'array', 'correction' => 'array', 'reuse_source' => 'boolean'];

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(AssetVersion::class, 'asset_version_id');
    }

    public function shot(): BelongsTo
    {
        return $this->belongsTo(Shot::class);
    }

    public function hasErase(): bool
    {
        return collect($this->marks)->contains('kind', 'erase');
    }
}
