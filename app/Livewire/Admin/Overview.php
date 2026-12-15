<?php

namespace App\Livewire\Admin;

use App\Models\AiGeneration;
use App\Models\ModelOverride;
use App\Models\Project;
use App\Models\PrevizWorld;
use App\Services\Ai\FalClient;
use App\Support\Admin\Platform;
use App\Support\Admin\PriceBook;

class Overview extends AdminPage
{
    protected string $page = 'overview';

    protected function with(): array
    {
        $disabled = ModelOverride::where('status', 'disabled')->count();

        return [
            'jobCount' => AiGeneration::count(),
            'worldCount' => PrevizWorld::count(),
            'endpoints' => count(PriceBook::catalogue()) - $disabled,
            'running' => AiGeneration::whereIn('status', ['queued', 'submitted', 'running'])->count(),
            'jobs' => AiGeneration::latest('id')->limit(5)->get(),
            'worlds' => PrevizWorld::latest('id')->limit(4)->get(),
            'projects' => Project::withCount(['shots', 'shots as approved_count' => fn ($q) => $q->where('status', 'approved')])->latest('id')->limit(4)->get(),
            'kill' => Platform::killSwitch(),
            'configured' => FalClient::configured(),
            'failed' => AiGeneration::where('status', 'failed')->where('created_at', '>=', now()->subDay())->count(),
            'disabled' => $disabled,
        ];
    }
}
