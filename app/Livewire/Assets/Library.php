<?php

namespace App\Livewire\Assets;

use App\Models\Asset;
use App\Models\Project;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Production Assets')]
class Library extends Component
{
    use WithPagination;

    public Project $project;

    #[Url]
    public string $q = '';

    #[Url]
    public string $type = '';

    #[Url]
    public string $status = '';

    #[Url]
    public string $folder = '';

    #[Url]
    public string $context = '';

    #[Url]
    public string $sort = 'newest';

    #[Url]
    public string $view = 'grid';

    public function paginationView(): string
    {
        return 'partials.pagination';
    }

    public function mount(Project $project): void
    {
        $this->authorize('view', $project);
    }

    public function updating($name): void
    {
        if ($name !== 'view') {
            $this->resetPage();
        }
    }

    #[On('assets-changed')]
    public function refreshAssets(): void {}

    public function clearFilters(): void
    {
        $this->reset('q', 'type', 'status', 'folder', 'context');
        $this->resetPage();
    }

    public function render()
    {
        $folderIds = null;
        if ($this->folder && ($f = $this->project->folders()->find((int) $this->folder))) {
            $folderIds = $f->descendantIds();
        }

        $assets = $this->project->assets()
            ->with(['currentVersion', 'folder'])
            ->when(trim($this->q) !== '', fn ($q) => $q->search(trim($this->q)))
            ->when(array_key_exists($this->type, config('cgstudio.asset_types')), fn ($q) => $q->where('type', $this->type))
            ->when(array_key_exists($this->status, Asset::STATUSES), fn ($q) => $q->where('status', $this->status))
            ->when(array_key_exists($this->context, Asset::CONTEXTS), fn ($q) => $q->where('context', $this->context))
            ->when($folderIds, fn ($q) => $q->whereIn('folder_id', $folderIds))
            ->when($this->sort === 'name', fn ($q) => $q->orderBy('title'), fn ($q) => $q->orderBy('updated_at', $this->sort === 'oldest' ? 'asc' : 'desc'))
            ->orderByDesc('id')
            ->paginate(24);

        return view('livewire.assets.library', [
            'assets' => $assets,
            'folderOptions' => $this->project->load('folders')->folderOptions(),
        ]);
    }
}
