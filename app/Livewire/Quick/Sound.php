<?php

namespace App\Livewire\Quick;

use App\Services\Ai\QuickGenerator;
use App\Services\Generation\GenerationService;
use App\Services\Quick\QuickStudio;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use RuntimeException;

/** Route 08 — Sound & Music: create and audition reusable audio. */
#[Layout('layouts.app')]
#[Title('Sound & Music')]
class Sound extends QuickPage
{
    public string $preset = 'Harbour ambience';

    public string $category = 'ambience';

    public string $description = '';

    public int $seconds = 20;

    public string $format = 'mp3';

    public string $model = '';

    public function mount(): void
    {
        $this->pickPreset('Harbour ambience');
    }

    public function pickPreset(string $name): void
    {
        if (! isset(QuickStudio::SOUND_PRESETS[$name])) {
            return;
        }
        [$this->category, $this->description] = QuickStudio::SOUND_PRESETS[$name];
        $this->preset = $name;
        $this->fitModel();
    }

    public function updatedCategory(): void
    {
        $this->fitModel();
    }

    public function updatedModel(): void
    {
        $this->fitModel(false);
    }

    /** Keeps model, duration and output within what the chosen model supports. */
    private function fitModel(bool $pick = true): void
    {
        $models = $this->modelsFor($this->category);
        if ($pick || ! isset($models[$this->model])) {
            $this->model = array_key_first($models) ?? '';
        }
        $cfg = $models[$this->model] ?? null;
        if ($cfg) {
            $this->seconds = max($cfg['min_seconds'], min($this->seconds, $cfg['max_seconds'], 30));
            if (! in_array($this->format, $cfg['formats'], true)) {
                $this->format = $cfg['formats'][0];
            }
        }
        $this->quoting = false;
    }

    private function modelsFor(string $category): array
    {
        return array_filter(GenerationService::models('sound_models'), fn ($m) => in_array($category, $m['categories'], true));
    }

    public function openQuote(): void
    {
        $this->notice = trim($this->description) === '' ? 'Describe the sound first.' : '';
        $this->quoting = $this->notice === '';
    }

    public function confirm(QuickGenerator $g): void
    {
        try {
            $g->startAudio(auth()->user(), ['model' => $this->model, 'category' => $this->category, 'description' => $this->description, 'seconds' => $this->seconds, 'format' => $this->format]);
        } catch (RuntimeException $e) {
            $this->fail($e);

            return;
        }
        $this->quoting = false;
        $this->notice = 'Submitted once to fal.ai. The audio appears below as a Pending creation.';
    }

    public function render()
    {
        $models = $this->modelsFor($this->category);

        return view('livewire.quick.sound', [
            'models' => $models, 'cfg' => $models[$this->model] ?? null,
            'quote' => $this->model ? QuickGenerator::audioQuote($this->model, $this->seconds) : null, 'results' => $this->recent('audio'),
        ]);
    }
}
