<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssetVersion extends Model
{
    protected $fillable = [
        'asset_id', 'version', 'user_id', 'disk', 'path', 'original_filename', 'extension',
        'mime_type', 'size_bytes', 'checksum_sha256', 'note', 'ai_generation_id',
        'width', 'height', 'duration_seconds', 'fps', 'has_audio', 'provenance', // V1.41 AM-006 measured metadata + provenance
    ];

    protected $casts = ['size_bytes' => 'integer', 'version' => 'integer', 'provenance' => 'array', 'width' => 'integer', 'height' => 'integer',
        'duration_seconds' => 'float', 'fps' => 'float', 'has_audio' => 'boolean'];

    public function generation(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(AiGeneration::class, 'ai_generation_id');
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Auto-generated filename, e.g. P001_IMG_SC01_SH03_harbour-arrival_v002.png */
    public function generatedFilename(): string
    {
        return sprintf('%s_v%03d.%s', $this->asset->base_name, $this->version, $this->extension);
    }
}
