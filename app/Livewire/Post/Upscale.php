<?php

namespace App\Livewire\Post;

use App\Models\Project;
use App\Services\Ai\FalClient;
use App\Services\Generation\GenerationService;
use App\Services\Post\Timeline;
use App\Services\Post\UpscaleService;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use RuntimeException;

/** Upscaling Scope Selector: beat, sequence, scene or movie → clip list with cost → start (fal.ai Topaz). */
#[Layout('layouts.app')]
#[Title('Upscale')]
class Upscale extends Component
{
    public Project $project;

    #[Url]
    public string $scope = 'scene';

    public string $sequence = '';

    public string $scene = '';

    public string $fromShot = '';

    public string $toShot = '';

    public string $target = '1080';

    public string $enhancer = 'Proteus';

    public string $fps = '';

    public function mount(Project $project, Timeline $t): void
    {
        $this->authorize('view', $project);
        $o = $t->options($project);
        $this->sequence = (string) ($o['sequences']->first()?->id ?? '');
        $this->scene = (string) ($o['scenes']->first() ?? '');
        $this->fillBeat($o);
        if (! array_key_exists($this->scope, \App\Models\UpscaleJob::SCOPES)) {
            $this->scope = 'scene';
        }
    }

    private function fillBeat(?array $o = null): void
    {
        $o ??= app(Timeline::class)->options($this->project);
        $shots = $o['shots']->get($this->scene, collect());
        $this->fromShot = (string) ($shots->first()?->id ?? '');
        $this->toShot = $this->fromShot;
    }

    public function updatedScene(): void
    {
        $this->fillBeat();
    }

    private function ref(): array
    {
        return match ($this->scope) {
            'sequence' => ['storyboard_id' => (int) $this->sequence],
            'scene' => ['scene' => $this->scene],
            'beat' => ['scene' => $this->scene, 'from_shot_id' => (int) $this->fromShot, 'to_shot_id' => (int) ($this->toShot ?: $this->fromShot)],
            default => [],
        };
    }

    private function input(): array
    {
        return ['target' => $this->target, 'enhancer' => $this->enhancer, 'fps' => $this->fps];
    }

    public function start(UpscaleService $s)
    {
        $this->authorize('update', $this->project);
        $this->resetErrorBag();
        try {
            $job = $s->start($this->project, auth()->user(), $this->scope, $this->ref(), $this->input());
        } catch (RuntimeException $e) {
            $this->addError('start', \App\Support\ProviderText::neutral($e->getMessage()));

            return null;
        } catch (ValidationException $e) {
            $this->addError('start', collect($e->errors())->flatten()->first());

            return null;
        }

        return $this->redirect(route('post.upscale.jobs', [$this->project, 'job' => $job->id]), navigate: true);
    }

    public function render(UpscaleService $s, Timeline $t)
    {
        $plan = null;
        $error = null;
        try {
            $ref = $t->validate($this->project, $this->scope, $this->ref());
            $plan = $s->plan($this->project, $this->scope, $ref, $s->settings($this->project, $this->input()));
            $label = $t->label($this->project, $this->scope, $ref);
        } catch (ValidationException $e) {
            $error = collect($e->errors())->flatten()->first();
        } catch (RuntimeException $e) {
            $error = \App\Support\ProviderText::neutral($e->getMessage());
        }

        return view('livewire.post.upscale', [
            'options' => $t->options($this->project),
            'cfg' => UpscaleService::model(),
            'plan' => $plan,
            'planError' => $error,
            'label' => $label ?? '',
            'aiReady' => FalClient::configured(),
            'offMessage' => GenerationService::offMessage(),
            'running' => $this->project->upscaleJobs()->whereIn('status', ['queued', 'running'])->count(),
        ]);
    }
}
