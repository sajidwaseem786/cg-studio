<?php

namespace App\Livewire\Storyboards;

use App\Models\Project;
use App\Services\Storyboards\StoryboardService;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use RuntimeException;

#[Layout('layouts.app')]
#[Title('Storyboard & Animatic')]
class Index extends Component
{
    public Project $project;

    public string $name = 'Sequence 01';

    public array $scenes = [];

    public bool $starter = true;

    public string $notice = '';

    public function mount(Project $project): void
    {
        $this->authorize('view', $project);
        $this->scenes = $project->approvedAnalysis?->scenes()->pluck('number')->map(fn ($n) => (string) $n)->all() ?? [];
        $this->notice = (string) session('notice', '');
        $taken = $project->storyboards()->pluck('name')->all();
        $n = count($taken) + 1;
        while (in_array($this->name = 'Sequence '.str_pad((string) $n, 2, '0', STR_PAD_LEFT), $taken, true)) {
            $n++;
        }
    }

    public function create(StoryboardService $service)
    {
        $this->authorize('update', $this->project);
        $this->name = trim($this->name);
        $this->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('storyboards', 'name')->where('project_id', $this->project->id)],
            'scenes' => ['required', 'array', 'min:1'],
        ], [], ['scenes' => 'scenes']);
        try {
            $board = $service->createFromBreakdown($this->project, $this->name, $this->scenes, $this->starter);
        } catch (RuntimeException $e) {
            $this->addError('create', \App\Support\ProviderText::neutral($e->getMessage()));

            return null;
        }

        return $this->redirectRoute('storyboards.board', [$this->project, $board], navigate: true);
    }

    public function render()
    {
        return view('livewire.storyboards.index', [
            'boards' => $this->project->storyboards()->with(['panels.asset.currentVersion'])->get(),
            'analysis' => $this->project->approvedAnalysis?->load('scenes'),
        ]);
    }
}
