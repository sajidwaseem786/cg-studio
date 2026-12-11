<?php

namespace App\Livewire\Director;

use App\Models\Activity;
use App\Models\Project;
use App\Models\SceneExplanation;
use App\Services\CoinWallet;
use App\Support\SceneScopes;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Scene Explanation (V1.40 route scene-explanation): creative intent per sequence / scene / action / shot / asset.
 * Save draft is free; Approve creates a new immutable version. Private notes never enter a brief.
 * "Generate / refine with AI" is a LOCAL template suggestion (5 demo coins from the local ledger) — no AI call.
 */
#[Layout('layouts.app')]
#[Title('Scene Explanation')]
class Explanation extends Component
{
    public Project $project;

    #[Url]
    public string $scene = '';

    #[Url]
    public string $scope = 'scene';

    #[Url]
    public string $target = '';

    public string $mode = 'Hybrid';

    public string $notes = '';

    public string $private = '';

    public bool $quoting = false;

    public string $notice = '';

    public function mount(Project $project): void
    {
        $this->authorize('view', $project);
        $this->project = $project;
        $this->normalise();
        $this->load();
    }

    private function scopes(): SceneScopes
    {
        return new SceneScopes($this->project);
    }

    private function normalise(): void
    {
        $s = $this->scopes()->scene($this->scene);
        $this->scene = (string) ($s?->id ?? '');
        if (! isset(SceneExplanation::SCOPES[$this->scope])) {
            $this->scope = 'scene';
        }
        $t = $this->scopes()->targets($s, $this->scope);
        if (! collect($t)->contains(fn ($x) => $x[0] === $this->target)) {
            $this->target = $t[0][0] ?? '';
        }
    }

    private function key(): string
    {
        return SceneScopes::key($this->scopes()->scene($this->scene), $this->scope, $this->target);
    }

    private function record(): ?SceneExplanation
    {
        return SceneExplanation::where('project_id', $this->project->id)->where('target_key', $this->key())->first();
    }

    private function load(): void
    {
        $r = $this->record();
        $this->mode = $r->mode ?? 'Hybrid';
        $this->notes = (string) ($r->notes ?? '');
        $this->private = (string) ($r->private_notes ?? '');
    }

    public function updated($name): void
    {
        if (in_array($name, ['scene', 'scope', 'target'], true)) {
            if ($name !== 'target') {
                $this->target = '';
            }
            $this->normalise();
            $this->load();
            $this->quoting = false;
        }
    }

    private function persist(array $extra = []): SceneExplanation
    {
        $this->authorize('update', $this->project);
        $this->validate(['notes' => 'nullable|string|max:20000', 'private' => 'nullable|string|max:10000', 'mode' => 'in:Manual,AI generated,Hybrid']);

        return SceneExplanation::updateOrCreate(
            ['project_id' => $this->project->id, 'target_key' => $this->key()],
            array_merge(['scope' => $this->scope, 'mode' => $this->mode, 'notes' => $this->notes, 'private_notes' => $this->private], $extra),
        );
    }

    public function saveDraft(): void
    {
        if ($this->target === '') {
            $this->notice = 'Select a valid scope.';

            return;
        }
        $this->persist();
        $this->notice = 'Draft saved.';
    }

    public function approve(): void
    {
        if ($this->target === '') {
            $this->notice = 'Select a valid scope.';

            return;
        }
        if (trim($this->notes) === '') {
            $this->notice = 'Add explanation notes first.';

            return;
        }
        $r = $this->persist();
        $versions = $r->versions ?? [];
        $v = ['v' => count($versions) + 1, 'text' => $this->notes, 'at' => now()->format('n/j/Y, g:i:s A'), 'mode' => $this->mode];
        $versions[] = $v;
        $r->update(['versions' => $versions, 'approved' => $v]);
        Activity::log($this->project, 'explanation.approved', 'Approved '.SceneExplanation::SCOPES[$this->scope].' explanation v'.$v['v']);
        $this->notice = 'Explanation approved; existing briefs remain unchanged until republished.';
    }

    /** Local suggestion; debits 5 coins only after the quote is confirmed. */
    public function confirmSuggestion(): void
    {
        $this->authorize('update', $this->project);
        $this->quoting = false;
        if (! CoinWallet::spend(auth()->user(), 5, 'Scene explanation assistance', $this->project)) {
            $this->notice = 'Insufficient coins for this assistance.';

            return;
        }
        $s = $this->scopes()->scene($this->scene);
        $base = $this->scopes()->sourceText($s, $this->scope, $this->target, 'description');
        $this->notes = collect([$this->notes, 'Local draft suggestion: '.($base ?: 'Describe the action.').' Clarify emotional intention, timing and continuity; review for spoilers before sharing.'])->filter(fn ($x) => trim($x) !== '')->implode("\n\n");
        $this->notice = 'Local suggestion added (5 demo coins). Not a live AI result — review and edit.';
    }

    public function render()
    {
        $sc = $this->scopes();
        $s = $sc->scene($this->scene);
        $r = $this->record();
        $parent = $this->scope !== 'scene' && $s ? SceneExplanation::where('project_id', $this->project->id)->where('target_key', SceneScopes::key($s, 'scene', (string) $s->id))->first() : null;

        return view('livewire.director.explanation', [
            'scenes' => $sc->scenes(), 'targets' => $sc->targets($s, $this->scope), 'r' => $r, 'parent' => $parent,
        ]);
    }
}
