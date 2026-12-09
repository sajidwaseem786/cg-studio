<?php

namespace App\Livewire\Presets;

use App\Models\AiModelPreset;
use App\Models\Project;
use App\Support\AiCatalogue;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * AI Generation Presets (prototype V1.23 "ai21/cg23"): choose a task, pick one of the connected
 * fal.ai models and save it — the creation screens then start with that model.
 */
#[Layout('layouts.app')]
#[Title('AI Generation Presets')]
class AiModels extends Component
{
    #[Url]
    public string $group = 'image';

    #[Url]
    public string $task = 'image';

    public string $model = '';

    public array $settings = ['outputs' => 1, 'duration' => ''];

    public string $search = '';

    public function mount(): void
    {
        if (! isset(AiCatalogue::GROUPS[$this->group])) {
            $this->group = 'image';
        }
        if (! isset(AiCatalogue::GROUPS[$this->group][2][$this->task])) {
            $this->task = (string) array_key_first(AiCatalogue::GROUPS[$this->group][2]);
        }
        $this->loadTask();
    }

    public function setGroup(string $group): void
    {
        if (isset(AiCatalogue::GROUPS[$group])) {
            $this->group = $group;
            $this->task = (string) array_key_first(AiCatalogue::GROUPS[$group][2]);
            $this->search = '';
            $this->loadTask();
        }
    }

    public function setTask(string $task): void
    {
        if (isset(AiCatalogue::GROUPS[$this->group][2][$task])) {
            $this->task = $task;
            $this->loadTask();
        }
    }

    public function selectModel(string $id): void
    {
        if (isset(AiCatalogue::models($this->task)[$id])) {
            $this->model = $id;
            $this->fitSettings();
        }
    }

    public function useRecommended(): void
    {
        $this->model = (string) AiCatalogue::recommended($this->task);
        $this->fitSettings();
    }

    public function save()
    {
        $models = AiCatalogue::models($this->task);
        if (! isset($models[$this->model])) {
            $this->addError('model', 'Choose one of the connected models first.');

            return null;
        }
        AiModelPreset::updateOrCreate(
            ['user_id' => auth()->id(), 'task' => $this->task],
            ['model' => $this->model, 'settings' => $this->cleanSettings($models[$this->model])],
        );
        session()->flash('status', 'Saved · '.($models[$this->model]['label'] ?? $this->model).' is now your model for '.AiCatalogue::task($this->task)[1].'.');

        $url = $this->creationUrl();

        return $url ? $this->redirect($url, navigate: true) : null;
    }

    private function loadTask(): void
    {
        $saved = AiModelPreset::where('user_id', auth()->id())->where('task', $this->task)->first();
        $models = AiCatalogue::models($this->task);
        $this->model = $saved && isset($models[$saved->model]) ? $saved->model : (string) AiCatalogue::recommended($this->task);
        $this->settings = array_merge(['outputs' => 1, 'duration' => ''], $saved?->settings ?? []);
        $this->fitSettings();
    }

    private function fitSettings(): void
    {
        $d = AiCatalogue::models($this->task)[$this->model]['durations'] ?? [];
        if ($d && ! in_array((int) $this->settings['duration'], $d, true)) {
            $this->settings['duration'] = (string) $d[0];
        }
        $this->settings['outputs'] = max(1, min(4, (int) $this->settings['outputs']));
    }

    private function cleanSettings(array $m): array
    {
        $s = [];
        if (($m['price_unit'] ?? '') === 'megapixel') {
            $s['outputs'] = max(1, min(4, (int) $this->settings['outputs']));
        }
        if (! empty($m['durations'])) {
            $s['duration'] = (int) $this->settings['duration'];
        }

        return $s;
    }

    private function activeProject(): ?Project
    {
        return session('cg_active_project') ? Project::where('user_id', auth()->id())->find(session('cg_active_project')) : null;
    }

    /** Where the saved model is used, in the active project. */
    private function creationUrl(): ?string
    {
        $p = $this->activeProject();
        if (! $p) {
            return null;
        }
        $shot = $p->shots()->orderBy('position')->first();

        return match ($this->task) {
            'image', 'character' => route('characters.index', $p),
            'board' => route('storyboards.index', $p),
            'frame' => $shot ? route('shots.show', [$p, $shot, 'tab' => 'frames']) : route('shots.index', $p),
            'final', 'performance', 'dialogue' => route('generation.index', $p),
            'bridge' => route('shots.bridges', $p),
            'video' => route('post.titles', $p),
            'videoup' => route('post.upscale', $p),
            'voice' => route('generation.voices', $p),
            default => null,
        };
    }

    public function render()
    {
        $models = AiCatalogue::models($this->task);
        $shown = $this->search === '' ? $models : array_filter($models,
            fn ($m, $id) => str_contains(mb_strtolower($id.' '.($m['label'] ?? '').' '.AiCatalogue::maker($id)), mb_strtolower($this->search)), ARRAY_FILTER_USE_BOTH);
        $saved = AiModelPreset::where('user_id', auth()->id())->pluck('model', 'task');

        return view('livewire.presets.ai-models', [
            'groups' => AiCatalogue::GROUPS,
            'taskInfo' => AiCatalogue::task($this->task),
            'models' => $models,
            'shown' => $shown,
            'recommended' => AiCatalogue::recommended($this->task),
            'current' => $models[$this->model] ?? null,
            'saved' => $saved,
            'creationUrl' => $this->creationUrl(),
        ]);
    }
}
