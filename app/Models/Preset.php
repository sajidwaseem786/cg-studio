<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Preset extends Model
{
    public const CATEGORIES = ['genre', 'target_audience', 'project_brief', 'visual_approach'];

    protected $fillable = ['user_id', 'category', 'name', 'description'];
}