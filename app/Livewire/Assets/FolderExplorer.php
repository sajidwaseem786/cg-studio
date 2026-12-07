<?php

namespace App\Livewire\Assets;

use App\Models\Activity;
use App\Models\Project;
use App\Models\ProjectFolder;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Folder Explorer')]
class FolderExplorer extends Component
{
    public Project $project;

    public ?ProjectFolder $folder = null;

    public string $newFolder = '';

    public ?int $renamingId = null;

    public string $renameTo = '';

    public function mount(Project $project, ?ProjectFolder $folder = null): void
    {
        $this->authorize('view', $project);
        abort_if($folder && $folder->project_id !== $project->id, 404);
        $this->folder = $folder;
    }

    #[On('assets-changed')]
    public function refreshAssets(): void {}

    private function nameRules(?int $parentId, ?int $ignoreId = null): array
    {
        return ['required', 'string', 'max:100', 'regex:/^[^\/\\\\<>:"|?*]+$/u',
            Rule::unique('project_folders', 'name')->where('project_id', $this->project->id)->where('parent_id', $parentId)->ignore($ignoreId)];
    }

    public function createFolder(): void
    {
        $this->authorize('update', $this->project);
        abort_unless($this->folder, 422); // the six root folders are fixed; subfolders go inside them
        $this->newFolder = trim($this->newFolder);
        $this->validate(['newFolder' => $this->nameRules($this->folder->id)], [], ['newFolder' => 'folder name']);

        $this->project->folders()->create([
            'parent_id' => $this->folder->id,
            'name' => $this->newFolder,
            'position' => (int) $this->folder->children()->max('position') + 1,
        ]);
        Activity::log($this->project, 'folder.created', "Created folder {$this->newFolder} in {$this->folder->name}");
        $this->reset('newFolder');
    }

    public function startRename(int $id): void
    {
        $f = $this->project->folders()->where('is_default', false)->findOrFail($id);
        $this->renamingId = $f->id;
        $this->renameTo = $f->name;
    }

    public function renameFolder(): void
    {
        $this->authorize('update', $this->project);
        $f = $this->project->folders()->where('is_default', false)->findOrFail($this->renamingId);
        $this->renameTo = trim($this->renameTo);
        $this->validate(['renameTo' => $this->nameRules($f->parent_id, $f->id)], [], ['renameTo' => 'folder name']);
        Activity::log($this->project, 'folder.renamed', "Renamed folder {$f->name} to {$this->renameTo}");
        $f->update(['name' => $this->renameTo]);
        $this->reset('renamingId', 'renameTo');
    }

    public function deleteFolder(int $id): void
    {
        $this->authorize('update', $this->project);
        $f = $this->project->folders()->where('is_default', false)->findOrFail($id);
        if ($f->children()->exists() || $f->assets()->exists()) {
            $this->addError('folders', "“{$f->name}” is not empty. Move or delete its contents first.");

            return;
        }
        Activity::log($this->project, 'folder.deleted', "Deleted folder {$f->name}");
        $f->delete();
    }

    public function render()
    {
        $children = $this->folder ? $this->folder->children()->get() : $this->project->rootFolders()->get();
        $children->each(function ($c) {
            $ids = $c->descendantIds();
            $c->asset_count = $this->project->assets()->whereIn('folder_id', $ids)->count();
            $c->subfolder_count = count($ids) - 1;
        });

        return view('livewire.assets.folder-explorer', [
            'children' => $children,
            'assets' => $this->folder
                ? $this->folder->assets()->with('currentVersion')->latest('updated_at')->get()
                : collect(),
            'trail' => $this->folder?->trail() ?? [],
        ]);
    }
}
