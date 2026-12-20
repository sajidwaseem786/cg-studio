<?php

namespace App\Livewire\Review;

use App\Models\Activity;
use App\Models\FrameAnnotation;
use App\Models\Project;
use App\Models\Shot;
use App\Services\Ai\ShotFrameGenerator;
use App\Services\Generation\GenerationService;
use App\Services\Review\Annotations;
use App\Services\Shots\ShotService;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use RuntimeException;

/**
 * Review Center for a shot frame (I08 review vs action + I10 intelligent visual annotation).
 * Findings and marks are free; "Reject & Correct" freezes a correction snapshot without charging.
 * Regeneration is a separate, quoted and explicitly confirmed fal.ai job that creates a NEW draft version —
 * the reviewed version is never overwritten. A correction with Square X marks runs on a mask-based fill model
 * (fill_models) with the removal mask; other corrections use the normal reference-guided frame models.
 */
#[Layout('layouts.app')]
#[Title('Review Center')]
class FrameReview extends Component
{
    public const CRITERIA = [
        'Character' => ['Wrong identity / face', 'Wrong age or body', 'Wrong wardrobe', 'Excellent identity match'],
        'Emotion' => ['Wrong emotion', 'Too strong', 'Too weak', 'Emotion matches'],
        'Camera' => ['Wrong framing', 'Wrong angle', 'Wrong movement or speed', 'Camera accurate'],
        'Lighting' => ['Too dark', 'Too bright', 'Wrong direction or shadows', 'Lighting accurate'],
        'Environment' => ['Wrong location', 'Missing prop', 'Continuity issue', 'Continuity maintained'],
        'Quality' => ['Distortion / artifacts', 'Flicker / instability', 'Poor resolution', 'Production quality'],
        'Story' => ['Incorrect action', 'Timing mismatch', 'Matches Director Vision', 'Creative alternative accepted'],
    ];

    public Project $project;

    public Shot $shot;

    public string $frame = 'start';

    public array $findings = [];

    public string $notes = '';

    public ?string $promptEdit = null;

    public bool $showPrompt = true;

    public bool $reuse = false;

    public string $model = '';

    public bool $quoting = false;

    public string $notice = '';

    public function mount(Project $project, Shot $shot, string $frame): void
    {
        abort_unless($shot->project_id === $project->id && in_array($frame, ['start', 'end'], true), 404);
        $this->authorize('view', $project);
        $this->project = $project;
        $this->shot = $shot;
        $this->frame = $frame;
        abort_unless($this->asset()?->currentVersion, 404);
        $a = $this->annotation();
        $this->findings = $a->findings ?? [];
        $this->notes = (string) $a->notes;
        $this->promptEdit = $a->prompt_edit;
        $this->reuse = (bool) $a->reuse_source;
        $this->model = (string) array_key_first(GenerationService::models('models'));
    }

    private function asset()
    {
        return $this->shot->fresh()->frame($this->frame);
    }

    /** Working annotation for the CURRENT version (unsaved instance until something changes). */
    private function annotation(): FrameAnnotation
    {
        $asset = $this->asset();
        $v = $asset->currentVersion;
        $a = FrameAnnotation::firstOrNew(['asset_version_id' => $v->id], [
            'project_id' => $this->project->id, 'shot_id' => $this->shot->id, 'frame' => $this->frame, 'asset_id' => $asset->id, 'marks' => [], 'status' => 'draft', 'reuse_source' => false,
        ]);
        if (! $a->source_width) {
            $size = @getimagesizefromstring(Storage::disk($v->disk)->get($v->path) ?: '');
            [$a->source_width, $a->source_height] = $size ? [$size[0], $size[1]] : [null, null];
        }

        return $a;
    }

    private function locked(): bool
    {
        $s = $this->asset()->status;

        return $s === 'approved' || $this->annotation()->status !== 'draft';
    }

    private function editable(): FrameAnnotation
    {
        $this->authorize('update', $this->project);
        if ($this->locked()) {
            throw new RuntimeException('This version is approved or already rejected — marks are read-only.');
        }

        return $this->annotation();
    }

    /** Called by the drawing surface with the full mark list (vector metadata only). */
    public function saveMarks(array $marks): void
    {
        try {
            $a = $this->editable();
        } catch (RuntimeException $e) {
            $this->notice = \App\Support\ProviderText::neutral($e->getMessage());

            return;
        }
        $clean = Annotations::clean($marks);
        $added = array_slice($clean, count($a->marks ?? []));
        foreach ($added as $m) {
            $this->findings[Annotations::findingFor($m['kind'])] = ['status' => 'Reject', 'reason' => $m['kind'] === 'erase' ? 'Square X: remove object and reconstruct background' : 'Visual correction marked'];
        }
        $a->fill(['marks' => $clean, 'findings' => $this->findings])->save();
        $this->promptEdit = null;
        $a->update(['prompt_edit' => null]);
    }

    public function updated($name): void
    {
        if (str_starts_with($name, 'findings') || in_array($name, ['notes', 'reuse', 'promptEdit'], true)) {
            try {
                $a = $this->editable();
            } catch (RuntimeException) {
                return;
            }
            $this->validate(['notes' => 'nullable|string|max:3000', 'promptEdit' => 'nullable|string|max:8000', 'findings.*.status' => 'nullable|in:Unreviewed,Pass,Reject', 'findings.*.reason' => 'nullable|string|max:200']);
            $a->fill(['findings' => $this->findings, 'notes' => $this->notes, 'reuse_source' => $this->reuse, 'prompt_edit' => $this->promptEdit])->save();
        }
    }

    public function restorePrompt(): void
    {
        $this->promptEdit = null;
        $this->updated('promptEdit');
    }

    public function approve(ShotService $s): void
    {
        $this->authorize('update', $this->project);
        $a = $this->annotation();
        if ($a->exists && $a->hasErase()) {
            $this->notice = 'An active Square X prevents approval. Remove the removal mark, or Reject & Correct.';

            return;
        }
        if (collect($this->findings)->contains(fn ($f) => ($f['status'] ?? '') === 'Reject')) {
            $this->notice = 'Some findings are set to Reject — use Reject & Correct, or change them first.';

            return;
        }
        $s->setFrameStatus($this->shot, $this->frame, 'approved');
        $this->notice = 'Frame approved and locked.';
    }

    /** Free: freezes the correction snapshot and rejects the reviewed version. */
    public function rejectAndCorrect(ShotService $s): void
    {
        try {
            $a = $this->editable();
        } catch (RuntimeException $e) {
            $this->notice = \App\Support\ProviderText::neutral($e->getMessage());

            return;
        }
        if (! $a->marks && $this->promptEdit === null && ! collect($this->findings)->contains(fn ($f) => ($f['status'] ?? '') === 'Reject') && trim($this->notes) === '') {
            $this->notice = 'Mark the image or set a finding to Reject first.';

            return;
        }
        $a->fill(['findings' => $this->findings, 'notes' => $this->notes, 'reuse_source' => $this->reuse, 'prompt_edit' => $this->promptEdit])->save();
        $a->update(['status' => 'saved', 'correction' => [
            'prompt' => Annotations::prompt($a), 'marks' => $a->marks, 'removalMask' => Annotations::maskSpec($a),
            'reuse' => $this->reuse, 'source' => ['asset_id' => $a->asset_id, 'version_id' => $a->asset_version_id], 'saved_at' => now()->toIso8601String(),
        ]]);
        $s->setFrameStatus($this->shot, $this->frame, 'rejected');
        Activity::log($this->project, 'review.correction', 'Reject & Correct saved for '.$this->shot->code().' '.$this->frame.' frame ('.count($a->marks).' marks) — no charge');
        $this->notice = 'Correction saved (free). Review the regeneration quotation when ready.';
    }

    public function openQuote(): void
    {
        $a = $this->annotation();
        if ($a->status !== 'saved') {
            $this->notice = 'Save a correction with Reject & Correct first.';

            return;
        }
        $this->model = (string) array_key_first(GenerationService::models($this->group($a)));
        $this->quoting = true;
    }

    /** Square X corrections need a mask model; everything else uses the frame models. */
    private function group(FrameAnnotation $a): string
    {
        return ($a->correction['removalMask'] ?? null) || Annotations::maskSpec($a) ? 'fill_models' : 'models';
    }

    /** Paid: only after the user confirmed the quote. Creates a new pending version via the normal frame job. */
    public function confirmRegeneration(ShotFrameGenerator $g, \App\Services\Ai\V140Generator $fill): void
    {
        $this->authorize('update', $this->project);
        $a = $this->annotation();
        if ($a->status !== 'saved' || ! $a->correction) {
            $this->notice = 'This correction was already used or is not saved.';

            return;
        }
        $this->validate(['model' => ['required', Rule::in(array_keys(GenerationService::models($this->group($a))))]]);
        try {
            $gen = $this->group($a) === 'fill_models'
                ? $fill->startFill($a, $this->shot, $this->frame, auth()->user(), $this->model)
                : $g->start($this->shot, $this->frame, auth()->user(), ['model' => $this->model, 'notes' => $a->correction['prompt'],
                'extra_references' => $a->correction['reuse'] ? [$a->asset_id] : []]);
        } catch (RuntimeException $e) {
            $this->notice = \App\Support\ProviderText::neutral($e->getMessage());

            return;
        }
        $a->update(['status' => 'used', 'ai_generation_id' => $gen->id]);
        $this->quoting = false;
        $this->notice = 'Regeneration requested. The result arrives as a new Draft version for review — the rejected version stays unchanged.';
    }

    public function render()
    {
        $asset = $this->asset();
        $a = $this->annotation();
        $group = $this->group($a);
        $models = GenerationService::models($group);
        $refs = app(ShotFrameGenerator::class)->referenceIds($this->shot, $this->frame);
        if (! isset($models[$this->model])) {
            $this->model = (string) array_key_first($models);
        }

        return view('livewire.review.frame-review', [
            'asset' => $asset, 'version' => $asset->currentVersion, 'a' => $a, 'locked' => $this->locked(),
            'prompt' => $a->status === 'draft' ? Annotations::prompt($a->fill(['findings' => $this->findings, 'notes' => $this->notes, 'prompt_edit' => $this->promptEdit])) : ($a->correction['prompt'] ?? ''),
            'mask' => Annotations::maskSpec($a), 'models' => $models,
            'estimate' => $group === 'fill_models' ? GenerationService::estimate($models[$this->model] ?? null, \App\Services\Ai\V140Generator::frameMegapixels($a))
                : GenerationService::imageEstimate($this->model, count($refs) + ($a->reuse_source ? 1 : 0)),
        ]);
    }
}
