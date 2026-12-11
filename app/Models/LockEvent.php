<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LockEvent extends Model
{
    protected $table = 'lock_events';

    protected $guarded = ['id'];
}
