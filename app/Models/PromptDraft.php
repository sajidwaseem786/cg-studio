<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** V1.43 AM-045I: the director's composer for one project (source writing and attachments kept apart from instructions). */
class PromptDraft extends Model
{
    protected $fillable = ['project_id', 'user_id', 'mode', 'composer', 'source', 'attachments', 'managed_hash', 'template_version', 'revision'];

    protected $casts = ['attachments' => 'array', 'revision' => 'integer'];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
