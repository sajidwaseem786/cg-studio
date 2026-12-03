<?php

namespace App\Livewire\Projects;

use App\Models\Project;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Production Overview')]
class Overview extends Component
{
    public Project $project;

    public function mount(Project $project): void
    {
        abort_unless($project->user_id === auth()->id(), 404);

        $this->project = $project;
    }

    public function setStage(string $stage, string $status): void
    {
        abort_unless($this->project->user_id === auth()->id(), 404);
        abort_unless(array_key_exists($stage, Project::STAGES), 422);
        abort_unless(in_array($status, ['pending', 'approved'], true), 422);

        $this->project->stages()->where('stage', $stage)->firstOrFail()->update([
            'status' => $status,
            'approved_at' => $status === 'approved' ? now() : null,
        ]);
    }

    public function render()
    {
        $this->project->load('stages');

        return view('livewire.projects.overview');
    }
}