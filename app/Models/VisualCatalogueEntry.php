<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** Canonical visual catalogue entry (svg + learning text). Imported read-only from the client's catalogue snapshot. */
class VisualCatalogueEntry extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['animation_required' => 'boolean', 'audio_required' => 'boolean'];

    public function categoryLabel(): string
    {
        return Str::ucfirst(str_replace('-', ' ', $this->category));
    }

    /** The stored SVG with scripts / event handlers stripped (defence in depth; the snapshot is trusted but not executed). */
    public function safeSvg(): string
    {
        $svg = (string) $this->svg;
        $svg = preg_replace('#<script\b.*?</script>#is', '', $svg);
        $svg = preg_replace('#\son\w+\s*=\s*("[^"]*"|\'[^\']*\')#i', '', $svg);

        return preg_replace('#(href\s*=\s*["\'])\s*javascript:#i', '$1#', $svg);
    }
}
