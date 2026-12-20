<?php

namespace App\Livewire\Environments;

use App\Models\Environment;
use App\Models\Project;
use App\Services\Environments\EnvironmentService;
use App\Services\Screenplay\ProductionMapper;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** V1.41.2 AM-022 / AM-028 / AM-030: project environments (ENV-001 …), created from settings or the approved screenplay. */
#[Layout('layouts.app')]
#[Title('Environments')]
class Index extends Component
{
    public Project $project;

    public string $name = '';

    public string $description = '';

    public array $settings = [];

    public string $search = '';

    public ?array $review = null;

    public string $notice = '';

    public function mount(Project $project): void
    {
        $this->authorize('view', $project);
    }

    public function create(EnvironmentService $svc)
    {
        $this->authorize('update', $this->project);
        $this->validate(['name' => 'required|max:150', 'description' => 'nullable|max:3000', 'settings.*' => 'nullable|string|max:300']);
        $env = $svc->create(auth()->user(), $this->project, $this->name, $this->description ?: null, $this->settings);

        return $this->redirect(route('environments.show', [$this->project, $env]), navigate: true);
    }

    /** AM-030: dry run first — the change review lists what would be created, filled or kept. */
    public function reviewScreenplay(ProductionMapper $mapper): void
    {
        $this->authorize('update', $this->project);
        $a = $this->project->approvedAnalysis;
        try {
            $this->review = $a ? $mapper->review($a) : null;
            $this->notice = $a ? (count($this->review) ? '' : 'Everything already matches the approved screenplay.') : 'Approve a screenplay breakdown first.';
        } catch (\RuntimeException $e) {
            $this->notice = $e->getMessage();
        }
    }

    public function applyScreenplay(ProductionMapper $mapper): void
    {
        $this->authorize('update', $this->project);
        $d = $mapper->apply($this->project->approvedAnalysis, auth()->user());
        $this->review = null;
        $this->notice = "Loaded from the screenplay: {$d['created']} created, {$d['filled']} filled, {$d['updated']} updated, {$d['kept']} kept (manual or approved values are never replaced).";
    }

    public function render()
    {
        $envs = Environment::where('project_id', $this->project->id)->with('master')->withCount('views')
            ->when($this->search !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', "%{$this->search}%")->orWhere('display_code', 'like', "%{$this->search}%")))
            ->orderBy('display_code')->get();

        return view('livewire.environments.index', ['envs' => $envs, 'props' => \App\Models\Prop::where('project_id', $this->project->id)->orderBy('display_code')->get()]);
    }
}
