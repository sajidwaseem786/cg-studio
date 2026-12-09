<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** 3D World & Action Previz blocking state for one shot (world, action, camera, keyframes, elements). */
class PrevizWorld extends Model
{
    protected $fillable = ['project_id', 'shot_id', 'state', 'block_rev'];

    protected $casts = ['state' => 'array', 'block_rev' => 'integer'];
}
