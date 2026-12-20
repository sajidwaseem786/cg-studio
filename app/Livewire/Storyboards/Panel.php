<?php

namespace App\Livewire\Storyboards;

use App\Models\AiGeneration;
use App\Models\Asset;
use App\Models\Project;
use App\Models\Storyboard;
use App\Models\StoryboardPanel;
use App\Services\Ai\FalClient;
use App\Services\Ai\StoryboardImageGenerator;
use App\Services\Storyboards\StoryboardService;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;
use RuntimeException;

#[Layout('layouts.app')]
#[Title('Storyboard panel')]
class Panel extends Component
{
    use WithFileUploads;

    public Project $project;

    public Storyboard $storyboard;

    public StoryboardPanel $panel;

    public array $form = [];

    public $upload;

    public string $libraryAsset = '';

    public array $ai = ['model' => 'fal-ai/flux-2-pro/edit', 'style' => 'pencil', 'notes' => ''];

    public string $notice = '';

    public function mount(Project $project, Storyboard $storyboard, StoryboardPanel $panel): void
    {
        $this->authorize('view', $project);
        abort_unless($storyboard->project_id === $project->id && $panel->storyboard_id === $storyboard->id, 404);
        $this->fillForm();
        $this->ai['model'] = \App\Models\AiModelPreset::pick('board', \App\Support\Admin\ModelCatalogue::studio('models'), $this->ai['model']);
    }

    private function fillForm(): void
    {
        $p = $this->panel;
        $this->form = [
            'shot_number' => $p->shot_number, 'framing' => $p->framing, 'angle' => $p->angle, 'movement' => $p->movement,
            'action' => (string) $p->action, 'dialogue' => (string) $p->dialogue, 'characters' => implode(', ', $p->characters ?? []),
            'notes' => (string) $p->notes, 'duration_seconds' => (string) $p->duration_seconds,
        ];
    }

    public function save(StoryboardService $s): void
    {
        $this->authorize('update', $this->project);
        $this->resetErrorBag();
        $this->validate([
            'form.shot_number' => ['required', 'string', 'max:10', 'regex:/^[0-9]+[A-Za-z]?$/'],
            'form.framing' => ['required', Rule::in(array_keys(StoryboardPanel::FRAMINGS))],
            'form.angle' => ['required', Rule::in(array_keys(StoryboardPanel::ANGLES))],
            'form.movement' => ['required', Rule::in(array_keys(StoryboardPanel::MOVEMENTS))],
            'form.action' => ['nullable', 'string', 'max:2000'],
            'form.dialogue' => ['nullable', 'string', 'max:2000'],
            'form.characters' => ['nullable', 'string', 'max:500'],
            'form.notes' => ['nullable', 'string', 'max:2000'],
            'form.duration_seconds' => ['required', 'numeric', 'min:0.5', 'max:120'],
        ], [], ['form.shot_number' => 'shot number', 'form.duration_seconds' => 'duration']);
        $f = $this->form;
        $s->update($this->panel, [
            'shot_number' => strtoupper($f['shot_number']), 'framing' => $f['framing'], 'angle' => $f['angle'], 'movement' => $f['movement'],
            'action' => $f['action'] ?: null, 'dialogue' => $f['dialogue'] ?: null, 'notes' => $f['notes'] ?: null,
            'characters' => collect(explode(',', $f['characters']))->map(fn ($n) => mb_strtoupper(trim($n)))->filter()->unique()->values()->all(),
            'duration_seconds' => (float) $f['duration_seconds'],
        ]);
        $this->panel->refresh();
        $this->notice = 'Panel saved.'.($this->panel->status === 'under_review' ? ' It went back to review because the shot changed.' : '');
    }

    public function uploadImage(StoryboardService $s): void
    {
        $this->authorize('update', $this->project);
        $this->resetErrorBag();
        $this->validate(['upload' => ['required', 'file']], [], ['upload' => 'image']);
        try {
            $s->setImage($this->panel, $this->upload, auth()->user(), 'Uploaded image');
        } catch (RuntimeException $e) {
            $this->addError('upload', \App\Support\ProviderText::neutral($e->getMessage()));

            return;
        }
        $this->reset('upload');
        $this->panel->refresh();
        $this->notice = 'Image added'.($this->panel->asset?->versions()->count() > 1 ? ' as a new version.' : '.');
    }

    public function useLibrary(StoryboardService $s): void
    {
        $this->authorize('update', $this->project);
        $this->resetErrorBag();
        $this->validate(['libraryAsset' => ['required', Rule::exists('assets', 'id')->where('project_id', $this->project->id)->where('type', 'image')]], [], ['libraryAsset' => 'image']);
        $s->useLibraryImage($this->panel, $this->project->assets()->findOrFail($this->libraryAsset));
        $this->reset('libraryAsset');
        $this->panel->refresh();
        $this->notice = 'Image linked from the Asset Library.';
    }

    public function sketch(StoryboardService $s): void
    {
        $this->authorize('update', $this->project);
        $this->resetErrorBag();
        $s->quickSketch($this->panel, auth()->user());
        $this->panel->refresh();
        $this->notice = 'Quick sketch created from the shot details (free, not AI).';
    }

    public function useVersion(int $versionId): void
    {
        $this->authorize('update', $this->project);
        $this->resetErrorBag();
        $asset = $this->panel->asset;
        abort_unless($asset, 404);
        $v = $asset->versions()->findOrFail($versionId);
        $asset->update(['current_version_id' => $v->id, 'status' => $v->id === $asset->approved_version_id ? 'approved' : 'draft']);
        $this->panel->update(['status' => $v->id === $asset->approved_version_id && $this->panel->status === 'approved' ? 'approved' : 'draft']);
        $this->notice = "Version {$v->version} is now the panel image.";
    }

    public function setStatus(string $status, StoryboardService $s): void
    {
        $this->authorize('update', $this->project);
        $this->resetErrorBag();
        try {
            $s->setStatus($this->panel, $status);
        } catch (RuntimeException $e) {
            $this->addError('status', \App\Support\ProviderText::neutral($e->getMessage()));

            return;
        }
        $this->panel->refresh();
        $this->notice = 'Panel is now '.$this->panel->statusLabel().'.';
    }

    public function generate(StoryboardImageGenerator $g): void
    {
        $this->authorize('update', $this->project);
        $this->resetErrorBag();
        $this->validate([
            'ai.model' => ['required', Rule::in(array_keys(\App\Support\Admin\ModelCatalogue::studio('models')))],
            'ai.style' => ['required', Rule::in(array_keys(StoryboardImageGenerator::STYLES))],
            'ai.notes' => ['nullable', 'string', 'max:1000'],
        ]);
        try {
            $g->start($this->panel, auth()->user(), $this->ai);
        } catch (RuntimeException $e) {
            $this->addError('generate', \App\Support\ProviderText::neutral($e->getMessage()));

            return;
        }
        $this->notice = 'AI frame requested. It will appear as a new version of this panel (Draft, needs review).';
    }

    public function render()
    {
        $board = $this->storyboard;
        $panels = $board->panels()->get(['id', 'scene_number', 'shot_number', 'position'])->values();
        $i = $panels->search(fn ($p) => $p->id === $this->panel->id);
        $g = app(StoryboardImageGenerator::class);
        $this->panel->load(['asset.versions.user', 'asset.currentVersion']);
        $refIds = $g->characterReferenceIds($this->panel);
        $generations = $this->panel->generations()->limit(10)->get();
        $price = \App\Services\Generation\GenerationService::imageEstimate($this->ai['model'], count($refIds));

        return view('livewire.storyboards.panel', [
            'prev' => $i > 0 ? $panels[$i - 1] : null,
            'next' => $i !== false && $i < $panels->count() - 1 ? $panels[$i + 1] : null,
            'scene' => $this->panel->scene,
            'libraryImages' => $this->project->assets()->where('type', 'image')->orderBy('title')->get(['id', 'title']),
            'aiReady' => FalClient::configured(),
            'models' => \App\Support\Admin\ModelCatalogue::studio('models'),
            'promptPreview' => $g->buildPrompt($this->panel, $this->ai['style'], $this->ai['notes']),
            'characterRefs' => Asset::with('currentVersion')->whereIn('id', $refIds)->get(),
            'generations' => $generations,
            'running' => $generations->contains(fn (AiGeneration $x) => $x->isRunning()),
            'estimate' => is_numeric($price) ? (float) $price : null,
        ]);
    }
}
