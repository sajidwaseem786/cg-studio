<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CoinRequest extends Model
{
    protected $table = 'coin_requests';

    protected $guarded = ['id'];
}
