<?php

namespace App\Livewire\Shots;

use App\Models\AiGeneration;
use App\Models\BridgeShot;
use App\Models\Project;
use App\Services\Ai\BridgeVideoGenerator;
use App\Services\Ai\FalClient;
use App\Services\Generation\GenerationService;
use App\Services\Shots\ShotService;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use RuntimeException;

/**
 * Optional Bridge Shot Setup. Between two sequences the default is a direct cut;
 * the director may plan a bridging shot from the last frame of one sequence to the
 * first frame of the next. No visual transition effects (done in DaVinci Resolve).
 */
#[Layout('layouts.app')]
#[Title('Sequence Continuity')]
class Bridges extends Component
{
    public Project $project;

    /** Edit form per boundary, keyed "fromId-toId". */
    public array $forms = [];

    public string $notice = '';

    /** Video generation choices per boundary: model + length. */
    public array $video = [];

    public function mount(Project $project, ShotService $s): void
    {
        $this->authorize('view', $project);
        foreach ($s->boundaries($project) as $b) {
            $key = $b['from']->id.'-'.$b['to']->id;
            $x = $b['bridge'];
            $this->forms[$key] = [
                'mode' => $x?->mode ?? 'skip', 'duration_seconds' => (string) ($x?->duration_seconds ?? 2),
                'continuity' => $x?->continuity ?? ['camera', 'eyeline'], 'notes' => (string) ($x?->notes ?? ''),
            ];
            $this->video[$key] = ['model' => '', 'duration' => ''];
            $this->fitDuration($key, (float) ($x?->duration_seconds ?? 2));
        }
    }

    public function save(string $key, bool $approve, ShotService $s): void
    {
        $this->authorize('update', $this->project);
        $this->resetErrorBag();
        $this->notice = '';
        [$from, $to] = array_map('intval', explode('-', $key));
        try {
            $s->saveBridge($this->project, $from, $to, $this->forms[$key] ?? [], $approve);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $m) {
                $this->addError("forms.{$key}.{$field}", $m[0]);
            }

            return;
        } catch (RuntimeException $e) {
            $this->addError("bridge_{$key}", \App\Support\ProviderText::neutral($e->getMessage()));

            return;
        }
        $mode = $this->forms[$key]['mode'] ?? 'skip';
        $this->notice = $mode === 'skip'
            ? 'Saved as a direct cut — no bridge shot.'.($approve ? ' Approved.' : '')
            : 'Bridge shot plan saved'.($approve ? ' and approved. You can now generate its video below.' : '.');
    }

    /** Shortest length the chosen model offers that covers the planned bridge (the rest is trimmed in the edit). */
    private function fitDuration(string $key, float $planned): void
    {
        $models = GenerationService::models('video_models');
        $model = isset($models[$this->video[$key]['model'] ?? '']) ? $this->video[$key]['model'] : \App\Models\AiModelPreset::pick('bridge', $models);
        $d = $models[$model]['durations'] ?? [5];
        $this->video[$key] = ['model' => $model, 'duration' => (string) (collect($d)->first(fn ($x) => $x >= $planned) ?? max($d))];
    }

    public function updatedVideo($value, $name): void
    {
        [$key, $field] = explode('.', $name);
        if ($field === 'model') {
            $this->fitDuration($key, (float) ($this->forms[$key]['duration_seconds'] ?? 2));
        }
    }

    public function generateVideo(string $key, BridgeVideoGenerator $g): void
    {
        $this->authorize('update', $this->project);
        $this->resetErrorBag();
        $this->notice = '';
        [$from, $to] = array_map('intval', explode('-', $key));
        $bridge = $this->project->bridgeShots()->where('from_storyboard_id', $from)->where('to_storyboard_id', $to)->first();
        try {
            if (! $bridge) {
                throw new RuntimeException('Save and approve the bridge first.');
            }
            $g->startBridge($bridge, auth()->user(), $this->video[$key] ?? []);
        } catch (RuntimeException $e) {
            $this->addError("video_{$key}", \App\Support\ProviderText::neutral($e->getMessage()));

            return;
        }
        $this->notice = 'Bridge video job queued. It becomes a new Draft version of the bridge video.';
    }

    public function retry(int $id, GenerationService $s): void
    {
        $this->authorize('update', $this->project);
        try {
            $s->retry(AiGeneration::where('project_id', $this->project->id)->findOrFail($id), auth()->user());
            $this->notice = "Job #{$id} retried.";
        } catch (RuntimeException $e) {
            $this->addError('jobs', \App\Support\ProviderText::neutral($e->getMessage()));
        }
    }

    public function cancel(int $id, GenerationService $s, FalClient $fal): void
    {
        $this->authorize('update', $this->project);
        $s->cancel(AiGeneration::where('project_id', $this->project->id)->findOrFail($id), $fal);
        $this->notice = "Job #{$id} cancelled.";
    }

    public function render(ShotService $s)
    {
        $boundaries = $s->boundaries($this->project);
        $bridgeIds = $boundaries->pluck('bridge')->filter()->pluck('id');
        $jobs = AiGeneration::where('project_id', $this->project->id)->where('subject_type', BridgeShot::class)
            ->whereIn('subject_id', $bridgeIds)->latest('id')->limit(30)->get()->groupBy('subject_id');

        return view('livewire.shots.bridges', [
            'boundaries' => $boundaries,
            'aiReady' => FalClient::configured(),
            'videoModels' => GenerationService::models('video_models'),
            'jobs' => $jobs,
            'running' => $jobs->flatten()->contains(fn ($j) => $j->isRunning()),
        ]);
    }
}
