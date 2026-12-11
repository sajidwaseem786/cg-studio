<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DialogueSetup extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['speaker_order' => 'array', 'overrides' => 'array', 'use' => 'array', 'anchors' => 'array', 'hide_tags' => 'boolean', 'reuse_rejected' => 'boolean'];
}
