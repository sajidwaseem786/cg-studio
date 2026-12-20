<?php

namespace App\Livewire\Media;

use App\Models\Asset;
use App\Models\Project;
use App\Models\QuickCreation;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * V1.41 AM-009 shared visual Quick Load + AM-010 Compare.
 * Current environment only (personal Quick Creation space, or the open project): media from another
 * environment must be transferred explicitly before it can be loaded. Thumbnails + text, search, filters,
 * sort, preview, remembered filters, auto-close after loading, multi-select where the caller allows it.
 * Compare never changes the active input, never overwrites media and never costs coins.
 *
 * Open from a page: $dispatch('open-quick-load', {target: 'refs', type: 'image', multiple: true, after: assetId, tab: 'load'})
 * The page receives #[On('quick-loaded')] (string $target, array $ids).
 *
 * V1.41.1 (AM-018 … AM-021): "Clear" empties the Quick Load search, filters and selection (never the page's inputs or
 * any media). "Auto-clear on navigation" is the device setting shared with the media monitor (localStorage cg1411.auto,
 * mirrored into $autoClear by the view): when on, remembered filters are not carried to another page.
 */
class QuickLoad extends Component
{
    #[Locked]
    public ?int $projectId = null;

    public bool $open = false;

    public string $target = '';

    public string $type = 'image';

    public bool $multiple = false;

    public string $tab = 'load';

    public ?int $after = null;

    public ?int $before = null;

    public array $picked = [];

    public ?int $preview = null;

    public string $q = '';

    public string $status = '';

    public string $model = '';

    public string $sort = 'new';

    /** Mirrors the device setting "Auto-clear on navigation" (set by the view, default on). */
    public bool $autoClear = true;

    /** Page the component was opened on: remembered filters only follow to another page when auto-clear is off. */
    #[Locked]
    public string $page = '';

    public function mount(?int $projectId = null): void
    {
        $this->page = '/'.ltrim(request()->path(), '/');
        if ($projectId) {
            $p = Project::findOrFail($projectId);
            abort_unless(auth()->user()->can('view', $p), 403);
        }
        $this->projectId = $projectId;
    }

    private function env(): Project
    {
        return $this->projectId ? Project::findOrFail($this->projectId) : Project::quickFor(auth()->user());
    }

    #[On('open-quick-load')]
    public function show(string $target, string $type = 'image', bool $multiple = false, ?int $after = null, string $tab = 'load'): void
    {
        $remembered = (array) session('cg141.quickload', []);
        if ($this->autoClear && ($remembered['page'] ?? null) !== $this->page) {
            $remembered = [];
        }
        $this->fill(['q' => (string) ($remembered['q'] ?? ''), 'status' => (string) ($remembered['status'] ?? ''), 'model' => (string) ($remembered['model'] ?? ''),
            'sort' => in_array($remembered['sort'] ?? '', ['new', 'old', 'name', 'rating'], true) ? $remembered['sort'] : 'new']);
        $this->target = mb_substr($target, 0, 40);
        $this->type = in_array($type, ['image', 'video', 'audio', 'any'], true) ? $type : 'image';
        $this->multiple = $multiple;
        $this->after = $after && $this->owned($after) ? $after : null;
        $this->tab = $tab === 'compare' && $this->after ? 'compare' : 'load';
        $this->picked = [];
        $this->preview = null;
        $this->before = null;
        $this->open = true;
    }

    public function close(): void
    {
        session(['cg141.quickload' => ['q' => $this->q, 'status' => $this->status, 'model' => $this->model, 'sort' => $this->sort, 'page' => $this->page]]);
        $this->open = false;
    }

    /** Clears Quick Load only: search, filters, sort, selection, preview and the compare "before" image. */
    public function clear(): void
    {
        $this->fill(['q' => '', 'status' => '', 'model' => '', 'sort' => 'new', 'picked' => [], 'preview' => null, 'before' => null]);
        session()->forget('cg141.quickload');
    }

    public function pick(int $id): void
    {
        if (! $this->owned($id)) {
            return;
        }
        $this->preview = $id;
        if ($this->tab === 'compare') {
            $this->before = $id;

            return;
        }
        if ($this->multiple) {
            $this->picked = in_array($id, $this->picked, true) ? array_values(array_diff($this->picked, [$id])) : [...$this->picked, $id];
        } else {
            $this->picked = [$id];
        }
    }

    /** Loads the selection into the calling tool, then closes (the only action that changes an input). */
    public function load(): void
    {
        $ids = array_values(array_filter($this->picked, fn ($id) => $this->owned($id)));
        if (! $ids) {
            return;
        }
        $this->dispatch('quick-loaded', target: $this->target, ids: $ids);
        $this->close();
    }

    private function owned(int $id): bool
    {
        return Asset::where('project_id', $this->env()->id)->whereKey($id)->whereNotNull('current_version_id')->exists();
    }

    public function render()
    {
        $items = collect();
        if ($this->open) {
            $env = $this->env();
            $q = Asset::with('currentVersion', 'user')->where('project_id', $env->id)->whereNotNull('current_version_id')
                ->when($this->type !== 'any', fn ($x) => $x->where('type', $this->tab === 'compare' ? 'image' : $this->type))
                ->when(trim($this->q) !== '', function ($x) {
                    $t = '%'.str_replace(['%', '_'], ['\%', '\_'], trim($this->q)).'%';
                    $x->where(fn ($w) => $w->where('title', 'like', $t)->orWhere('display_name', 'like', $t)->orWhere('original_filename', 'like', $t));
                })
                ->when($this->status !== '', fn ($x) => $x->where('status', $this->status));
            $q = match ($this->sort) {
                'old' => $q->oldest('id'), 'name' => $q->orderBy('display_name')->orderBy('title'), 'rating' => $q->orderByDesc('rating')->latest('id'), default => $q->latest('id'),
            };
            $items = $q->limit(120)->get();
            $qcs = QuickCreation::whereIn('asset_id', $items->pluck('id'))->get()->keyBy('asset_id');
            if ($this->model !== '') {
                $items = $items->filter(fn ($a) => ($a->currentVersion?->provenance['model'] ?? $qcs[$a->id]->data['model'] ?? null) === $this->model)->values();
            }
            $models = AssetModels::forProject($env->id);
        }

        return view('livewire.media.quick-load', [
            'items' => $items, 'qcs' => $qcs ?? collect(), 'models' => $models ?? [], 'env' => $this->open ? $this->env() : null,
            'afterAsset' => $this->after ? Asset::with('currentVersion')->find($this->after) : null,
            'beforeAsset' => $this->before ? Asset::with('currentVersion')->find($this->before) : null,
            'previewAsset' => $this->preview ? Asset::with('currentVersion')->find($this->preview) : null,
        ]);
    }
}
