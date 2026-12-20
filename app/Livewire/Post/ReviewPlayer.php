<?php

namespace App\Livewire\Post;

use App\Models\BridgeShot;
use App\Models\Project;
use App\Models\ReviewComment;
use App\Models\Shot;
use App\Services\Generation\GenerationService;
use App\Services\Post\ReviewService;
use App\Services\Post\Timeline;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use RuntimeException;

/** Shot Review Player: watch any take, leave time-coded notes, approve / reject / request changes / regenerate. */
#[Layout('layouts.app')]
#[Title('Review player')]
class ReviewPlayer extends Component
{
    public Project $project;

    public ?Shot $shot = null;

    public ?BridgeShot $bridge = null;

    public ?int $versionId = null;

    public string $body = '';

    public string $timecode = '';

    public string $kind = 'comment';

    public string $decisionNote = '';

    public string $notice = '';

    public function mount(Project $project, ?Shot $shot = null, ?BridgeShot $bridge = null): void
    {
        $this->authorize('view', $project);
        // Livewire hands an empty model (not null) for the route parameter that is absent.
        $this->shot = $shot?->exists ? $shot : null;
        $this->bridge = $bridge?->exists ? $bridge : null;
        [$shot, $bridge] = [$this->shot, $this->bridge];
        abort_if(($shot && $shot->project_id !== $project->id) || ($bridge && $bridge->project_id !== $project->id) || (! $shot && ! $bridge), 404);
        $this->versionId = $this->subject()->videoAsset?->current_version_id;
    }

    private function subject(): Shot|BridgeShot
    {
        return $this->shot ?? $this->bridge;
    }

    public function showVersion(int $id): void
    {
        $a = $this->subject()->videoAsset;
        $this->versionId = $a?->versions()->whereKey($id)->exists() ? $id : $a?->current_version_id;
    }

    /** Makes the shown take current, so the decision applies to it. */
    public function makeCurrent(GenerationService $g): void
    {
        $this->authorize('update', $this->project);
        $a = $this->subject()->videoAsset;
        if ($a && $this->versionId && $this->versionId !== $a->current_version_id) {
            $g->useVersion($a, $this->versionId);
            $this->notice = 'This take is now the current take.';
        }
    }

    public function addComment(ReviewService $s): void
    {
        $this->authorize('update', $this->project);
        $s->comment($this->subject(), auth()->user(), ['body' => $this->body, 'timecode' => $this->timecode === '' ? null : $this->timecode, 'kind' => $this->kind]);
        $this->reset('body', 'timecode');
        $this->kind = 'comment';
        $this->notice = 'Note added.';
    }

    public function resolveComment(int $id, bool $resolved, ReviewService $s): void
    {
        $this->authorize('update', $this->project);
        $s->resolve(ReviewComment::where('project_id', $this->project->id)->findOrFail($id), $resolved);
    }

    public function decide(string $status, ReviewService $s)
    {
        $this->authorize('update', $this->project);
        $this->resetErrorBag();
        try {
            $this->makeCurrent(app(GenerationService::class));
            $s->decide($this->subject(), auth()->user(), $status, $this->decisionNote ?: null);
            $this->decisionNote = '';
            $this->notice = 'Take '.str_replace('_', ' ', $status).'.';
        } catch (RuntimeException $e) {
            $this->addError('decision', \App\Support\ProviderText::neutral($e->getMessage()));
        }
    }

    /** Records the request and opens the place where a new take is made. */
    public function regenerate(ReviewService $s)
    {
        $this->authorize('update', $this->project);
        $s->comment($this->subject(), auth()->user(), ['body' => $this->decisionNote ?: 'Regenerate this take.', 'kind' => 'regenerate', 'timecode' => null]);

        return $this->redirect(ReviewService::regenerateUrl($this->subject()), navigate: true);
    }

    public function render(Timeline $t)
    {
        $m = $this->subject();
        $m->load(['videoAsset.versions.generation', 'videoAsset.currentVersion']);
        $asset = $m->videoAsset;
        $entries = $t->entries($this->project)->values();
        $i = $entries->search(fn ($e) => $e['model']::class === $m::class && $e['model']->id === $m->id);
        $url = fn ($e) => $e ? ($e['type'] === 'shot' ? route('post.review.shot', [$this->project, $e['model']]) : route('post.review.bridge', [$this->project, $e['model']])) : null;

        return view('livewire.post.review-player', [
            'm' => $m,
            'asset' => $asset,
            'shown' => $asset?->versions->firstWhere('id', $this->versionId) ?? $asset?->currentVersion,
            'comments' => $m->reviewComments()->with(['user', 'version'])->get(),
            'prev' => $i !== false && $i > 0 ? $url($entries[$i - 1]) : null,
            'next' => $i !== false && $i < $entries->count() - 1 ? $url($entries[$i + 1]) : null,
            'position' => $i === false ? null : [$i + 1, $entries->count()],
        ]);
    }
}
