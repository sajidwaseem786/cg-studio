<?php

namespace App\Livewire\Projects;

use App\Models\AssetVersion;
use App\Models\Project;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Project Workspace')]
class Workspace extends Component
{
    public Project $project;

    public function mount(Project $project): void
    {
        $this->authorize('view', $project);
    }

    public function render()
    {
        $p = $this->project->load(['stages', 'folders']);
        $roots = $p->folders->whereNull('parent_id');
        $byFolder = $p->assets()->selectRaw('folder_id, count(*) as n')->groupBy('folder_id')->pluck('n', 'folder_id');
        $sizeByFolder = AssetVersion::join('assets', 'assets.id', '=', 'asset_versions.asset_id')
            ->where('assets.project_id', $p->id)->selectRaw('assets.folder_id, sum(asset_versions.size_bytes) as b')
            ->groupBy('assets.folder_id')->pluck('b', 'folder_id');

        $folders = $roots->map(function ($root) use ($byFolder, $sizeByFolder) {
            $ids = $root->descendantIds();

            return (object) [
                'folder' => $root,
                'count' => collect($ids)->sum(fn ($id) => $byFolder[$id] ?? 0),
                'bytes' => collect($ids)->sum(fn ($id) => $sizeByFolder[$id] ?? 0),
            ];
        });

        return view('livewire.projects.workspace', [
            'folders' => $folders,
            'statusCounts' => $p->assets()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'recentAssets' => $p->assets()->with('currentVersion')->latest('updated_at')->limit(6)->get(),
            'activity' => $p->activities()->with('user')->limit(12)->get(),
            'bytes' => $p->storageBytes(),
        ]);
    }
}
