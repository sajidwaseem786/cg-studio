<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** A review note or decision on a shot / bridge take, optionally pinned to a time code in the take. */
class ReviewComment extends Model
{
    public const KINDS = [
        'comment' => 'Comment', 'changes' => 'Changes requested', 'approved' => 'Approved',
        'rejected' => 'Rejected', 'regenerate' => 'Regenerate requested',
    ];

    protected $fillable = ['project_id', 'user_id', 'subject_type', 'subject_id', 'asset_id', 'asset_version_id', 'timecode_seconds', 'kind', 'body', 'resolved_at'];

    protected $casts = ['timecode_seconds' => 'float', 'resolved_at' => 'datetime'];

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(AssetVersion::class, 'asset_version_id');
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? $this->kind;
    }

    public function timecode(): ?string
    {
        if ($this->timecode_seconds === null) {
            return null;
        }
        $s = $this->timecode_seconds;

        return sprintf('%02d:%05.2f', intdiv((int) $s, 60), fmod($s, 60));
    }
}
