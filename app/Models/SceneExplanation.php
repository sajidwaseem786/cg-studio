<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Director's creative-intent note for one scope (sequence / scene / action / shot / asset), with approved versions. */
class SceneExplanation extends Model
{
    public const SCOPES = ['sequence' => 'Sequence', 'scene' => 'Scene', 'action' => 'Action / Beat', 'shot' => 'Shot', 'asset' => 'Asset'];

    public const MODES = ['Manual', 'AI generated', 'Hybrid'];

    protected $guarded = ['id'];

    protected $casts = ['versions' => 'array', 'approved' => 'array'];
}
