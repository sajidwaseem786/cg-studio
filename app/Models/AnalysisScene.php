<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class AnalysisScene extends Model
{
    protected $fillable = [
        'screenplay_analysis_id', 'position', 'number', 'heading', 'setting', 'location', 'time_of_day', 'summary',
        'characters', 'props', 'line_start', 'line_end', 'dialogue_lines', 'est_pages', 'notes',
    ];

    protected $casts = ['characters' => 'array', 'props' => 'array', 'est_pages' => 'float'];

    public function analysis(): BelongsTo
    {
        return $this->belongsTo(ScreenplayAnalysis::class, 'screenplay_analysis_id');
    }

    /** "SC01" style code used in folders, filenames and asset references. */
    public function code(): string
    {
        return 'SC'.(ctype_digit($this->number) ? str_pad($this->number, 2, '0', STR_PAD_LEFT) : strtoupper($this->number));
    }

    /** Folder name, e.g. "Scene 01 · Harbour (EXT. DUSK)". */
    public function folderName(): string
    {
        $n = ctype_digit($this->number) ? str_pad($this->number, 2, '0', STR_PAD_LEFT) : $this->number;
        $where = trim(collect([$this->setting ? $this->setting.'.' : null, $this->time_of_day])->filter()->implode(' '));

        return mb_substr(trim("Scene {$n} · ".Str::title(mb_strtolower($this->location ?: 'Untitled')).($where ? " ({$where})" : '')), 0, 100);
    }
}
