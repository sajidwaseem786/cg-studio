<?php

namespace App\Livewire\Generation;

use App\Models\AiGeneration;
use App\Models\AiModelPreset;
use App\Models\Project;
use App\Models\Shot;
use App\Services\Generation\GenerationService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Generation Overview (V1.40 route generation): Universal Generation Center — every shot operation
 * (start frame, end frame, production video, dialogue) with its dependency status and estimate,
 * plus the shot readiness table. Dependent jobs stay blocked until their inputs are approved.
 * Batch: the selected Ready jobs are quoted together and run only after one explicit confirmation.
 * Each job is submitted once (no automatic retry) and every result arrives as a new pending version.
 */
#[Layout('layouts.app')]
#[Title('Generation')]
class Overview extends Component
{
    public Project $project;

    #[Url]
    public string $mode = 'Guided';

    #[Url]
    public string $scope = 'all';

    #[Url]
    public string $filter = 'All';

    public array $selected = [];

    public bool $confirming = false;

    public array $batchReport = [];

    public function mount(Project $project): void
    {
        $this->authorize('view', $project);
    }

    /** @return array<int, array> */
    private function operations($shots): array
    {
        $img = GenerationService::models('models');
        $vid = GenerationService::models('video_models');
        $imgId = AiModelPreset::pick('frame', $img);
        $vidId = AiModelPreset::pick('final', $vid);
        $ops = [];
        foreach ($shots as $s) {
            $planned = $s->framing && $s->angle;
            foreach (['start' => 'Start frame', 'end' => 'End frame'] as $w => $label) {
                $f = $s->frame($w);
                [$st, $why] = match (true) {
                    $f?->status === 'approved' => ['Approved', 'Approved frame'],
                    $f && in_array($f->status, ['under_review', 'draft', 'processing'], true) => ['Review', 'Review the pending frame'],
                    ! $planned => ['Blocked', 'Plan framing and angle in Director Vision'],
                    default => ['Ready', 'Director Vision planned'],
                };
                $ops[] = ['key' => "{$s->id}-{$w}", 'shot' => $s, 'op' => $label, 'status' => $st, 'why' => $why,
                    'usd' => GenerationService::estimate($img[$imgId] ?? null, 1), 'url' => route('shots.show', [$this->project, $s, 'tab' => 'frames'])];
            }
            $v = $s->videoAsset;
            [$st, $why] = match (true) {
                $v?->status === 'approved' => ['Approved', 'Approved take'],
                (bool) $v => ['Review', 'Review the latest take'],
                $s->readyForVideo() => ['Ready', 'Shot and both frames approved'],
                ! $s->framesApproved() => ['Blocked', 'Approve start and end frames'],
                default => ['Blocked', 'Approve the shot'],
            };
            $dur = max(1, (float) $s->duration_seconds ?: 5);
            $ops[] = ['key' => "{$s->id}-video", 'shot' => $s, 'op' => 'Production video', 'status' => $st, 'why' => $why,
                'usd' => GenerationService::estimate($vid[$vidId] ?? null, $dur), 'url' => route('generation.shot', [$this->project, $s])];
            if (trim((string) $s->dialogue) !== '' || $s->audioTracks->isNotEmpty()) {
                // I12 readiness: missing / unapproved dialogue audio and invalid voice authorizations. Cloned voices stay optional.
                $tracks = $s->audioTracks->filter(fn ($t) => trim((string) $t->text) !== '' || $t->asset_id);
                $missing = $tracks->filter(fn ($t) => ! $t->asset)->count();
                $pending = $tracks->filter(fn ($t) => $t->asset && $t->asset->status !== 'approved')->count();
                $revoked = $tracks->filter(function ($t) {
                    $pid = $t->effectiveVoice()['voice_profile_id'] ?? null;

                    return $pid && ($vp = \App\Models\VoiceProfile::find($pid)) && app(\App\Services\Voice\VoiceStudio::class)->authorizationProblem($vp, 'generate', $vp->project_id);
                })->count();
                [$vst, $vwhy] = match (true) {
                    $revoked > 0 => ['Blocked', "{$revoked} line(s) use a voice whose authorization is revoked or expired"],
                    $tracks->isNotEmpty() && $missing === 0 && $pending === 0 => ['Approved', 'All dialogue audio approved'],
                    $pending > 0 => ['Review', "{$pending} dialogue audio line(s) to review".($missing ? ", {$missing} missing" : '')],
                    default => ['Specialist', ($missing ? "{$missing} line(s) missing dialogue audio — " : '').'prepare and approve each dialogue line in its existing workspace'],
                };
                $ops[] = ['key' => "{$s->id}-voice", 'shot' => $s, 'op' => 'Dialogue / voice', 'status' => $vst, 'why' => $vwhy,
                    'usd' => null, 'url' => route('generation.shot', [$this->project, $s, 'tab' => 'audio'])];
            }
        }

        return $ops;
    }

    public function selectAllReady(): void
    {
        $this->selected = collect($this->operations($this->shots()))->where('status', 'Ready')->pluck('key')->all();
    }

    /** Paid: runs only from the confirmation dialog. Stops nothing else on a single failure; reports each job. */
    public function confirmBatch(\App\Services\Ai\ShotFrameGenerator $frames, \App\Services\Ai\ShotVideoGenerator $videos): void
    {
        $this->authorize('update', $this->project);
        $ops = collect($this->operations($this->shots()))->where('status', 'Ready')->whereIn('key', $this->selected);
        $img = GenerationService::models('models');
        $vid = GenerationService::models('video_models');
        $imgId = AiModelPreset::pick('frame', $img);
        $vidId = AiModelPreset::pick('final', $vid);
        $report = [];
        foreach ($ops as $o) {
            $label = $o['shot']->code().' · '.$o['op'];
            try {
                if (str_ends_with($o['key'], '-video')) {
                    $videos->start($o['shot'], auth()->user(), ['model' => $vidId, 'duration' => $this->videoDuration($vid[$vidId] ?? [], $o['shot'])]);
                } else {
                    $which = str_ends_with($o['key'], '-start') ? 'start' : 'end';
                    $model = $frames->referenceIds($o['shot'], $which) ? $imgId : (collect($img)->filter(fn ($m) => empty($m['needs_references']))->keys()->first() ?? $imgId);
                    $frames->start($o['shot'], $which, auth()->user(), ['model' => $model]);
                }
                $report[] = '✓ '.$label.' requested';
            } catch (\RuntimeException $e) {
                $report[] = '✗ '.$label.': '.\App\Support\ProviderText::neutral($e->getMessage());
            }
        }
        $this->batchReport = $report;
        $this->selected = [];
        $this->confirming = false;
    }

    private function videoDuration(array $cfg, Shot $s): int
    {
        $d = (int) round((float) $s->duration_seconds ?: 5);
        $options = $cfg['durations'] ?? [5];

        return collect($options)->sortBy(fn ($x) => abs($x - $d))->first();
    }

    private function shots()
    {
        $q = $this->project->shots()->with(['storyboard', 'startFrame', 'endFrame', 'videoAsset.currentVersion', 'audioTracks.asset', 'panel.asset.currentVersion']);
        if ($this->scope !== 'all') {
            $q->where('analysis_scene_id', (int) $this->scope);
        }

        return $q->get();
    }

    public function render()
    {
        $shots = $this->shots();
        $ops = collect($this->operations($shots));
        $this->selected = array_values(array_intersect($this->selected, $ops->where('status', 'Ready')->pluck('key')->all()));
        $scenes = ($this->project->approvedAnalysis ?? $this->project->analyses()->first())?->scenes()->get() ?? collect();

        return view('livewire.generation.overview', [
            'shots' => $shots,
            'ops' => $this->filter === 'All' ? $ops : $ops->where('status', $this->filter),
            'counts' => ['Ready' => $ops->where('status', 'Ready')->count(), 'Blocked' => $ops->where('status', 'Blocked')->count(), 'Review' => $ops->where('status', 'Review')->count(), 'Approved' => $ops->where('status', 'Approved')->count()],
            'selTotal' => $ops->whereIn('key', $this->selected)->sum('usd'),
            'scenes' => $scenes,
            'seconds' => $shots->sum('duration_seconds'),
            'running' => AiGeneration::where('project_id', $this->project->id)->whereIn('status', ['queued', 'submitted', 'running'])->count(),
            'approvedTakes' => $shots->filter(fn ($s) => $s->videoAsset?->status === 'approved')->count(),
        ]);
    }
}
