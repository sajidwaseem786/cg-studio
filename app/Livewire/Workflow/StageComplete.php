<?php

namespace App\Livewire\Workflow;

use App\Models\Project;
use App\Services\Workflow\Readiness;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * V1.41.2 AM-031: "Complete stage & continue" — distinct from the previous / next menu links. It validates
 * permission and readiness from real production data; when something is missing it lists it with a direct link.
 * It never approves work, releases shots, generates or spends coins.
 */
class StageComplete extends Component
{
    #[Locked]
    public Project $project;

    #[Locked]
    public string $stage;

    public bool $open = false;

    public ?string $error = null;

    public ?string $done = null;

    public function mount(Project $project, string $stage): void
    {
        abort_unless(auth()->user()?->can('view', $project) && isset(Readiness::STAGES[$stage]), 404);
        $this->project = $project;
        $this->stage = $stage;
    }

    public function complete()
    {
        $this->error = $this->done = null;
        try {
            $r = Readiness::for($this->project, auth()->user())->complete($this->stage);
        } catch (\RuntimeException $e) {
            $this->error = $e->getMessage();
            $this->open = true;

            return null;
        }
        if (! $r['completed']) {
            $this->open = true;

            return null;
        }
        session()->flash('status', 'Stage '.$r['result']['number'].' '.$r['result']['name'].' completed.');

        return $r['next'] ? $this->redirect($r['next'], navigate: true) : null;
    }

    public function render()
    {
        return view('livewire.workflow.stage-complete', ['r' => Readiness::for($this->project, auth()->user())->stage($this->stage)]);
    }
}
