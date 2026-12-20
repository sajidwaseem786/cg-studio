<?php

namespace App\Livewire\Quick;

use App\Models\Asset;
use App\Models\Project;
use App\Models\QuickCreation;
use App\Services\History\HistoryService;
use App\Services\Media\TransferService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use RuntimeException;

/**
 * My creations: browse, inspect, review and reuse creations.
 * V1.41: separate environment views (personal Quick Creation / each project — separate storage, history,
 * approvals and versions; AM-007), universal media cards (AM-006), permission-aware universal search with
 * breadcrumbs, filmstrip pagination and pre-name filter (AM-012), explicit copy / validated move and Import to
 * Project (AM-007 / AM-014), job history (AM-017) and the personal pre-name.
 */
#[Layout('layouts.app')]
#[Title('My creations')]
class Library extends QuickPage
{
    #[Url]
    public string $kind = '';

    #[Url]
    public ?int $open = null;

    #[Url]
    public string $tab = 'media';

    /** 'quick' or a project id. */
    #[Url]
    public string $env = 'quick';

    #[Url(as: 'q')]
    public string $search = '';

    public bool $everywhere = false;

    public string $mode = 'compact';

    public array $fields = ['name', 'status', 'version', 'model', 'dimensions', 'duration', 'format', 'size', 'date', 'rating', 'coins'];

    public string $prefixFilter = '';

    public int $page = 1;

    public int $perPage = 24;

    public array $selected = [];

    public string $dest = '';

    public string $transferMode = 'copy';

    public ?string $transferShot = null;

    public $importFile = null;

    public string $prefix = '';

    // history filters
    public string $hId = '';

    public string $hMonth = '';

    public string $hStatus = '';

    public string $hType = '';

    public string $hModel = '';

    public ?array $deletePreview = null;

    public function mount(): void
    {
        $prefs = (array) (auth()->user()->media_prefs ?? []);
        $this->mode = in_array($prefs['mode'] ?? '', ['compact', 'detailed', 'list'], true) ? $prefs['mode'] : 'compact';
        if (isset($prefs['fields']) && is_array($prefs['fields'])) {
            $this->fields = array_values(array_intersect($prefs['fields'], ['name', 'hierarchy', 'version', 'model', 'dimensions', 'format', 'size', 'date', 'creator', 'status', 'rating', 'coins', 'duration']));
        }
        $this->prefix = (string) auth()->user()->quick_prefix;
        $this->project(); // validates env
    }

    private function project(): ?Project
    {
        if ($this->env === 'quick' || $this->env === '') {
            return null;
        }
        $p = Project::where('kind', '!=', 'quick')->find((int) $this->env);
        abort_unless($p && auth()->user()->can('view', $p), 403);

        return $p;
    }

    private function envProject(): Project
    {
        return $this->project() ?? Project::quickFor(auth()->user());
    }

    public function updated(string $name): void
    {
        parent::updated($name);
        if (in_array($name, ['search', 'kind', 'prefixFilter', 'perPage', 'everywhere'], true)) {
            $this->page = 1;
        }
        if (in_array($name, ['mode', 'fields'], true) || str_starts_with($name, 'fields.')) {
            auth()->user()->forceFill(['media_prefs' => ['mode' => $this->mode, 'fields' => array_values($this->fields)]])->save();
        }
        if (str_starts_with($name, 'h')) {
            $this->deletePreview = null;
        }
    }

    public function show(?int $id): void
    {
        $this->open = $id;
    }

    public function go(int $page): void
    {
        $this->page = max(1, $page);
    }

    public function review(int $id, string $status): void
    {
        $qc = QuickCreation::where('user_id', auth()->id())->findOrFail($id);
        try {
            $this->quick()->review($qc, $status);
            $this->notice = $status === 'approved' ? 'Approved.' : 'Rejected. It stays in your library and can still be inspected.';
        } catch (RuntimeException $e) {
            $this->notice = \App\Support\ProviderText::neutral($e->getMessage());
        }
    }

    public function rate(int $assetId, int $stars): void
    {
        $a = Asset::where('project_id', $this->envProject()->id)->findOrFail($assetId);
        abort_unless($this->project() === null || auth()->user()->can('update', $this->project()), 403);
        $a->update(['rating' => $a->rating === $stars ? null : max(1, min(5, $stars))]);
    }

    /* ------------------------------------------------------------------ AM-007 transfer · AM-014 import */

    public function transfer(TransferService $t): void
    {
        $this->notice = '';
        $dest = Project::find((int) $this->dest);
        if (! $dest || ! $this->selected) {
            $this->notice = 'Select media and a destination first.';

            return;
        }
        try {
            $res = $t->transfer(auth()->user(), $this->selected, $dest, $this->transferMode, ['shot_id' => $this->transferShot]);
        } catch (RuntimeException $e) {
            $this->notice = \App\Support\ProviderText::neutral($e->getMessage());

            return;
        }
        $ok = collect($res)->where('ok', true)->count();
        $this->notice = $ok.' of '.count($res).' '.($this->transferMode === 'move' ? 'moved' : 'copied').' (free, nothing generated). '
            .collect($res)->where('ok', false)->pluck('message')->implode(' ');
        $this->selected = [];
    }

    public function import(TransferService $t): void
    {
        $this->notice = '';
        if (! $this->importFile) {
            $this->notice = 'Choose a file to import.';

            return;
        }
        $this->validate(['importFile' => 'file|max:'.(config('cgstudio.max_upload_mb', 128) * 1024)], [], ['importFile' => 'file']);
        try {
            $asset = $t->importUpload(auth()->user(), $this->importFile, $this->envProject(), ['shot_id' => $this->transferShot]);
            $this->notice = 'Imported as '.\App\Services\Media\MediaNaming::display($asset).' (free). It needs its own approval here.';
        } catch (RuntimeException $e) {
            $this->notice = \App\Support\ProviderText::neutral($e->getMessage());
        } finally {
            $this->importFile = null;
        }
    }

    public function savePrefix(): void
    {
        $clean = \App\Services\Media\MediaNaming::clean($this->prefix, 24);
        auth()->user()->forceFill(['quick_prefix' => $clean ?: null])->save();
        $this->prefix = $clean;
        $this->notice = $clean ? "New Quick Creation media will be named {$clean}_0001 … (existing and approved names are unchanged)." : 'Pre-name cleared; new media use QC_0001 ….';
    }

    /* ------------------------------------------------------------------ AM-017 history */

    public function setAuto(bool $on, HistoryService $h): void
    {
        $h->setAutoDelete(auth()->user(), $this->project(), $on);
        $this->notice = $on ? 'Automatic deletion is ON: eligible history older than five years is removed.' : 'Automatic deletion is OFF for this history.';
    }

    public function previewDeleteAll(HistoryService $h): void
    {
        $this->deletePreview = $h->deleteAll(auth()->user(), $this->project(), true);
    }

    public function deleteAll(HistoryService $h): void
    {
        if (! $this->deletePreview) {
            return;
        }
        $r = $h->deleteAll(auth()->user(), $this->project(), false);
        $this->deletePreview = null;
        $this->notice = "Deleted {$r['deleted']} history record(s). {$r['protected']} active or pending job(s) were kept. Media, coins and audit records were not changed.";
    }

    public function render(HistoryService $h)
    {
        $user = auth()->user();
        $env = $this->envProject();
        $projects = Project::where('user_id', $user->id)->where('kind', '!=', 'quick')->whereNull('deleted_at')->orderBy('title')->get();
        $counts = ['quick' => QuickCreation::where('user_id', $user->id)->count()]
            + $projects->mapWithKeys(fn ($p) => [$p->id => Asset::where('project_id', $p->id)->count()])->all();
        $per = in_array($this->perPage, config('cgstudio.media.page_sizes', [8, 12, 24, 48]), true) ? $this->perPage : 24;
        $data = ['projects' => $projects, 'counts' => $counts, 'envP' => $env, 'per' => $per];

        if ($this->tab === 'history') {
            $jobs = $h->filtered($user, $this->project(), ['id' => $this->hId, 'month' => $this->hMonth, 'status' => $this->hStatus, 'type' => $this->hType, 'model' => $this->hModel])
                ->latest('id')->limit(500)->get();

            return view('livewire.quick.library', $data + ['groups' => HistoryService::groups($jobs), 'auto' => $h->autoDelete($user, $this->project()),
                'models' => \App\Livewire\Media\AssetModels::forProject($env->id), 'items' => collect(), 'item' => null]);
        }

        // Universal search: every environment the user may open, each result with its exact breadcrumb.
        $scopeIds = $this->everywhere && trim($this->search) !== '' ? $projects->pluck('id')->push(Project::quickFor($user)->id)->all() : [$env->id];
        $q = Asset::with('currentVersion', 'user', 'project', 'folder')->whereIn('project_id', $scopeIds)->whereNotNull('current_version_id')
            ->when($this->kind !== '' && isset(QuickCreation::KINDS[$this->kind]), fn ($x) => in_array($this->kind, ['image', 'video', 'audio'], true) ? $x->where('type', $this->kind)
                : $x->whereIn('id', QuickCreation::where('user_id', $user->id)->where('kind', $this->kind)->select('asset_id')))
            ->when(trim($this->search) !== '', function ($x) {
                $t = '%'.str_replace(['%', '_'], ['\%', '\_'], trim($this->search)).'%';
                $x->where(fn ($w) => $w->where('title', 'like', $t)->orWhere('display_name', 'like', $t)->orWhere('original_filename', 'like', $t)->orWhere('description', 'like', $t));
            })
            ->when($this->prefixFilter !== '', fn ($x) => $x->where('display_name', 'like', str_replace(['%', '_'], ['\%', '\_'], $this->prefixFilter).'\_%'));
        $total = (clone $q)->count();
        $pages = max(1, (int) ceil($total / $per));
        $this->page = min($this->page, $pages);
        $assets = $q->latest('id')->skip(($this->page - 1) * $per)->take($per)->get();
        $qcs = QuickCreation::with('generation')->where('user_id', $user->id)->whereIn('asset_id', $assets->pluck('id'))->get()->keyBy('asset_id');
        $prefixes = Asset::where('project_id', $env->id)->whereNotNull('display_name')->pluck('display_name')->map(fn ($n) => explode('_', $n)[0])->unique()->sort()->values();
        $running = $env->isQuick() ? QuickCreation::with('generation')->where('user_id', $user->id)->where('status', 'generating')->latest('id')->limit(6)->get()->each->syncStatus()
            ->pluck('generation')->filter() : collect();
        $item = $this->open ? QuickCreation::with('asset.versions', 'asset.currentVersion', 'generation')->where('user_id', $user->id)->find($this->open) : null;

        return view('livewire.quick.library', $data + [
            'assets' => $assets, 'qcs' => $qcs, 'total' => $total, 'pages' => $pages, 'prefixes' => $prefixes, 'running' => $running, 'item' => $item,
            'destinations' => TransferService::destinations($user)->reject(fn ($p) => $p->id === $env->id)->values(),
            'shots' => ($d = Project::find((int) $this->dest)) && ! $d->isQuick() && $d->user_id === $user->id ? $d->shots()->orderBy('position')->get() : collect(),
            'envShots' => $env->isQuick() ? collect() : $env->shots()->orderBy('position')->get(),
            'items' => collect(),
        ]);
    }
}
