<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Revision of a canonical visual catalogue entry (artwork + learning text). Studio reads only the published one. */
class VisualCatalogueRevision extends Model
{
    protected $fillable = ['vc_id', 'revision', 'state', 'svg', 'visual_status', 'definition', 'instructions', 'reason', 'restores_revision', 'created_by', 'published_by', 'published_at'];

    protected $casts = ['published_at' => 'datetime'];

    public function author()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
