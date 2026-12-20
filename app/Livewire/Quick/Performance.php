<?php

namespace App\Livewire\Quick;

use App\Models\QuickCreation;
use App\Services\Ai\QuickGenerator;
use App\Services\Generation\GenerationService;
use App\Services\Quick\QuickStudio;
use App\Support\MediaDuration;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use RuntimeException;

/** Route 07 — Voice & Human Performance: reference performance (≤ 30 s, with consent) → performance transfer. */
#[Layout('layouts.app')]
#[Title('Voice & Human Performance')]
class Performance extends QuickPage
{
    #[Url]
    public ?int $source = null;

    #[Url]
    public ?int $target = null;

    public string $take = 'Maya · turn and walk';

    public $declared = 12;

    public ?float $clientSeconds = null;

    public string $pick = 'Walk';

    public bool $consent = false;

    public string $model = '';

    public string $resolution = '';

    public function mount(): void
    {
        $this->model = array_key_first(GenerationService::models('performance_models')) ?? '';
        $this->resolution = GenerationService::model('performance_models', $this->model)['resolutions'][0] ?? '';
    }

    public function updatedModel(): void
    {
        $r = GenerationService::model('performance_models', $this->model)['resolutions'] ?? [];
        $this->resolution = in_array($this->resolution, $r, true) ? $this->resolution : ($r[0] ?? '');
        $this->quoting = false;
    }

    public function pickMove(string $p): void
    {
        if (array_key_exists($p, QuickStudio::PERFORMANCE_PICKS)) {
            $this->pick = $p;
        }
    }

    public function pickTarget(int $assetId): void
    {
        try {
            $this->quick()->ownedAsset(auth()->user(), $assetId, 'image');
            $this->target = $assetId;
        } catch (RuntimeException $e) {
            $this->notice = \App\Support\ProviderText::neutral($e->getMessage());
        }
        $this->quoting = false;
    }

    public function uploadTarget(): void
    {
        if ($qc = $this->storeUpload('image')) {
            $this->pickTarget($qc->asset_id);
        }
    }

    protected function sourceCreation(): ?QuickCreation
    {
        return $this->source ? QuickCreation::with('asset.currentVersion')->where('user_id', auth()->id())->where('kind', 'performance')->where('status', 'uploaded')->find($this->source) : null;
    }

    /** Saves the reference clip (free) after checking length and consent. */
    public function loadReference(): void
    {
        $this->notice = '';
        if (! $this->consent) {
            $this->notice = 'Load a video up to 30 seconds and confirm consent.';

            return;
        }
        if (! $this->upload) {
            $this->notice = 'Choose the reference video first.';

            return;
        }
        $seconds = MediaDuration::seconds($this->upload->getRealPath(), $this->upload->getClientOriginalExtension());
        $seconds ??= ($this->clientSeconds > 0 ? (float) $this->clientSeconds : null);
        if ($seconds === null || $seconds > config('cgstudio.quick.max_seconds', 30) + 0.05) {
            $this->notice = $seconds === null ? 'Could not read the length of this video. Export it as MP4 or WebM and try again.'
                : 'This clip is '.number_format($seconds, 1).' s. Reference performances are limited to 30 seconds in one piece; trim it and load it again.';

            return;
        }
        $declared = (int) $this->declared;
        if ($declared < 1 || $declared > 30) {
            $this->notice = 'Declared duration must be 1–30 seconds.';

            return;
        }
        $qc = $this->storeUpload('video', ['kind' => 'performance', 'seconds' => round($seconds, 2), 'declared' => $declared, 'consent' => true,
            'consent_at' => now()->toIso8601String(), 'take' => mb_substr(trim($this->take), 0, 120)]);
        if ($qc) {
            $qc->update(['title' => mb_substr(trim($this->take) ?: $qc->title, 0, 150)]);
            $this->source = $qc->id;
            $this->notice = 'Reference saved (free): '.number_format($seconds, 1).' s. Choose the target image, then request the transfer.';
        }
    }

    public function openQuote(): void
    {
        $this->notice = '';
        if (! $this->sourceCreation() || ! $this->consent) {
            $this->notice = 'Load a video up to 30 seconds and confirm consent.';

            return;
        }
        if (! $this->target) {
            $this->notice = 'Choose the target image (who should perform).';

            return;
        }
        $this->quoting = true;
    }

    public function confirm(QuickGenerator $g): void
    {
        $src = $this->sourceCreation();
        if (! $src) {
            $this->notice = 'Load the reference video first.';

            return;
        }
        try {
            $g->startPerformance(auth()->user(), $src, ['model' => $this->model, 'resolution' => $this->resolution, 'target' => $this->target, 'pick' => $this->pick]);
        } catch (RuntimeException $e) {
            $this->fail($e);

            return;
        }
        $this->quoting = false;
        $this->notice = 'Submitted once. The performance video appears below as a Pending creation.';
    }

    public function render()
    {
        $models = GenerationService::models('performance_models');
        $src = $this->sourceCreation();
        $seconds = (float) ($src?->data['seconds'] ?? 0);

        return view('livewire.quick.performance', [
            'models' => $models, 'cfg' => $models[$this->model] ?? null, 'src' => $src, 'seconds' => $seconds,
            'images' => $this->quick()->media(auth()->user(), 'image'),
            'quote' => ($src && $this->model) ? QuickGenerator::performanceQuote($this->model, $seconds, $this->resolution) : null,
            'results' => QuickCreation::with('asset.currentVersion', 'generation')->where('user_id', auth()->id())->where('kind', 'performance')
                ->where('status', '!=', 'uploaded')->latest()->limit(6)->get()->each->syncStatus(),
        ]);
    }
}
