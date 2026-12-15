<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Admin availability / capability review of one AI model ("<group>|<model id>"). */
class ModelOverride extends Model
{
    protected $fillable = ['model_key', 'status', 'schema_reviewed', 'notes', 'updated_by'];

    protected $casts = ['schema_reviewed' => 'boolean'];
}
