<?php

namespace App\Livewire\Post;

use App\Models\Project;
use App\Models\UpscaleJob;
use App\Services\Ai\FalClient;
use App\Services\Generation\GenerationService;
use App\Services\Post\UpscaleService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use RuntimeException;

/** Upscaling Job Monitor: progress per job and per clip, errors, pause / resume / cancel. Updates by itself. */
#[Layout('layouts.app')]
#[Title('Upscaling jobs')]
class UpscaleJobs extends Component
{
    public Project $project;

    #[Url]
    public ?int $job = null;

    #[Url]
    public string $items = '';

    public string $notice = '';

    public function mount(Project $project): void
    {
        $this->authorize('view', $project);
        $this->job ??= $project->upscaleJobs()->value('id');
    }

    private function find(int $id): UpscaleJob
    {
        return UpscaleJob::where('project_id', $this->project->id)->findOrFail($id);
    }

    public function pause(int $id, UpscaleService $s): void
    {
        $this->authorize('update', $this->project);
        $s->pause($this->find($id));
        $this->notice = "Upscale #{$id} paused. Clips already sent will finish and are kept.";
    }

    public function resume(int $id, UpscaleService $s): void
    {
        $this->authorize('update', $this->project);
        $this->resetErrorBag();
        try {
            $s->resume($this->find($id));
            $this->notice = "Upscale #{$id} resumed.";
        } catch (RuntimeException $e) {
            $this->addError('jobs', \App\Support\ProviderText::neutral($e->getMessage()));
        }
    }

    public function cancel(int $id, UpscaleService $s, GenerationService $g, FalClient $fal): void
    {
        $this->authorize('update', $this->project);
        $s->cancel($this->find($id), $g, $fal);
        $this->notice = "Upscale #{$id} cancelled. Finished clips are kept.";
    }

    /** Checks the job now (also what the watchdog does every minute). */
    public function nudge(int $id, UpscaleService $s): void
    {
        $this->authorize('update', $this->project);
        $s->advance($this->find($id));
        $this->notice = "Upscale #{$id} checked.";
    }

    public function render()
    {
        $jobs = $this->project->upscaleJobs()->limit(30)->get();
        $current = $this->job ? $jobs->firstWhere('id', $this->job) ?? UpscaleJob::where('project_id', $this->project->id)->find($this->job) : null;
        $items = $current?->items()->with(['resultVersion', 'sourceVersion', 'generation'])
            ->when($this->items !== '', fn ($q) => $q->where('status', $this->items))->get();

        return view('livewire.post.upscale-jobs', [
            'jobs' => $jobs,
            'current' => $current,
            'itemRows' => $items ?? collect(),
            'active' => $jobs->contains(fn ($j) => $j->isActive()),
            'spent' => $current ? (float) $current->items()->where('status', 'completed')->sum('estimated_cost') : 0,
            'concurrency' => (int) config('cgstudio.upscale.concurrency'),
        ]);
    }
}
