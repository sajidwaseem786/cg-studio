<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One standalone creation (Quick Creation). Media are versioned assets in the user's hidden Quick workspace. */
class QuickCreation extends Model
{
    public const KINDS = [
        'image' => ['▧', 'Image'], 'video' => ['▷', 'Video'], 'character' => ['♙', 'Character'],
        'environment' => ['◇', 'Environment'], 'performance' => ['◉', 'Voice / Performance'], 'audio' => ['♫', 'Sound / Music'],
    ];

    public const STATUSES = [
        'uploaded' => 'Uploaded', 'generating' => 'Generating', 'pending' => 'Pending review', 'approved' => 'Approved',
        'rejected' => 'Rejected', 'failed' => 'Failed', 'cancelled' => 'Cancelled', 'draft' => 'Draft',
    ];

    protected $guarded = ['id'];

    protected $casts = ['data' => 'array'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function generation(): BelongsTo
    {
        return $this->belongsTo(AiGeneration::class, 'ai_generation_id');
    }

    /** A failed or cancelled job is never shown as generating or finished. */
    public function syncStatus(): self
    {
        if ($this->status === 'generating' && ($g = $this->generation) && in_array($g->status, ['failed', 'cancelled'], true)) {
            $this->update(['status' => $g->status]);
        }

        return $this;
    }

    public function label(): string
    {
        return self::KINDS[$this->kind][1] ?? ucfirst($this->kind);
    }

    public function code(): string
    {
        return $this->label().' · '.str_pad((string) $this->id, 3, '0', STR_PAD_LEFT);
    }

    /** Character / environment versions: [['v' => 1, 'fields' => [...], 'refs' => [...], 'status' => 'pending|approved|archived', 'at' => iso]] */
    public function versions(): array
    {
        return $this->data['versions'] ?? [];
    }
}
