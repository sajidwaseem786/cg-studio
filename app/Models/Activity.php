<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Activity extends Model
{
    protected $fillable = ['project_id', 'user_id', 'asset_id', 'action', 'description'];

    public static function log(Project $project, string $action, string $description, ?Asset $asset = null): self
    {
        return self::create([
            'project_id' => $project->id,
            'user_id' => auth()->id(),
            'asset_id' => $asset?->id,
            'action' => $action,
            'description' => mb_substr($description, 0, 255),
        ]);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }
}
