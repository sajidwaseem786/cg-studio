<?php

namespace App\Livewire\Quick;

use App\Services\Ai\QuickGenerator;
use App\Services\Quick\QuickStudio;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use RuntimeException;

/** Route 03 — Image Creation. */
#[Layout('layouts.app')]
#[Title('Image Creation')]
class Image extends QuickPage
{
    public string $prompt = '';

    public string $style = 'Cinematic';

    public string $aspect = '16:9';

    public int $strength = 75;

    /** @var int[] reference asset ids (own creations) */
    #[Url(as: 'ref')]
    public array $refs = [];

    public string $model = 'fal-ai/flux-2-pro';

    public function mount(): void
    {
        $this->refs = array_values(array_filter(array_map('intval', $this->refs)));
        if ($this->refs) {
            $this->model = 'fal-ai/flux-2-pro/edit';
        }
    }

    public function pickStyle(string $s): void
    {
        if (array_key_exists($s, QuickStudio::IMAGE_STYLES)) {
            $this->style = $s;
        }
    }

    public function toggleRef(int $assetId): void
    {
        if (in_array($assetId, $this->refs, true)) {
            $this->refs = array_values(array_diff($this->refs, [$assetId]));
        } elseif (count($this->refs) < config('cgstudio.quick.max_references', 3)) {
            try {
                $this->quick()->ownedAsset(auth()->user(), $assetId, 'image');
                $this->refs[] = $assetId;
            } catch (RuntimeException $e) {
                $this->notice = $e->getMessage();
            }
        } else {
            $this->notice = 'Use up to '.config('cgstudio.quick.max_references', 3).' reference images.';
        }
        $this->quoting = false;
    }

    public function uploadRef(): void
    {
        if ($qc = $this->storeUpload('image')) {
            $this->toggleRef($qc->asset_id);
            $this->notice = 'Reference saved to My creations (free).';
        }
    }

    public function openQuote(): void
    {
        $this->notice = '';
        if (trim($this->prompt) === '') {
            $this->notice = 'Describe the image first.';

            return;
        }
        $this->quoting = true;
    }

    public function confirm(QuickGenerator $g): void
    {
        try {
            $g->startImage(auth()->user(), ['model' => $this->model, 'prompt' => $this->prompt, 'style' => $this->style, 'aspect' => $this->aspect, 'strength' => $this->strength, 'refs' => $this->refs]);
        } catch (RuntimeException $e) {
            $this->fail($e);

            return;
        }
        $this->quoting = false;
        $this->notice = 'Submitted once to fal.ai. The result appears below as a Pending creation; nothing is approved automatically.';
    }

    public function render()
    {
        $models = config('cgstudio.ai.models');
        $cfg = $models[$this->model] ?? null;
        $usedRefs = ! empty($cfg['needs_references']) ? count($this->refs) : 0;

        return view('livewire.quick.image', [
            'models' => $models, 'cfg' => $cfg, 'images' => $this->quick()->media(auth()->user(), 'image'),
            'quote' => $cfg ? QuickGenerator::imageQuote($this->model, $usedRefs) : null, 'usedRefs' => $usedRefs,
            'results' => $this->recent('image'),
        ]);
    }
}
