<?php

namespace App\Livewire\Projects;

use App\Models\CoinTransaction;
use App\Models\Project;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Spending Watch (V1.40 route 11): single-pass benchmark = asset counts × illustrative coin prices,
 * compared with actual spending. Counts default to the project's real asset counts; actual spending
 * defaults to coins debited for this project in the local ledger. Inputs are saved on the project.
 */
#[Layout('layouts.app')]
#[Title('Spending Watch')]
class Spending extends Component
{
    public Project $project;

    public array $rows = [];

    public $actual = 0;

    public function mount(Project $project): void
    {
        $this->authorize('view', $project);
        $this->project = $project;
        $counts = $project->assets()->selectRaw('type, count(*) c')->groupBy('type')->pluck('c', 'type');
        $saved = $project->spending_estimate ?? [];
        $this->rows = $saved['rows'] ?? [
            'image' => ['label' => 'Images', 'count' => (int) ($counts['image'] ?? 0), 'unit' => 8],
            'audio' => ['label' => 'Audio', 'count' => (int) ($counts['audio'] ?? 0), 'unit' => 4],
            'video' => ['label' => 'Videos', 'count' => (int) ($counts['video'] ?? 0), 'unit' => 24],
        ];
        $this->actual = $saved['actual'] ?? $this->ledgerSpend();
    }

    private function ledgerSpend(): int
    {
        return (int) -CoinTransaction::where('project_id', $this->project->id)->where('amount', '<', 0)->whereIn('kind', ['Generation', 'Team generation'])->sum('amount');
    }

    public function updated($name): void
    {
        $this->validate(['rows.*.count' => 'integer|min:0|max:100000', 'rows.*.unit' => 'integer|min:0|max:100000', 'actual' => 'integer|min:0|max:100000000']);
        if ($this->project->user_id === auth()->id()) {
            $this->project->update(['spending_estimate' => ['rows' => $this->rows, 'actual' => (int) $this->actual]]);
        }
    }

    public function useLedger(): void
    {
        $this->actual = $this->ledgerSpend();
        $this->updated('actual');
    }

    public function render()
    {
        $bench = collect($this->rows)->sum(fn ($r) => (int) $r['count'] * (int) $r['unit']);
        $actual = (int) $this->actual;

        return view('livewire.projects.spending', [
            'bench' => $bench, 'actualN' => $actual, 'variance' => $actual - $bench, 'ledger' => $this->ledgerSpend(),
            'pct' => $bench > 0 ? min(100, round($actual / $bench * 100)) : ($actual > 0 ? 100 : 0),
        ]);
    }
}
