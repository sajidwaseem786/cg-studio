<?php

namespace App\Livewire\Quick;

use App\Services\Ai\QuickGenerator;
use App\Services\Generation\GenerationService;
use App\Services\Quick\QuickStudio;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use RuntimeException;

/** Route 04 — Video Creation: motion from approved or standalone images. */
#[Layout('layouts.app')]
#[Title('Video Creation')]
class Video extends QuickPage
{
    public string $prompt = '';

    #[Url]
    public ?int $start = null;

    #[Url]
    public ?int $end = null;

    public string $slot = 'start';

    public int $duration = 5;

    public string $motion = 'Dolly in';

    public string $model = '';

    public function mount(): void
    {
        $this->model = array_key_first(GenerationService::models('video_models')) ?? '';
    }

    public function updatedModel(): void
    {
        $d = GenerationService::model('video_models', $this->model)['durations'] ?? [5];
        if (! in_array($this->duration, $d, true)) {
            $this->duration = in_array(5, $d, true) ? 5 : $d[0];
        }
        $this->quoting = false;
    }

    public function pickFrame(int $assetId): void
    {
        try {
            $this->quick()->ownedAsset(auth()->user(), $assetId, 'image');
            $this->{$this->slot === 'end' ? 'end' : 'start'} = $assetId;
        } catch (RuntimeException $e) {
            $this->notice = $e->getMessage();
        }
        $this->quoting = false;
    }

    public function clearEnd(): void
    {
        $this->end = null;
        $this->quoting = false;
    }

    public function pickMotion(string $m): void
    {
        if (array_key_exists($m, QuickStudio::MOTIONS)) {
            $this->motion = $m;
        }
    }

    public function uploadFrame(): void
    {
        if ($qc = $this->storeUpload('image')) {
            $this->pickFrame($qc->asset_id);
            $this->notice = 'Frame saved to My creations (free).';
        }
    }

    public function openQuote(): void
    {
        $this->notice = $this->start ? '' : 'Choose a start frame.';
        $this->quoting = (bool) $this->start;
    }

    public function confirm(QuickGenerator $g): void
    {
        try {
            $g->startVideo(auth()->user(), ['model' => $this->model, 'prompt' => $this->prompt, 'start' => $this->start, 'end' => $this->end, 'duration' => $this->duration, 'motion' => $this->motion]);
        } catch (RuntimeException $e) {
            $this->fail($e);

            return;
        }
        $this->quoting = false;
        $this->notice = 'Submitted once to fal.ai. The video appears below as a Pending creation.';
    }

    public function render()
    {
        $models = GenerationService::models('video_models');

        return view('livewire.quick.video', [
            'models' => $models, 'cfg' => $models[$this->model] ?? null, 'images' => $this->quick()->media(auth()->user(), 'image'),
            'quote' => $this->model ? QuickGenerator::videoQuote($this->model, $this->duration) : null, 'results' => $this->recent('video'),
        ]);
    }
}
