<?php

namespace App\Livewire\Generation;

use App\Models\AiGeneration;
use App\Models\Project;
use App\Services\Generation\GenerationService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Generation Setup: every shot with its readiness, latest take and audio state. */
#[Layout('layouts.app')]
#[Title('Final Video')]
class Index extends Component
{
    public Project $project;

    public function mount(Project $project): void
    {
        $this->authorize('view', $project);
    }

    public function render()
    {
        $shots = $this->project->shots()->with(['storyboard', 'startFrame', 'endFrame', 'videoAsset.currentVersion', 'audioTracks.asset', 'panel.asset.currentVersion'])->get();
        $jobs = AiGeneration::where('project_id', $this->project->id);

        return view('livewire.generation.index', [
            'shots' => $shots,
            'running' => (clone $jobs)->whereIn('status', ['queued', 'submitted', 'running'])->count(),
            'failed' => (clone $jobs)->where('status', 'failed')->count(),
            'spent' => (float) (clone $jobs)->where('status', 'completed')->sum('estimated_cost'),
            'prices' => collect(['video_models', 'voice_models', 'performance_models', 'models'])
                ->flatMap(fn ($g) => collect(GenerationService::models($g))->map(fn ($m, $id) => ['label' => $m['label'] ?? $id, 'priced' => GenerationService::estimate($m, 1, $m['resolutions'][0] ?? null) !== null])->values()),
        ]);
    }
}
