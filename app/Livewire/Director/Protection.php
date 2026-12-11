<?php

namespace App\Livewire\Director;

use App\Models\Activity;
use App\Models\BriefContextRequest;
use App\Models\DepartmentBrief;
use App\Models\Project;
use App\Models\SceneExplanation;
use App\Services\CoinWallet;
use App\Support\SceneScopes;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Story Protection & Department Briefs (V1.40 route story-protection, "Don't Spoil the Story").
 * Director chooses which fields a department receives, reviews each excerpt and publishes a versioned brief.
 * Requires a paid (simulated) collaboration plan. Briefs are not yet delivered to other accounts —
 * real multi-user access control is a later phase.
 */
#[Layout('layouts.app')]
#[Title('Story Protection & Department Briefs')]
class Protection extends Component
{
    public Project $project;

    #[Url]
    public string $scene = '';

    #[Url]
    public string $scope = 'scene';

    #[Url]
    public string $target = '';

    public int $dept = 0;

    public string $member = '';

    public array $allowed = [];

    public array $draft = [];

    public ?string $quoting = null;

    /** null | 'draft' | brief id */
    public $preview = null;

    public string $contextText = '';

    public string $notice = '';

    public function mount(Project $project): void
    {
        $this->authorize('update', $project);
        $this->project = $project;
        $this->allowed = DepartmentBrief::DEPARTMENTS[0][1];
        $this->normalise();
    }

    private function sc(): SceneScopes
    {
        return new SceneScopes($this->project);
    }

    private function normalise(): void
    {
        $s = $this->sc()->scene($this->scene);
        $this->scene = (string) ($s?->id ?? '');
        if (! isset(SceneExplanation::SCOPES[$this->scope])) {
            $this->scope = 'scene';
        }
        $t = $this->sc()->targets($s, $this->scope);
        if (! collect($t)->contains(fn ($x) => $x[0] === $this->target)) {
            $this->target = $t[0][0] ?? '';
        }
    }

    public function updated($name): void
    {
        if (in_array($name, ['scene', 'scope', 'target'], true)) {
            if ($name !== 'target') {
                $this->target = '';
            }
            $this->normalise();
            $this->draft = [];
        } elseif ($name === 'dept') {
            $this->dept = max(0, min(count(DepartmentBrief::DEPARTMENTS) - 1, (int) $this->dept));
            $this->allowed = DepartmentBrief::DEPARTMENTS[$this->dept][1];
            $this->draft = [];
        } elseif (str_starts_with($name, 'allowed')) {
            $this->allowed = array_values(array_intersect(array_keys(DepartmentBrief::FIELDS), $this->allowed));
        }
    }

    public function toggleProtect(): void
    {
        $this->project->update(['protect_story' => ! $this->project->protect_story]);
    }

    private function fill_(): void
    {
        $s = $this->sc()->scene($this->scene);
        $this->draft = [];
        foreach ($this->allowed as $k) {
            $this->draft[$k] = $this->sc()->sourceText($s, $this->scope, $this->target, $k);
        }
        $this->draft['explanation'] = '';
    }

    public function fillBrief(): void
    {
        if ($this->target === '') {
            $this->notice = 'Choose a valid assignment scope.';

            return;
        }
        $this->fill_();
    }

    public function confirmAiBrief(): void
    {
        $this->quoting = null;
        if (! CoinWallet::spend(auth()->user(), 5, 'Department brief assistance', $this->project)) {
            $this->notice = 'Insufficient coins for this assistance.';

            return;
        }
        $this->fill_();
        $this->notice = 'Local draft prepared (5 demo coins). Not a live AI result — review every excerpt.';
    }

    private function explanation(): ?SceneExplanation
    {
        $s = $this->sc()->scene($this->scene);

        return SceneExplanation::where('project_id', $this->project->id)->where('target_key', SceneScopes::key($s, $this->scope, $this->target))->first();
    }

    public function copyExplanation(): void
    {
        if (! in_array('explanation', $this->allowed, true)) {
            $this->notice = 'Authorize the explanation field first.';

            return;
        }
        $this->draft['explanation'] = $this->explanation()?->approved['text'] ?? '';
    }

    private function make(): array
    {
        $data = collect($this->allowed)->mapWithKeys(fn ($k) => [$k => trim((string) ($this->draft[$k] ?? ''))])->filter(fn ($v) => $v !== '')->all();
        $label = collect($this->sc()->targets($this->sc()->scene($this->scene), $this->scope))->firstWhere(0, $this->target)[1] ?? $this->target;

        return ['dept' => DepartmentBrief::DEPARTMENTS[$this->dept][0], 'member' => trim($this->member), 'data' => $data, 'label' => $label];
    }

    public function publish(): void
    {
        $this->validate(['member' => 'required|string|max:120', 'draft.*' => 'nullable|string|max:10000'], [], ['member' => 'assigned member']);
        if (! CoinWallet::paid(auth()->user()) || $this->target === '') {
            $this->notice = 'Choose a valid assignment and member.';

            return;
        }
        $b = $this->make();
        if (! $b['data']) {
            $this->notice = 'Add reviewed information.';

            return;
        }
        $s = $this->sc()->scene($this->scene);
        $prev = DepartmentBrief::where(['project_id' => $this->project->id, 'member' => $b['member'], 'department' => $b['dept'], 'scope' => $this->scope, 'target' => $this->target])->first();
        $brief = DepartmentBrief::create([
            'project_id' => $this->project->id, 'scene_key' => $this->scene, 'scene_rev' => $this->sc()->rev($s), 'scope' => $this->scope,
            'target' => $this->target, 'target_label' => $b['label'], 'department' => $b['dept'], 'member' => $b['member'],
            'data' => $b['data'], 'version' => $prev ? $prev->version + 1 : 1,
        ]);
        $prev?->delete();
        Activity::log($this->project, 'brief.published', "Published {$b['dept']} brief v{$brief->version} for {$b['member']}");
        $this->notice = 'Brief published.';
    }

    public function withdraw(int $id): void
    {
        DepartmentBrief::where('project_id', $this->project->id)->whereKey($id)->delete();
    }

    public function sendContextRequest(): void
    {
        $b = DepartmentBrief::where('project_id', $this->project->id)->find($this->preview);
        $this->validate(['contextText' => 'required|string|max:2000'], [], ['contextText' => 'request']);
        if (! $b) {
            return;
        }
        BriefContextRequest::create(['project_id' => $this->project->id, 'department_brief_id' => $b->id, 'member' => $b->member, 'text' => trim($this->contextText)]);
        $this->contextText = '';
        $this->preview = null;
        $this->notice = 'Context request recorded.';
    }

    public function decide(int $id, bool $ok): void
    {
        BriefContextRequest::where('project_id', $this->project->id)->whereKey($id)->update(['status' => $ok ? 'Approved for director review' : 'Declined']);
    }

    public function render()
    {
        $sc = $this->sc();
        $s = $sc->scene($this->scene);
        $briefs = DepartmentBrief::where('project_id', $this->project->id)->latest('id')->get();
        $revs = $sc->scenes()->mapWithKeys(fn ($x) => [(string) $x->id => $sc->rev($x)]);
        $shown = $this->preview === 'draft' ? $this->make() + ['published' => false, 'scope' => $this->scope]
            : (($b = $briefs->firstWhere('id', (int) $this->preview)) ? ['dept' => $b->department, 'member' => $b->member, 'data' => $b->data, 'label' => $b->target_label, 'published' => true, 'scope' => $b->scope] : null);

        return view('livewire.director.protection', [
            'paid' => CoinWallet::paid(auth()->user()),
            'scenes' => $sc->scenes(), 'targets' => $sc->targets($s, $this->scope), 'exp' => $this->explanation(),
            'briefs' => $briefs, 'revs' => $revs, 'shown' => $shown,
            'requests' => BriefContextRequest::where('project_id', $this->project->id)->latest('id')->get(),
        ]);
    }
}
