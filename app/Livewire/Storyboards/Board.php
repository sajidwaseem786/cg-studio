<?php

namespace App\Livewire\Storyboards;

use App\Models\Project;
use App\Models\Storyboard;
use App\Services\Storyboards\StoryboardService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use RuntimeException;

#[Layout('layouts.app')]
#[Title('Storyboard')]
class Board extends Component
{
    public Project $project;

    public Storyboard $storyboard;

    public string $notice = '';

    // Sequence settings
    public bool $editing = false;

    public string $name = '';

    public string $description = '';

    public array $sceneSelection = [];

    public bool $starterForNew = true;

    public function mount(Project $project, Storyboard $storyboard): void
    {
        $this->authorize('view', $project);
        abort_unless($storyboard->project_id === $project->id, 404);
    }

    public function openSettings(): void
    {
        $this->authorize('update', $this->project);
        $this->resetErrorBag();
        $this->name = $this->storyboard->name;
        $this->description = (string) $this->storyboard->description;
        $this->sceneSelection = array_map('strval', $this->storyboard->scene_numbers ?? []);
        $this->starterForNew = true;
        $this->editing = true;
    }

    public function saveSettings(StoryboardService $s): void
    {
        $this->authorize('update', $this->project);
        $this->resetErrorBag();
        $this->validate([
            'name' => 'required|string|max:120',
            'description' => 'nullable|string|max:2000',
            'sceneSelection' => 'required|array|min:1',
        ], ['sceneSelection.required' => 'Keep at least one scene.', 'sceneSelection.min' => 'Keep at least one scene.']);
        try {
            $r = $s->updateBoard($this->storyboard, $this->name, $this->description, $this->sceneSelection, $this->starterForNew);
        } catch (RuntimeException $e) {
            $this->addError('settings', \App\Support\ProviderText::neutral($e->getMessage()));

            return;
        }
        $this->storyboard->refresh();
        $this->editing = false;
        $this->notice = 'Storyboard settings saved.'
            .($r['added'] ? ' Scenes added: '.implode(', ', $r['added']).'.' : '')
            .($r['removed'] ? ' Scenes removed: '.implode(', ', $r['removed']).' (their panel images stay in the Asset Library).' : '');
    }

    public function deleteBoard(StoryboardService $s)
    {
        $this->authorize('update', $this->project);
        $name = $this->storyboard->name;
        $s->deleteBoard($this->storyboard);
        session()->flash('notice', "Storyboard “{$name}” deleted. Its panel images stay in the Asset Library.");

        return $this->redirectRoute('storyboards.index', $this->project, navigate: true);
    }

    private function panel(int $id)
    {
        $this->authorize('update', $this->project);

        return $this->storyboard->panels()->findOrFail($id);
    }

    public function addPanel(string $scene, StoryboardService $s): void
    {
        $this->authorize('update', $this->project);
        abort_unless(in_array($scene, array_map('strval', $this->storyboard->scene_numbers ?? []), true), 422);
        $p = $s->addPanel($this->storyboard, $scene);
        $this->notice = "Panel {$p->code()} added.";
    }

    public function move(int $id, int $dir, StoryboardService $s): void
    {
        $s->move($this->panel($id), $dir > 0 ? 1 : -1);
    }

    public function duplicate(int $id, StoryboardService $s): void
    {
        $p = $s->duplicate($this->panel($id));
        $this->notice = "Duplicated as {$p->code()}.";
    }

    public function remove(int $id, StoryboardService $s): void
    {
        $p = $this->panel($id);
        $s->delete($p);
        $this->notice = "Panel {$p->code()} removed. Its image stays in the Asset Library.";
    }

    public function renumber(string $scene, StoryboardService $s): void
    {
        $this->authorize('update', $this->project);
        $s->renumber($this->storyboard, $scene);
        $this->notice = 'Shots renumbered.';
    }

    public function sketchMissing(StoryboardService $s): void
    {
        $this->authorize('update', $this->project);
        $n = 0;
        foreach ($this->storyboard->panels()->whereNull('asset_id')->get() as $p) {
            $s->quickSketch($p, auth()->user());
            $n++;
        }
        $this->notice = $n ? "{$n} quick sketches created (free placeholders, not AI)." : 'Every panel already has an image.';
    }

    public function approveBoard(StoryboardService $s): void
    {
        $this->authorize('update', $this->project);
        try {
            $s->approveBoard($this->storyboard, auth()->user());
        } catch (RuntimeException $e) {
            $this->addError('approve', \App\Support\ProviderText::neutral($e->getMessage()));

            return;
        }
        $this->notice = 'Storyboard approved. Its panels are now the reference for shot creation.';
    }

    public function render()
    {
        $panels = $this->storyboard->panels()->with(['asset.currentVersion', 'scene'])->get();
        $scenes = $this->storyboard->analysis?->scenes()->whereIn('number', $this->storyboard->scene_numbers ?? [])->get()->keyBy('number') ?? collect();

        return view('livewire.storyboards.board', [
            'allScenes' => $this->editing ? ($this->storyboard->analysis?->scenes()->orderBy('id')->get() ?? collect()) : collect(),
            'groups' => $panels->groupBy('scene_number'),
            'scenes' => $scenes,
            'panels' => $panels,
            'animatic' => $panels->filter(fn ($p) => $p->asset?->currentVersion)->map(fn ($p) => [
                'src' => route('assets.file', $p->asset->currentVersion), 'code' => $p->code(), 'action' => (string) $p->action,
                'ms' => (int) round(max(0.5, $p->duration_seconds) * 1000),
            ])->values(),
        ]);
    }
}
