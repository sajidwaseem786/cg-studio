<?php

namespace App\Livewire\Learn;

use App\Models\LibraryPreset;
use App\Models\VisualCatalogueEntry;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * CG Studio Mini Wiki (V1.40 route wiki): search professional terms and creative presets in the central
 * visual catalogue; "Learn" shows the illustration, definition and how to use it. Standard learning is free.
 * Only English learning text exists — other languages are not translated yet (no machine translations).
 */
#[Layout('layouts.app')]
#[Title('CG Studio Mini Wiki')]
class Wiki extends Component
{
    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $category = '';

    #[Url(as: 'entry')]
    public string $open = '';

    public function learn(string $vc): void
    {
        $this->open = $vc;
    }

    public function render()
    {
        $q = VisualCatalogueEntry::query()->select(['id', 'vc_id', 'name', 'category', 'definition', 'svg']);
        if ($this->category !== '') {
            $q->where('category', $this->category);
        }
        if (($s = trim($this->search)) !== '') {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $s).'%';
            $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('category', 'like', $like)->orWhere('definition', 'like', $like)
                ->orWhereIn('vc_id', DB::table('visual_catalogue_aliases')->where('alias', 'like', $like)->select('vc_id')));
        }
        $total = (clone $q)->count();
        $entry = $this->open !== '' ? VisualCatalogueEntry::where('vc_id', $this->open)->first() : null;

        return view('livewire.learn.wiki', [
            'entries' => $q->orderBy('category')->orderBy('name')->limit(40)->get(),
            'total' => $total,
            'categories' => VisualCatalogueEntry::select('category')->distinct()->orderBy('category')->pluck('category'),
            'entry' => $entry,
            'fields' => $entry ? DB::table('visual_catalogue_aliases')->where('vc_id', $entry->vc_id)->pluck('alias') : collect(),
            'presets' => $entry ? LibraryPreset::whereNull('user_id')->where('name', $entry->name)->limit(6)->get(['id', 'category', 'field_label', 'name']) : collect(),
        ]);
    }
}
