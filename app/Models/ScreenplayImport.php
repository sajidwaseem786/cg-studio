<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** V1.41.2 AM-025 / AM-027: an imported screenplay; the original text is always kept unchanged. */
class ScreenplayImport extends Model
{
    protected $fillable = ['project_id', 'user_id', 'source_name', 'format', 'detected_format', 'content_hash', 'normalized_hash', 'original_text',
        'parsed', 'version', 'duplicate_of_id', 'screenplay_analysis_id', 'asset_id', 'status', 'removed_at'];

    protected $casts = ['parsed' => 'array', 'removed_at' => 'datetime'];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function analysis(): BelongsTo
    {
        return $this->belongsTo(ScreenplayAnalysis::class, 'screenplay_analysis_id');
    }

    public function duplicateOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'duplicate_of_id');
    }
}
