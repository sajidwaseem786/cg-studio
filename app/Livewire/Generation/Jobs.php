<?php

namespace App\Livewire\Generation;

use App\Models\AiGeneration;
use App\Models\PerformanceCapture;
use App\Models\Project;
use App\Models\Shot;
use App\Models\ShotAudioTrack;
use App\Services\Ai\FalClient;
use App\Services\Generation\GenerationService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use RuntimeException;

/** Video Generation Job Queue: every AI job of the project with progress, errors, cost, retry and cancel. */
#[Layout('layouts.app')]
#[Title('Job queue')]
class Jobs extends Component
{
    use WithPagination;

    public Project $project;

    #[Url]
    public string $status = '';

    #[Url]
    public string $purpose = '';

    public string $notice = '';

    public function mount(Project $project): void
    {
        $this->authorize('view', $project);
    }

    public function paginationView(): string
    {
        return 'partials.pagination';
    }

    public function updating($name): void
    {
        if (in_array($name, ['status', 'purpose'], true)) {
            $this->resetPage();
        }
    }

    public function retry(int $id, GenerationService $s): void
    {
        $this->authorize('update', $this->project);
        $this->resetErrorBag();
        try {
            $s->retry(AiGeneration::where('project_id', $this->project->id)->findOrFail($id), auth()->user());
            $this->notice = "Job #{$id} retried.";
        } catch (RuntimeException $e) {
            $this->addError('jobs', $e->getMessage());
        }
    }

    public function cancel(int $id, GenerationService $s, FalClient $fal): void
    {
        $this->authorize('update', $this->project);
        $s->cancel(AiGeneration::where('project_id', $this->project->id)->findOrFail($id), $fal);
        $this->notice = "Job #{$id} cancelled.";
    }

    public function render()
    {
        $base = AiGeneration::where('project_id', $this->project->id);
        $jobs = (clone $base)->with('subject')->when($this->status, fn ($q) => $q->where('status', $this->status))
            ->when($this->purpose, fn ($q) => $q->where('purpose', $this->purpose))->latest('id')->paginate(20);
        foreach ($jobs as $j) {
            $s = $j->subject;
            $j->subjectLabel = match (true) {
                $s instanceof Shot => $s->code(),
                $s instanceof ShotAudioTrack => $s->shot?->code().' · '.$s->character_name,
                $s instanceof PerformanceCapture => $s->shot?->code().' · performance',
                $s instanceof \App\Models\BridgeShot => 'Bridge · '.$s->label(),
                $s !== null && isset($s->name) => $s->name,
                default => '',
            };
        }

        return view('livewire.generation.jobs', [
            'jobs' => $jobs,
            'running' => (clone $base)->whereIn('status', ['queued', 'submitted', 'running'])->exists(),
            'totals' => [
                'all' => (clone $base)->count(), 'running' => (clone $base)->whereIn('status', ['queued', 'submitted', 'running'])->count(),
                'completed' => (clone $base)->where('status', 'completed')->count(), 'failed' => (clone $base)->where('status', 'failed')->count(),
                'cost' => (float) (clone $base)->where('status', 'completed')->sum('estimated_cost'),
                'pending_cost' => (float) (clone $base)->whereIn('status', ['queued', 'submitted', 'running'])->sum('estimated_cost'),
            ],
        ]);
    }
}
