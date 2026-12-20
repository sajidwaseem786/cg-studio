<?php

namespace App\Livewire\Generation;

use App\Models\AiGeneration;
use App\Models\PerformanceCapture;
use App\Models\Project;
use App\Models\Shot;
use App\Models\ShotAudioTrack;
use App\Services\Ai\FalClient;
use App\Services\Generation\GenerationService;
use App\Services\History\HistoryService;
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

    // V1.41 AM-017: search by Job ID, month and model; project history retention and Delete All.
    #[Url]
    public string $jobId = '';

    #[Url]
    public string $month = '';

    #[Url]
    public string $model = '';

    public ?array $deletePreview = null;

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
        if (in_array($name, ['status', 'purpose', 'jobId', 'month', 'model'], true)) {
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
            $this->addError('jobs', \App\Support\ProviderText::neutral($e->getMessage()));
        }
    }

    public function cancel(int $id, GenerationService $s, FalClient $fal): void
    {
        $this->authorize('update', $this->project);
        $s->cancel(AiGeneration::where('project_id', $this->project->id)->findOrFail($id), $fal);
        $this->notice = "Job #{$id} cancelled.";
    }

    public function setAuto(bool $on, HistoryService $h): void
    {
        $h->setAutoDelete(auth()->user(), $this->project, $on);
        $this->notice = $on ? 'Automatic deletion is ON: eligible job history older than five years is removed.' : 'Automatic deletion is OFF for this project history.';
    }

    public function previewDeleteAll(HistoryService $h): void
    {
        $this->deletePreview = $h->deleteAll(auth()->user(), $this->project, true);
    }

    public function deleteAll(HistoryService $h): void
    {
        if (! $this->deletePreview) {
            return;
        }
        $r = $h->deleteAll(auth()->user(), $this->project, false);
        $this->deletePreview = null;
        $this->resetPage();
        $this->notice = "Deleted {$r['deleted']} history record(s). {$r['protected']} active or pending job(s) were kept. Media, coins and audit records were not changed.";
    }

    public function render(HistoryService $h)
    {
        $base = AiGeneration::where('project_id', $this->project->id)->inHistory();
        $jobs = $h->filtered(auth()->user(), $this->project, ['id' => $this->jobId, 'month' => $this->month, 'model' => $this->model])
            ->with('subject')->when($this->status, fn ($q) => $q->where('status', $this->status))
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
            'groups' => HistoryService::groups($jobs->getCollection()),
            'auto' => $h->autoDelete(auth()->user(), $this->project),
            'canManage' => auth()->user()->can('update', $this->project),
            'models' => (clone $base)->distinct()->orderBy('model')->pluck('model'),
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
