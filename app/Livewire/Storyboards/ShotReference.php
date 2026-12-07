<?php

namespace App\Livewire\Storyboards;

use App\Models\Asset;
use App\Models\Project;
use App\Models\Storyboard;
use App\Models\StoryboardPanel;
use App\Services\Ai\StoryboardImageGenerator;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Shot Reference View: the storyboard panel stays visible next to the shot's start/end frames (Module 5). */
#[Layout('layouts.app')]
#[Title('Shot reference')]
class ShotReference extends Component
{
    public Project $project;

    public Storyboard $storyboard;

    public StoryboardPanel $panel;

    public function mount(Project $project, Storyboard $storyboard, StoryboardPanel $panel): void
    {
        $this->authorize('view', $project);
        abort_unless($storyboard->project_id === $project->id && $panel->storyboard_id === $storyboard->id, 404);
    }

    public function render()
    {
        $panels = $this->storyboard->panels()->get(['id', 'position'])->values();
        $i = $panels->search(fn ($p) => $p->id === $this->panel->id);
        $this->panel->load('asset.currentVersion');

        return view('livewire.storyboards.shot-reference', [
            'prev' => $i > 0 ? $panels[$i - 1] : null,
            'next' => $i !== false && $i < $panels->count() - 1 ? $panels[$i + 1] : null,
            'shot' => \App\Models\Shot::with(['startFrame.currentVersion', 'endFrame.currentVersion'])->where('storyboard_panel_id', $this->panel->id)->first(),
            'characterRefs' => Asset::with('currentVersion')->whereIn('id', app(StoryboardImageGenerator::class)->characterReferenceIds($this->panel))->get(),
        ]);
    }
}
