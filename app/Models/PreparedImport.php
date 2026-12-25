<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * V1.43 AM-047: one validated preparation document. "preview" writes nothing to production records;
 * Quick Fill All turns it into linked drafts ("applied"); rollback restores only fields nobody changed since.
 */
class PreparedImport extends Model
{
    public const ORIGINS = ['screenplay' => 'Screenplay import (free)', 'external' => 'External ChatGPT response (free)', 'integrated' => 'Integrated writing assistant (quoted)'];

    protected $fillable = ['project_id', 'user_id', 'origin', 'mode', 'contract_version', 'content_hash', 'source_hash', 'source_text', 'document',
        'pins', 'warnings', 'resolutions', 'choices', 'report', 'status', 'revision', 'previous_id', 'duplicate_of_id', 'operation_id', 'applied_at', 'rolled_back_at'];

    protected $casts = ['document' => 'array', 'pins' => 'array', 'warnings' => 'array', 'resolutions' => 'array', 'choices' => 'array',
        'report' => 'array', 'applied_at' => 'datetime', 'rolled_back_at' => 'datetime', 'revision' => 'integer'];

    protected $hidden = ['source_text'];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(PreparedItem::class);
    }

    public function previous(): BelongsTo
    {
        return $this->belongsTo(self::class, 'previous_id');
    }
}
