<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MulticamSetup extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['cameras' => 'array', 'cuts' => 'array', 'master_locked' => 'boolean', 'cuts_reviewed' => 'boolean', 'duration' => 'float'];
}
