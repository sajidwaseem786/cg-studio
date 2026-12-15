<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Admin-controlled platform settings (key => JSON value), read through App\Support\Admin\Platform. */
class PlatformSetting extends Model
{
    protected $fillable = ['key', 'value', 'updated_by'];

    protected $casts = ['value' => 'array'];
}
