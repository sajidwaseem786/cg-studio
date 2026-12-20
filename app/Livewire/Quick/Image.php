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

    protected array $quoted = ['prompt', 'style', 'aspect', 'strength', 'refs', 'model'];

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
                $this->notice = \App\Support\ProviderText::neutral($e->getMessage());
            }
        } else {
            $this->notice = 'Use up to '.config('cgstudio.quick.max_references', 3).' reference images.';
        }
        $this->quoting = false;
    }

    /** AM-009: references loaded through Quick Load (current environment only). */
    #[\Livewire\Attributes\On('quick-loaded')]
    public function quickLoaded(string $target, array $ids): void
    {
        if ($target !== 'refs') {
            return;
        }
        foreach ($ids as $id) {
            if (! in_array((int) $id, $this->refs, true)) {
                $this->toggleRef((int) $id);
            }
        }
    }

    /** AM-001 regenerate: the same settings, always with a fresh quote and explicit confirmation. */
    public function regenerate(int $id): void
    {
        $qc = \App\Models\QuickCreation::where('user_id', auth()->id())->where('kind', 'image')->findOrFail($id);
        $p = $qc->data['params'] ?? [];
        $this->prompt = (string) mb_substr(explode(' Visual style:', (string) ($qc->data['prompt'] ?? ''))[0], 0, 2000);
        $this->style = $p['style'] ?? $this->style;
        $this->aspect = $p['aspect'] ?? $this->aspect;
        $this->strength = (int) ($p['strength'] ?? $this->strength);
        $this->model = isset(config('cgstudio.ai.models')[$qc->data['model'] ?? '']) ? $qc->data['model'] : $this->model;
        $this->refs = array_values(array_map('intval', (array) ($qc->data['reference_asset_ids'] ?? [])));
        $this->openQuote();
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
        $cfg = config('cgstudio.ai.models')[$this->model] ?? null;
        $used = ! empty($cfg['needs_references']) ? count($this->refs) : 0;
        $this->quote('quick_image', $this->model, QuickGenerator::imageInputs($this->settings()), $cfg ? QuickGenerator::imageQuote($this->model, $used) : null, $cfg);
    }

    private function settings(): array
    {
        return ['model' => $this->model, 'prompt' => $this->prompt, 'style' => $this->style, 'aspect' => $this->aspect, 'strength' => $this->strength, 'refs' => $this->refs];
    }

    public function confirm(QuickGenerator $g): void
    {
        try {
            $qc = $g->startImage(auth()->user(), $this->settings() + ['quote' => $this->quoteId]);
        } catch (RuntimeException $e) {
            $this->fail($e);

            return;
        }
        $this->quoting = false;
        $this->quoteId = null;
        $this->notice = 'Submitted once ('.$qc->generation?->display_id.'). The result appears below for instant review as a Pending creation; nothing is approved automatically.';
    }

    public function render()
    {
        $models = array_filter(config('cgstudio.ai.models'), fn ($m) => \App\Support\Admin\ModelCatalogue::eligible($m, auth()->user()));
        $cfg = $models[$this->model] ?? null;
        [$strip, $total, $pages, $prefixes] = $this->strip(['image']);
        $usedRefs = ! empty($cfg['needs_references']) ? count($this->refs) : 0;

        return view('livewire.quick.image', [
            'models' => $models, 'cfg' => $cfg, 'images' => $this->quick()->media(auth()->user(), 'image'),
            'quote' => $cfg ? QuickGenerator::imageQuote($this->model, $usedRefs) : null, 'usedRefs' => $usedRefs,
            'results' => $this->recent('image'), 'focusQc' => $this->focused(['image']), 'jobs' => $this->activeJobs(['image']),
            'strip' => $strip, 'stripTotal' => $total, 'stripPages' => $pages, 'prefixes' => $prefixes,
        ]);
    }
}
