<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** AM-017: automatic history deletion per user and scope (project_id null = personal Quick Creation history). */
class HistoryPreference extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['auto_delete' => 'boolean'];
}
