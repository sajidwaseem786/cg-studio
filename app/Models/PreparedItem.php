<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** V1.43 AM-047: one record prepared by Quick Fill — what was written, what it replaced, provenance and approval. */
class PreparedItem extends Model
{
    public const DEPARTMENTS = [
        'story' => 'Story', 'character' => 'Characters', 'look' => 'Looks', 'environment' => 'Environments', 'prop' => 'Props',
        'scene' => 'Scenes', 'shot' => 'Shots & Director Vision', 'dialogue' => 'Dialogue', 'sound' => 'Sound', 'music' => 'Music',
        'blocking' => 'Blocking', 'continuity' => 'Continuity', 'preset' => 'Presets',
    ];

    public const ORIGINS = ['extracted' => 'From the screenplay', 'suggested' => 'Suggestion', 'inherited' => 'Inherited', 'manual' => 'Edited by you', 'locked' => 'Locked'];

    protected $fillable = ['prepared_import_id', 'project_id', 'department', 'ref', 'label', 'entity_type', 'entity_id', 'created_entity', 'fields',
        'origin', 'status', 'issues', 'revision', 'approved_by', 'approved_at'];

    protected $casts = ['fields' => 'array', 'issues' => 'array', 'created_entity' => 'boolean', 'approved_at' => 'datetime', 'revision' => 'integer'];

    public function preparedImport(): BelongsTo
    {
        return $this->belongsTo(PreparedImport::class);
    }

    public function entity(): ?Model
    {
        if (! $this->entity_type || ! $this->entity_id) {
            return null;
        }
        if ($this->entity_type === CharacterLook::class) {
            return CharacterLook::whereHas('character', fn ($q) => $q->where('project_id', $this->project_id))->find($this->entity_id);
        }
        if ($this->entity_type === AnalysisScene::class) {
            return AnalysisScene::whereHas('analysis', fn ($q) => $q->where('project_id', $this->project_id))->find($this->entity_id);
        }
        if ($this->entity_type === Project::class) {
            return $this->entity_id === $this->project_id ? Project::find($this->entity_id) : null;
        }

        return $this->entity_type::where('project_id', $this->project_id)->find($this->entity_id);
    }
}
