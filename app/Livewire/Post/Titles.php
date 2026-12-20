<?php

namespace App\Livewire\Post;

use App\Models\AiGeneration;
use App\Models\Project;
use App\Models\TitleAnimation;
use App\Services\Ai\FalClient;
use App\Services\Ai\TitleAnimationGenerator;
use App\Services\Generation\GenerationService;
use App\Services\Post\TitleService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;
use RuntimeException;

/** AI Title Animation: title cards, AI takes (fal.ai text-to-video) or uploads, review, stored as assets. */
#[Layout('layouts.app')]
#[Title('Title animation')]
class Titles extends Component
{
    use WithFileUploads;

    public Project $project;

    public ?int $editing = null;

    public array $form = [];

    /** Per title: model, duration, resolution. */
    public array $ai = [];

    public array $upload = [];

    public string $notice = '';

    public function mount(Project $project): void
    {
        $this->authorize('view', $project);
        $this->resetForm();
    }

    private function resetForm(): void
    {
        $this->editing = null;
        $this->form = ['title' => $this->project->title, 'subtitle' => '', 'placement' => 'opening', 'style' => 'storybook', 'duration_seconds' => 6, 'notes' => ''];
    }

    public function edit(int $id): void
    {
        $t = $this->find($id);
        $this->editing = $t->id;
        $this->form = $t->only(['title', 'subtitle', 'placement', 'style', 'duration_seconds', 'notes']);
    }

    public function cancelEdit(): void
    {
        $this->resetForm();
    }

    private function find(int $id): TitleAnimation
    {
        return TitleAnimation::where('project_id', $this->project->id)->findOrFail($id);
    }

    public function save(TitleService $s): void
    {
        $this->authorize('update', $this->project);
        $data = $this->form;
        try {
            $s->save($this->project, $data, $this->editing ? $this->find($this->editing) : null);
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw \Illuminate\Validation\ValidationException::withMessages(collect($e->errors())->mapWithKeys(fn ($m, $k) => ["form.{$k}" => $m])->all());
        }
        $this->notice = $this->editing ? 'Title card saved.' : 'Title card added.';
        $this->resetForm();
    }

    public function remove(int $id, TitleService $s): void
    {
        $this->authorize('update', $this->project);
        $s->delete($this->find($id));
        $this->notice = 'Title card removed. Its animation stays in the Asset Library.';
    }

    private function aiFor(TitleAnimation $t): array
    {
        $models = GenerationService::models('title_models');
        $o = ($this->ai[$t->id] ?? []) + ['model' => \App\Models\AiModelPreset::pick('video', $models), 'resolution' => '1080p'];
        $cfg = $models[$o['model']] ?? reset($models);
        if (! in_array((int) ($o['duration'] ?? 0), $cfg['durations'], true)) {
            $fit = collect($cfg['durations'])->first(fn ($d) => $d >= $t->duration_seconds) ?? max($cfg['durations']);
            $o['duration'] = $fit;
        }

        return $o;
    }

    public function generate(int $id, TitleAnimationGenerator $g): void
    {
        $this->authorize('update', $this->project);
        $this->resetErrorBag();
        $t = $this->find($id);
        try {
            $gen = $g->start($t, auth()->user(), $this->aiFor($t));
            $this->notice = "Title animation job #{$gen->id} started (est. ".\App\Support\Coins::label((float) $gen->estimated_cost).').';
        } catch (RuntimeException $e) {
            $this->addError("ai.{$id}", \App\Support\ProviderText::neutral($e->getMessage()));
        }
    }

    public function uploadTake(int $id, TitleService $s): void
    {
        $this->authorize('update', $this->project);
        $this->validate(["upload.{$id}" => ['required', 'file']], [], ["upload.{$id}" => 'video']);
        try {
            $s->storeVideo($this->find($id), $this->upload[$id], auth()->user(), 'Uploaded title animation');
            unset($this->upload[$id]);
            $this->notice = 'Title animation uploaded.';
        } catch (RuntimeException $e) {
            $this->addError("upload.{$id}", \App\Support\ProviderText::neutral($e->getMessage()));
        }
    }

    public function review(int $id, string $status, GenerationService $g): void
    {
        $this->authorize('update', $this->project);
        $t = $this->find($id);
        if ($t->asset) {
            $g->review($t->asset, $status);
        }
    }

    public function useTake(int $id, int $versionId, GenerationService $g): void
    {
        $this->authorize('update', $this->project);
        $t = $this->find($id);
        if ($t->asset) {
            $g->useVersion($t->asset, $versionId);
        }
    }

    public function retry(int $id, GenerationService $s): void
    {
        $this->authorize('update', $this->project);
        try {
            $s->retry(AiGeneration::where('project_id', $this->project->id)->where('purpose', 'title_animation')->findOrFail($id), auth()->user());
        } catch (RuntimeException $e) {
            $this->addError('jobs', \App\Support\ProviderText::neutral($e->getMessage()));
        }
    }

    public function cancel(int $id, GenerationService $s, FalClient $fal): void
    {
        $this->authorize('update', $this->project);
        $s->cancel(AiGeneration::where('project_id', $this->project->id)->where('purpose', 'title_animation')->findOrFail($id), $fal);
    }

    public function render()
    {
        $titles = $this->project->titleAnimations()->with(['asset.versions.generation', 'asset.currentVersion'])->get();
        foreach ($titles as $t) {
            $this->ai[$t->id] = $this->aiFor($t);
        }
        $jobs = AiGeneration::where('project_id', $this->project->id)->where('purpose', 'title_animation')->latest('id')->limit(10)->get();
        foreach ($jobs as $j) {
            $j->subjectLabel = $titles->firstWhere('id', $j->subject_id)?->title ?? '';
        }

        return view('livewire.post.titles', [
            'titles' => $titles,
            'models' => GenerationService::models('title_models'),
            'jobs' => $jobs,
            'running' => $jobs->contains(fn ($j) => $j->isRunning()),
            'aiReady' => FalClient::configured(),
        ]);
    }
}
