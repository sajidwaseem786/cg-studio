<?php

namespace App\Livewire\Quick;

use App\Models\QuickCreation;
use App\Services\Ai\QuickGenerator;
use App\Services\Generation\GenerationService;
use App\Services\Quick\QuickStudio;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Session;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use RuntimeException;

/**
 * Route 04 — Video Creation: motion from approved or standalone images.
 * V1.41: inline start / end frame generation (AM-003) with independent settings, quote and confirmation;
 * a confirmed start frame is Input 1 and the end frame Input 2; upload, library, Quick Load and swap stay.
 * Durations 5–30 s in 5-second steps (AM-015), visual camera movement (AM-016), instant review (AM-001).
 */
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

    /** AM-003: each frame keeps its own description and settings (persisted for this session). */
    #[Session]
    public array $frameDesc = ['start' => '', 'end' => ''];

    #[Session]
    public array $frameModel = ['start' => 'fal-ai/flux-2-pro', 'end' => 'fal-ai/flux-2-pro'];

    #[Session]
    public array $frameAspect = ['start' => '16:9', 'end' => '16:9'];

    public ?string $frameQuoting = null;

    public ?string $frameQuoteId = null;

    public ?int $frameQuoteCoins = null;

    protected array $quoted = ['prompt', 'start', 'end', 'duration', 'motion', 'model'];

    public function mount(): void
    {
        $this->model = array_key_first(GenerationService::models('video_models')) ?? '';
        $this->fitDuration();
    }

    private function fitDuration(): void
    {
        $d = GenerationService::model('video_models', $this->model)['durations'] ?? [5];
        if (! in_array($this->duration, $d, true)) {
            $choices = array_values(array_intersect(config('cgstudio.quick.durations', [5, 10, 15, 20, 25, 30]), $d));
            $this->duration = $choices[0] ?? $d[0];
        }
    }

    public function updatedModel(): void
    {
        $this->fitDuration();
        $this->quoting = false;
        $this->quoteId = null;
    }

    public function updated(string $name): void
    {
        parent::updated($name);
        if (str_starts_with($name, 'frame')) {
            $this->frameQuoting = null;
            $this->frameQuoteId = null;
        }
    }

    public function pickDuration(int $d): void
    {
        $ok = GenerationService::model('video_models', $this->model)['durations'] ?? [];
        if (in_array($d, $ok, true) && in_array($d, config('cgstudio.quick.durations', [5, 10, 15, 20, 25, 30]), true)) {
            $this->duration = $d;
            $this->quoting = false;
            $this->quoteId = null;
        }
    }

    public function pickFrame(int $assetId): void
    {
        try {
            $this->quick()->ownedAsset(auth()->user(), $assetId, 'image');
            $this->{$this->slot === 'end' ? 'end' : 'start'} = $assetId;
        } catch (RuntimeException $e) {
            $this->notice = \App\Support\ProviderText::neutral($e->getMessage());
        }
        $this->quoting = false;
        $this->quoteId = null;
    }

    /** V1.41.1: clears only the start frame input (the end frame, settings and media are untouched). */
    public function clearStart(): void
    {
        $this->start = null;
        $this->quoting = false;
        $this->quoteId = null;
    }

    public function clearEnd(): void
    {
        $this->end = null;
        $this->quoting = false;
        $this->quoteId = null;
    }

    /** Swap Input 1 and Input 2. */
    public function swap(): void
    {
        [$this->start, $this->end] = [$this->end, $this->start];
        $this->quoting = false;
        $this->quoteId = null;
    }

    public function pickMotion(string $m): void
    {
        if (QuickStudio::motionText($m) !== null) {
            $this->motion = $m;
            $this->quoting = false;
            $this->quoteId = null;
        }
    }

    #[On('quick-loaded')]
    public function quickLoaded(string $target, array $ids): void
    {
        if (in_array($target, ['start', 'end'], true) && $ids) {
            $this->slot = $target;
            $this->pickFrame((int) $ids[0]);
        }
    }

    public function uploadFrame(): void
    {
        if ($qc = $this->storeUpload('image')) {
            $this->pickFrame($qc->asset_id);
            $this->notice = 'Frame saved to My creations (free).';
        }
    }

    /* ------------------------------------------------------------------ AM-003 inline frame generation */

    private function frameSettings(string $slot): array
    {
        return ['model' => $this->frameModel[$slot] ?? 'fal-ai/flux-2-pro', 'prompt' => (string) ($this->frameDesc[$slot] ?? ''), 'style' => 'Cinematic',
            'aspect' => $this->frameAspect[$slot] ?? '16:9', 'strength' => 75, 'refs' => [], 'frame_slot' => $slot];
    }

    public function frameQuote(string $slot): void
    {
        $slot = $slot === 'end' ? 'end' : 'start';
        $this->notice = '';
        $o = $this->frameSettings($slot);
        if (trim($o['prompt']) === '') {
            $this->notice = 'Describe the '.$slot.' frame first.';

            return;
        }
        $cfg = config('cgstudio.ai.models')[$o['model']] ?? null;
        if (! $cfg || ! empty($cfg['needs_references'])) {
            $this->notice = 'Choose a text-to-image model for the frame.';

            return;
        }
        try {
            $q = app(\App\Services\Generation\QuoteService::class)->issue(auth()->user(), null, 'quick_image', $o['model'], QuickGenerator::imageInputs($o),
                QuickGenerator::imageQuote($o['model'], 0), \App\Services\Generation\QuoteService::coins(QuickGenerator::imageQuote($o['model'], 0), $cfg));
        } catch (RuntimeException $e) {
            $this->notice = \App\Support\ProviderText::neutral($e->getMessage());

            return;
        }
        $this->frameQuoting = $slot;
        $this->frameQuoteId = $q->id;
        $this->frameQuoteCoins = $q->coins;
    }

    public function frameConfirm(QuickGenerator $g): void
    {
        $slot = $this->frameQuoting;
        if (! $slot) {
            return;
        }
        try {
            $qc = $g->startImage(auth()->user(), $this->frameSettings($slot) + ['quote' => $this->frameQuoteId]);
            $this->notice = ucfirst($slot).' frame requested ('.$qc->generation?->display_id.'). Review it, then choose “Use this frame”.';
        } catch (RuntimeException $e) {
            $this->notice = \App\Support\ProviderText::neutral($e->getMessage());
        }
        $this->frameQuoting = null;
        $this->frameQuoteId = null;
    }

    /** Confirming a generated frame maps it to Input 1 (start) or Input 2 (end). Never automatic. */
    public function useFrame(int $id, string $slot): void
    {
        $qc = QuickCreation::where('user_id', auth()->id())->where('kind', 'image')->findOrFail($id);
        if (! $qc->asset_id || in_array($qc->status, ['generating', 'failed', 'cancelled'], true)) {
            $this->notice = 'This frame is not ready.';

            return;
        }
        $this->slot = $slot === 'end' ? 'end' : 'start';
        $this->pickFrame($qc->asset_id);
        $this->notice = ucfirst($this->slot).' frame confirmed as Input '.($this->slot === 'end' ? '2' : '1').'.';
    }

    /* ------------------------------------------------------------------ video */

    public function openQuote(): void
    {
        $this->notice = $this->start ? '' : 'Choose a start frame.';
        if (! $this->start) {
            $this->quoting = false;

            return;
        }
        $cfg = GenerationService::model('video_models', $this->model);
        $this->quote('quick_video', $this->model, QuickGenerator::videoInputs($this->settings()), $this->model ? QuickGenerator::videoQuote($this->model, $this->duration) : null, $cfg, $this->duration);
    }

    private function settings(): array
    {
        return ['model' => $this->model, 'prompt' => $this->prompt, 'start' => $this->start, 'end' => $this->end, 'duration' => $this->duration, 'motion' => $this->motion];
    }

    public function regenerate(int $id): void
    {
        $qc = QuickCreation::where('user_id', auth()->id())->where('kind', 'video')->findOrFail($id);
        $p = $qc->data['params'] ?? [];
        $this->model = GenerationService::model('video_models', $qc->data['model'] ?? '') ? $qc->data['model'] : $this->model;
        $this->duration = (int) ($p['duration'] ?? $this->duration);
        $this->motion = (string) ($p['motion'] ?? $this->motion);
        $this->prompt = trim(str_replace((string) QuickStudio::motionText($this->motion), '', (string) ($qc->data['prompt'] ?? '')));
        $ids = (array) ($qc->data['reference_asset_ids'] ?? []);
        $this->start = $ids[0] ?? $this->start;
        $this->end = $p['end_version_id'] ? ($ids[1] ?? null) : null;
        $this->openQuote();
    }

    public function confirm(QuickGenerator $g): void
    {
        try {
            $qc = $g->startVideo(auth()->user(), $this->settings() + ['quote' => $this->quoteId]);
        } catch (RuntimeException $e) {
            $this->fail($e);

            return;
        }
        $this->quoting = false;
        $this->quoteId = null;
        $this->notice = 'Submitted once ('.$qc->generation?->display_id.'). The video appears below for instant review as a Pending creation.';
    }

    public function render()
    {
        $models = array_filter(GenerationService::models('video_models'), fn ($m) => \App\Support\Admin\ModelCatalogue::eligible($m, auth()->user()));
        $imageModels = array_filter(config('cgstudio.ai.models'), fn ($m) => empty($m['needs_references']));
        $frameResults = [];
        foreach (['start', 'end'] as $s) {
            $frameResults[$s] = QuickCreation::with('asset.currentVersion', 'generation')->where('user_id', auth()->id())->where('kind', 'image')
                ->where('data->frame_slot', $s)->latest('id')->limit(4)->get()->each->syncStatus();
        }
        [$strip, $total, $pages, $prefixes] = $this->strip(['video']);

        return view('livewire.quick.video', [
            'models' => $models, 'cfg' => $models[$this->model] ?? null, 'images' => $this->quick()->media(auth()->user(), 'image'), 'imageModels' => $imageModels,
            'quote' => $this->model ? QuickGenerator::videoQuote($this->model, $this->duration) : null, 'results' => $this->recent('video'),
            'frameResults' => $frameResults, 'focusQc' => $this->focused(['video']), 'jobs' => $this->activeJobs(['video', 'image']),
            'strip' => $strip, 'stripTotal' => $total, 'stripPages' => $pages, 'prefixes' => $prefixes,
        ]);
    }
}
