<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One version of a project's Story & Synopsis brief. */
class ProjectStory extends Model
{
    public const GENRES = ['Drama', 'Comedy', 'Thriller', 'Documentary', 'Action', 'Science fiction', 'Fantasy', 'Other'];

    public const STRUCTURES = ['Three act', 'Nonlinear', 'Episodic', 'Documentary', 'Custom'];

    // key => [label, scene-art palette]
    public const DIRECTIONS = [
        'intimate' => ['Intimate drama', 0],
        'mystery' => ['Mystery', 1],
        'nostalgia' => ['Nostalgia', 2],
    ];

    public const FIELDS = ['logline', 'synopsis', 'themes', 'direction', 'working_title', 'genre', 'tone', 'audience', 'theme_message', 'structure', 'beats', 'constraints'];

    protected $fillable = ['project_id', 'version', 'status', 'approved_by', 'approved_at', ...self::FIELDS];

    protected $casts = ['approved_at' => 'datetime'];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
