<?php

namespace App\Livewire\Characters;

use App\Models\Character;
use App\Models\Project;
use App\Services\Characters\CharacterService;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use RuntimeException;

#[Layout('layouts.app')]
#[Title('Assignments & Assets')]
class Index extends Component
{
    public Project $project;

    #[Url]
    public string $status = '';

    public string $newName = '';

    public string $newRole = 'supporting';

    public string $notice = '';

    public function mount(Project $project): void
    {
        $this->authorize('view', $project);
    }

    public function importFromBreakdown(CharacterService $service): void
    {
        $this->authorize('update', $this->project);
        try {
            $n = $service->importFromAnalysis($this->project);
        } catch (RuntimeException $e) {
            $this->addError('import', \App\Support\ProviderText::neutral($e->getMessage()));

            return;
        }
        $this->notice = $n ? "{$n} characters imported from the approved screenplay breakdown, with their existing reference images." : 'All characters from the breakdown are already here.';
    }

    public function create(CharacterService $service)
    {
        $this->authorize('update', $this->project);
        $this->newName = CharacterService::displayName($this->newName);
        $this->validate([
            'newName' => ['required', 'string', 'max:100', Rule::unique('characters', 'name')->where('project_id', $this->project->id)],
            'newRole' => ['required', Rule::in(array_keys(Character::ROLES))],
        ], [], ['newName' => 'name']);
        $character = $service->create($this->project, $this->newName, $this->newRole);

        return $this->redirectRoute('characters.show', [$this->project, $character], navigate: true);
    }

    public function render()
    {
        $approved = $this->project->approvedAnalysis;
        $existing = $this->project->characters()->pluck('name')->map(fn ($n) => mb_strtoupper($n))->all();

        return view('livewire.characters.index', [
            'characters' => $this->project->characters()
                ->when(array_key_exists($this->status, Character::STATUSES), fn ($q) => $q->where('status', $this->status))
                ->with(['references.asset.currentVersion', 'looks'])->get(),
            'analysis' => $approved,
            'toImport' => $approved ? $approved->characters()->where('included', true)->get()->reject(fn ($c) => in_array($c->name, $existing, true))->count() : 0,
        ]);
    }
}
