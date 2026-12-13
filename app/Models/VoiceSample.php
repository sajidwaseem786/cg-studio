<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One recording collected for a voice profile. The original asset is never modified. */
class VoiceSample extends Model
{
    public const STATUSES = ['ready' => 'Ready', 'needs_improvement' => 'Needs Improvement', 'rejected' => 'Rejected'];

    protected $guarded = ['id'];

    protected $casts = ['metrics' => 'array', 'checks' => 'array', 'issues' => 'array', 'duration' => 'float'];

    public function profile(): BelongsTo
    {
        return $this->belongsTo(VoiceProfile::class, 'voice_profile_id');
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function processed(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'processed_asset_id');
    }
}
