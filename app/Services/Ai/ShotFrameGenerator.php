<?php

namespace App\Services\Ai;

use App\Jobs\RunAiGeneration;
use App\Models\Activity;
use App\Models\AiGeneration;
use App\Models\Shot;
use App\Models\StoryboardPanel;
use App\Models\User;
use App\Services\Characters\CharacterService;
use App\Services\Shots\ShotDefaults;
use App\Services\Shots\ShotService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * AI start / end frames through fal.ai (same switched-off setup as Modules 3–4).
 * References sent: the storyboard panel image, approved character images and, for an
 * end frame, the start frame — so the two frames match. Results become a Draft version.
 */
class ShotFrameGenerator
{
    public function __construct(private FalClient $fal, private CharacterImageGenerator $characters, private ShotService $shots) {}

    public function buildPrompt(Shot $shot, string $which, string $notes = ''): string
    {
        $framing = StoryboardPanel::FRAMINGS[$shot->framing] ?? null;
        $names = collect($shot->characters ?? [])->map(fn ($n) => CharacterService::displayName($n))->implode(' and ');
        $path = $shot->camera_path['points'] ?? [];
        $parts = [
            \App\Support\VisualStyle::still($shot->project).', '.($which === 'end' ? 'the LAST frame of the shot' : 'the FIRST frame of the shot').'.',
            $framing ? "{$framing[0]} shot, ".(int) $shot->lens_mm.'mm lens, '.mb_strtolower(StoryboardPanel::ANGLES[$shot->angle] ?? 'eye level').'.' : null,
            $names ? "Characters: {$names}." : null,
            $shot->location ? 'Location: '.Str::title(mb_strtolower($shot->location)).($shot->time_of_day ? ', '.mb_strtolower($shot->time_of_day) : '').'.' : null,
            $shot->action ? 'Action: '.$shot->action : null,
            $shot->movement !== 'static' && count($path) > 1 ? 'Camera '.mb_strtolower(StoryboardPanel::MOVEMENTS[$shot->movement] ?? '').($which === 'end' ? ' has finished' : ' is about to start').'.' : null,
            'Lighting: '.ShotDefaults::lightingSummary($shot->lighting),
            ($e = $shot->exposure) ? "Exposure: subject around {$e['subject_ire']} IRE, background around {$e['background_ire']} IRE, no clipped highlights." : null,
            trim($notes) !== '' ? 'Director notes: '.trim($notes).'.' : null,
            'Match the composition of the storyboard reference and keep character identity consistent with the reference images. No text.',
        ];

        return Str::limit(implode(' ', array_filter($parts)), 3500, '');
    }

    /** Storyboard image first, then approved character images, then (for the end frame) the start frame. */
    public function referenceIds(Shot $shot, string $which): array
    {
        $ids = [];
        if ($shot->panel?->asset_id) {
            $ids[] = $shot->panel->asset_id;
        }
        $names = array_map(fn ($n) => CharacterService::displayName($n), $shot->characters ?? []);
        foreach ($shot->project->characters()->whereIn('name', $names)->get() as $c) {
            if ($id = $c->approvedReferences()->firstWhere('is_primary', true)?->asset_id) {
                $ids[] = $id;
            }
        }
        if ($which === 'end' && $shot->start_frame_asset_id) {
            $ids[] = $shot->start_frame_asset_id;
        }

        return array_values(array_unique($ids));
    }

    public function start(Shot $shot, string $which, User $user, array $o): AiGeneration
    {
        $cfg = $this->characters->assertAvailable($o['model']);
        $refs = $cfg['needs_references'] ? $this->referenceIds($shot, $which) : [];
        // I10: optional reuse of the rejected source as a secondary reference (approved references stay first).
        if ($cfg['needs_references'] && ! empty($o['extra_references'])) {
            $refs = array_values(array_unique(array_merge($refs, array_map('intval', $o['extra_references']))));
        }
        if ($cfg['needs_references'] && ! $refs) {
            throw new RuntimeException('No reference images for this shot (storyboard image or approved character images). Add one, or use the text-only model.');
        }
        $gen = AiGeneration::create([
            'project_id' => $shot->project_id, 'user_id' => $user->id, 'subject_type' => Shot::class, 'subject_id' => $shot->id,
            'purpose' => 'shot_frame', 'provider' => 'fal', 'model' => $o['model'], 'prompt' => $this->buildPrompt($shot, $which, $o['notes'] ?? ''),
            'params' => ['frame' => $which, 'image_size' => $this->imageSize($shot), 'output_format' => 'png'],
            'reference_asset_ids' => $refs, 'estimated_cost' => \App\Services\Generation\GenerationService::imageEstimate($o['model'], count($refs)), 'status' => 'queued',
        ]);
        RunAiGeneration::dispatch($gen->id);
        Activity::log($shot->project, 'ai.started', 'AI '.mb_strtolower(Shot::FRAMES[$which])." requested for {$shot->code()} (est. ".\App\Support\Coins::label((float) $gen->estimated_cost).')');

        return $gen;
    }

    private function imageSize(Shot $shot): string|array
    {
        return match ($shot->project->aspect_ratio) {
            '9:16' => 'portrait_16_9', '2.39:1' => ['width' => 1434, 'height' => 600], default => 'landscape_16_9'
        };
    }

    public function input(AiGeneration $gen): array
    {
        $input = ['prompt' => $gen->prompt, 'image_size' => $gen->params['image_size'] ?? 'landscape_16_9', 'output_format' => 'png'];
        if ($gen->reference_asset_ids) {
            $input['image_urls'] = $this->characters->referenceInputs($gen->reference_asset_ids);
        }

        return $input;
    }

    public function storeResults(AiGeneration $gen, array $result): array
    {
        $shot = $gen->subject;
        if (! $shot instanceof Shot) {
            throw new RuntimeException('The shot for this generation no longer exists.');
        }
        $which = $gen->params['frame'] ?? 'start';
        $image = collect($result['images'] ?? [])->first(fn ($i) => ! empty($i['url']));
        if (! $image) {
            throw new RuntimeException('fal.ai returned no images.');
        }
        $bytes = str_starts_with($image['url'], 'data:') ? base64_decode(substr($image['url'], strpos($image['url'], ',') + 1)) : $this->fal->download($image['url']);
        $tmp = tempnam(sys_get_temp_dir(), 'falsh');
        file_put_contents($tmp, $bytes);
        try {
            $asset = $this->shots->setFrame($shot, $which, new UploadedFile($tmp, "{$shot->sceneCode()}-{$shot->shotCode()}-{$which}-ai-g{$gen->id}.png", null, null, true),
                $gen->user ?? $shot->project->user, "AI frame (".\App\Support\ProviderText::model($gen->model).", request {$gen->provider_request_id})");
        } finally {
            @unlink($tmp);
        }
        $asset->update(['tags' => array_values(array_unique(array_merge($asset->tags ?? [], ['ai-generated'])))]);

        return [$asset->id];
    }
}
