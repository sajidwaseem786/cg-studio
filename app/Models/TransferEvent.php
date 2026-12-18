<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** AM-007 / AM-014: one explicit copy, move or import between environments (audit trail). */
class TransferEvent extends Model
{
    protected $guarded = ['id'];
}
