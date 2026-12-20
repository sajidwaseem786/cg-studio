<?php

namespace App\Livewire\Shots;

use App\Models\Project;
use App\Models\Shot;
use App\Services\Shots\ShotService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use RuntimeException;

/** Scene & Shot Planner: the production shot list, grouped by sequence and scene. */
#[Layout('layouts.app')]
#[Title('Scene Workspace')]
class Planner extends Component
{
    public Project $project;

    public string $notice = '';

    public bool $includeUnapproved = false;

    public string $newScene = '';

    public string $newSequence = '';

    public function mount(Project $project): void
    {
        $this->authorize('view', $project);
        $this->notice = (string) session('notice', '');
        $this->newScene = (string) ($project->approvedAnalysis?->scenes()->value('number') ?? '1');
    }

    private function shot(int $id): Shot
    {
        $this->authorize('update', $this->project);

        return $this->project->shots()->findOrFail($id);
    }

    public function import(ShotService $s): void
    {
        $this->authorize('update', $this->project);
        $this->resetErrorBag();
        try {
            $n = $s->importFromStoryboards($this->project, ! $this->includeUnapproved);
        } catch (RuntimeException $e) {
            $this->addError('import', \App\Support\ProviderText::neutral($e->getMessage()));

            return;
        }
        $this->notice = $n ? "{$n} shots created from the storyboard panels. Each keeps its panel as the visual reference."
            : 'Every storyboard panel already has a shot. Nothing new to add.';
    }

    public function add(ShotService $s): void
    {
        $this->authorize('update', $this->project);
        $this->resetErrorBag();
        $this->validate(['newScene' => ['required', 'string', 'max:10', 'regex:/^[0-9]+[A-Za-z]?$/']], [], ['newScene' => 'scene']);
        try {
            $shot = $s->create($this->project, strtoupper($this->newScene), $this->newSequence !== '' ? (int) $this->newSequence : null);
        } catch (RuntimeException $e) {
            $this->addError('newScene', \App\Support\ProviderText::neutral($e->getMessage()));

            return;
        }
        $this->notice = "Shot {$shot->code()} added. Open it to set the camera, frames and lighting.";
    }

    public function move(int $id, int $dir, ShotService $s): void
    {
        $s->move($this->shot($id), $dir);
    }

    public function duplicate(int $id, ShotService $s): void
    {
        $copy = $s->duplicate($this->shot($id));
        $this->notice = "Duplicated as {$copy->code()}.";
    }

    public function remove(int $id, ShotService $s): void
    {
        $shot = $this->shot($id);
        $code = $shot->code();
        $s->delete($shot);
        $this->notice = "Shot {$code} deleted. Its frames stay in the Asset Library.";
    }

    public function renumber(string $scene, ShotService $s): void
    {
        $this->authorize('update', $this->project);
        $s->renumber($this->project, $scene);
        $this->notice = 'Shots renumbered 1, 2, 3… in their current order.';
    }

    public function render()
    {
        $shots = $this->project->shots()->with(['storyboard', 'scene', 'panel.asset.currentVersion', 'startFrame.currentVersion', 'endFrame.currentVersion'])->get();
        $boards = $this->project->storyboards()->withCount('panels')->get();
        $imported = $shots->pluck('storyboard_panel_id')->filter()->all();
        $waiting = $boards->sum(fn ($b) => $b->panels()->whereNotIn('id', $imported)->count());

        return view('livewire.shots.planner', [
            // Sequence → scene → shots, in shot order.
            'groups' => $shots->groupBy(fn ($s) => (string) ($s->storyboard_id ?? 0))->map(fn ($g) => $g->groupBy('scene_number')),
            'shots' => $shots,
            'boards' => $boards,
            'waiting' => $waiting,
            'analysis' => $this->project->approvedAnalysis,
            'scenes' => $this->project->approvedAnalysis?->scenes()->get() ?? collect(),
            'bridgeCount' => $boards->filter(fn ($b) => $shots->where('storyboard_id', $b->id)->isNotEmpty())->count() - 1,
        ]);
    }
}
