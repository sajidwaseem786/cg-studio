<?php

namespace App\Livewire\Storage;

use App\Models\AssetVersion;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Storage Overview')]
class Overview extends Component
{
    public function render()
    {
        $user = auth()->user();
        $projectIds = \App\Models\Project::where('user_id', $user->id)->pluck('id'); // includes the Quick Creation workspace
        $base = fn () => AssetVersion::join('assets', 'assets.id', '=', 'asset_versions.asset_id')->whereIn('assets.project_id', $projectIds);

        $used = $user->storageUsedBytes();
        $limit = $user->storageLimitBytes();

        return view('livewire.storage.overview', [
            'used' => $used,
            'limit' => $limit,
            'percent' => $limit ? min(100, round($used / $limit * 100, 1)) : 0,
            'warning' => config('cgstudio.storage_warning_percent'),
            'byProject' => \App\Models\Project::where('user_id', $user->id)->get(['id', 'kind', 'title', 'status'])->map(fn ($p) => (object) [
                'project' => $p, 'bytes' => $p->storageBytes(), 'assets' => $p->assets()->count(),
            ])->sortByDesc('bytes'),
            'byType' => $base()->selectRaw('assets.type, sum(asset_versions.size_bytes) as b, count(distinct assets.id) as n')->groupBy('assets.type')->get(),
            'versionBytes' => $base()->whereColumn('asset_versions.id', '!=', 'assets.current_version_id')->sum('asset_versions.size_bytes'),
            'approvedBytes' => $base()->where('assets.status', 'approved')->sum('asset_versions.size_bytes'),
        ]);
    }
}
