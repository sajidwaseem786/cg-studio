<?php

namespace App\Services\Ai;

use App\Jobs\RunAiGeneration;
use App\Models\Activity;
use App\Models\AiGeneration;
use App\Models\BridgeShot;
use App\Models\User;
use App\Services\Generation\GenerationService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Bridge shot video: from the approved END frame of the last shot of one sequence to the
 * approved START frame of the first shot of the next (same fal.ai start+end frame models as shots).
 * No transition effects — a real camera move; dissolves etc. stay in DaVinci Resolve.
 */
class BridgeVideoGenerator extends ShotVideoGenerator
{
    public function bridgePrompt(BridgeShot $bridge): string
    {
        $keep = collect($bridge->continuity ?? [])->map(fn ($c) => mb_strtolower(BridgeShot::CONTINUITY[$c] ?? $c))->implode(', ');

        return Str::limit(implode(' ', array_filter([
            \App\Support\VisualStyle::video($bridge->project).' Bridge shot: one continuous camera move that carries the story from the first image to the last image.',
            $bridge->notes ? 'What happens: '.$bridge->notes : null,
            $keep ? "Keep continuous: {$keep}." : null,
            'Start exactly on the first frame and end exactly on the last frame. No cuts, no dissolves, no fades, no text.',
        ])), 2450, '');
    }

    public function startBridge(BridgeShot $bridge, User $user, array $o): AiGeneration
    {
        $bridge->loadMissing(['fromShot.endFrame', 'toShot.startFrame', 'fromStoryboard', 'toStoryboard']);
        if (! $bridge->readyForVideo()) {
            throw new RuntimeException('Approve the bridge (with both boundary frames approved) before generating its video.');
        }
        $cfg = $this->gen->assertModel('video_models', $o['model'] ?? null);
        $duration = (int) ($o['duration'] ?? 0);
        if (! in_array($duration, $cfg['durations'], true)) {
            throw new RuntimeException('This model supports '.implode(', ', $cfg['durations']).' seconds.');
        }
        $end = $bridge->fromShot->endFrame;
        $start = $bridge->toShot->startFrame;
        $gen = AiGeneration::create([
            'project_id' => $bridge->project_id, 'user_id' => $user->id, 'subject_type' => BridgeShot::class, 'subject_id' => $bridge->id,
            'purpose' => 'bridge_video', 'provider' => 'fal', 'model' => $o['model'], 'prompt' => $this->bridgePrompt($bridge),
            'params' => [
                'adapter' => $cfg['adapter'], 'duration' => $duration, 'planned_seconds' => $bridge->duration_seconds,
                'aspect_ratio' => self::aspect($bridge->project->aspect_ratio),
                // The bridge starts on the outgoing shot's END frame and ends on the incoming shot's START frame.
                'start_version_id' => $end->current_version_id, 'end_version_id' => $start->current_version_id,
                'continuity' => $bridge->continuity,
            ],
            'reference_asset_ids' => [$end->id, $start->id], 'estimated_cost' => GenerationService::estimate($cfg, $duration), 'status' => 'queued',
        ]);
        RunAiGeneration::dispatch($gen->id);
        Activity::log($bridge->project, 'ai.started', "Bridge video requested for {$bridge->label()} with {$cfg['label']} ({$duration} s, est. ".\App\Support\Coins::label((float) $gen->estimated_cost).')');

        return $gen;
    }

    public function storeResults(AiGeneration $gen, array $result): array
    {
        $bridge = $gen->subject;
        if (! $bridge instanceof BridgeShot) {
            throw new RuntimeException('The bridge for this generation no longer exists.');
        }
        $url = $result['video']['url'] ?? null;
        if (! $url) {
            throw new RuntimeException('fal.ai returned no video.');
        }
        $tmp = tempnam(sys_get_temp_dir(), 'falb');
        file_put_contents($tmp, $this->fal->download($url));
        try {
            $asset = $this->gen->storeBridgeVideo($bridge, new UploadedFile($tmp, "bridge-{$bridge->id}-ai-g{$gen->id}.mp4", null, null, true),
                $gen->user ?? $bridge->project->user, "AI bridge video (".\App\Support\ProviderText::model($gen->model)." · job #{$gen->id})", $gen, $gen->reference_asset_ids ?? []);
        } finally {
            @unlink($tmp);
        }

        return [$asset->id];
    }
}
