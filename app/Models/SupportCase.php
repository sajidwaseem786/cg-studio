<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SupportCase extends Model
{
    public const STATUSES = ['Open', 'Escalated', 'Resolved'];

    protected $fillable = ['user_id', 'subject', 'reference', 'status', 'notes', 'created_by'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function code(): string
    {
        return 'SUP-'.str_pad((string) $this->id, 3, '0', STR_PAD_LEFT);
    }
}
