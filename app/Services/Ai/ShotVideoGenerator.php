<?php

namespace App\Services\Ai;

use App\Jobs\RunAiGeneration;
use App\Models\Activity;
use App\Models\AiGeneration;
use App\Models\AssetVersion;
use App\Models\Shot;
use App\Models\StoryboardPanel;
use App\Models\User;
use App\Services\Characters\CharacterService;
use App\Services\Generation\GenerationService;
use App\Services\Shots\ShotDefaults;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Shot video from the approved start and end frames (fal.ai image-to-video with a last frame).
 * The approved shot parameters, camera path, lighting and exposure are written into the prompt
 * and kept with the job for lineage. Each result becomes a new Draft version of the shot video.
 */
class ShotVideoGenerator
{
    public function __construct(protected FalClient $fal, protected MediaInputs $media, protected GenerationService $gen, protected ShotFrameGenerator $frames) {}

    /** Plain-language description of the camera path for the prompt. */
    public function describePath(Shot $shot): string
    {
        $path = $shot->camera_path;
        $pts = $path['points'] ?? [];
        if (! $pts) {
            return '';
        }
        $s = $path['subject'] ?? ['x' => 0, 'y' => 0];
        $dist = fn ($p) => round(hypot($p['x'] - $s['x'], $p['y'] - $s['y']), 1);
        $side = fn ($p) => abs($p['x'] - $s['x']) < 0.5 ? 'in front of' : (($p['x'] < $s['x']) ? 'left of' : 'right of');
        $a = $pts[0];
        $b = end($pts);
        if (count($pts) === 1) {
            return "Locked-off camera {$dist($a)} m from the subject at {$a['h']} m height, {$side($a)} the subject.";
        }
        $move = $dist($b) < $dist($a) - 0.3 ? 'moving closer' : ($dist($b) > $dist($a) + 0.3 ? 'pulling back' : 'keeping its distance');

        return "Camera starts {$dist($a)} m from the subject at {$a['h']} m height ({$side($a)} the subject) and ends {$dist($b)} m away at {$b['h']} m ({$side($b)} the subject), "
            ."{$move}, along a smooth path through ".count($pts).' positions over '.rtrim(rtrim(number_format((float) $b['t'], 1), '0'), '.').' s.'
            .(! empty($path['notes']) ? ' '.$path['notes'] : '');
    }

    public function buildPrompt(Shot $shot, string $notes = ''): string
    {
        $f = StoryboardPanel::FRAMINGS[$shot->framing] ?? null;
        $names = collect($shot->characters ?? [])->map(fn ($n) => CharacterService::displayName($n))->implode(' and ');
        $parts = [
            \App\Support\VisualStyle::video($shot->project),
            $f ? "{$f[0]} shot on a ".(int) $shot->lens_mm.'mm lens, '.mb_strtolower(StoryboardPanel::ANGLES[$shot->angle] ?? 'eye level').', '.mb_strtolower(StoryboardPanel::MOVEMENTS[$shot->movement] ?? 'static').'.' : null,
            $names ? "Characters: {$names}." : null,
            $shot->location ? 'Location: '.Str::title(mb_strtolower($shot->location)).($shot->time_of_day ? ', '.mb_strtolower($shot->time_of_day) : '').'.' : null,
            $shot->action ? 'Action: '.$shot->action : null,
            $this->describePath($shot),
            'Lighting: '.ShotDefaults::lightingSummary($shot->lighting),
            ($e = $shot->exposure) ? "Exposure: subject about {$e['subject_ire']} IRE, background about {$e['background_ire']} IRE, highlights below {$e['highlight_limit']} IRE." : null,
            $shot->director_notes ? 'Director notes: '.$shot->director_notes : null,
            trim($notes) !== '' ? 'Additional notes: '.trim($notes) : null,
            'Start exactly on the first frame and end exactly on the last frame. Keep faces, wardrobe and set consistent. One continuous shot: no cuts, no transitions, no text.',
        ];

        return Str::limit(implode(' ', array_filter($parts)), 2450, ''); // Kling accepts up to 2,500 characters
    }

    public function start(Shot $shot, User $user, array $o): AiGeneration
    {
        if (! $shot->readyForVideo()) {
            throw new RuntimeException('Approve the shot (with both frames approved) in Scenes & Shots before generating video.');
        }
        $cfg = $this->gen->assertModel('video_models', $o['model'] ?? null);
        $duration = (int) ($o['duration'] ?? $cfg['durations'][0]);
        if (! in_array($duration, $cfg['durations'], true)) {
            throw new RuntimeException('This model supports '.implode(' or ', $cfg['durations']).' seconds.');
        }
        $refs = array_values(array_unique(array_merge([$shot->start_frame_asset_id, $shot->end_frame_asset_id], array_slice($this->frames->referenceIds($shot, 'start'), 0))));
        $gen = AiGeneration::create([
            'project_id' => $shot->project_id, 'user_id' => $user->id, 'subject_type' => Shot::class, 'subject_id' => $shot->id,
            'purpose' => 'shot_video', 'provider' => 'fal', 'model' => $o['model'], 'prompt' => $this->buildPrompt($shot, (string) ($o['notes'] ?? '')),
            'params' => [
                'adapter' => $cfg['adapter'], 'duration' => $duration, 'negative' => trim((string) ($o['negative'] ?? '')) ?: null,
                'aspect_ratio' => self::aspect($shot->project->aspect_ratio),
                'start_version_id' => $shot->startFrame->current_version_id, 'end_version_id' => $shot->endFrame->current_version_id,
                'shot' => ['framing' => $shot->framing, 'lens_mm' => $shot->lens_mm, 'angle' => $shot->angle, 'movement' => $shot->movement],
                'camera_path' => $shot->camera_path, 'lighting' => $shot->lighting, 'exposure' => $shot->exposure, 'calibration' => $shot->calibration,
            ],
            'reference_asset_ids' => array_values(array_filter($refs)), 'estimated_cost' => GenerationService::estimate($cfg, $duration), 'status' => 'queued',
        ]);
        RunAiGeneration::dispatch($gen->id);
        Activity::log($shot->project, 'ai.started', "Video requested for {$shot->code()} with {$cfg['label']} ({$duration} s, est. ".\App\Support\Coins::label((float) $gen->estimated_cost).')');

        return $gen;
    }

    /** fal.ai aspect ratio for the project's format ("auto" follows the frames). */
    public static function aspect(?string $projectRatio): string
    {
        return match ($projectRatio) {
            '16:9' => '16:9', '9:16' => '9:16', default => 'auto',
        };
    }

    /** Request body for start + end frame video, per model family (field names from each model's fal.ai schema). */
    public function input(AiGeneration $gen): array
    {
        $p = $gen->params;
        $start = $this->media->for(AssetVersion::findOrFail($p['start_version_id']));
        $end = $this->media->for(AssetVersion::findOrFail($p['end_version_id']));

        return match ($p['adapter']) {
            'veo' => array_filter(['prompt' => $gen->prompt, 'first_frame_url' => $start, 'last_frame_url' => $end, 'duration' => $p['duration'].'s',
                'generate_audio' => false, 'resolution' => '720p', 'aspect_ratio' => $p['aspect_ratio'] ?? 'auto', 'negative_prompt' => $p['negative'] ?? null],
                fn ($v) => $v !== null),
            'kling_o3' => ['prompt' => $gen->prompt, 'image_url' => $start, 'end_image_url' => $end, 'duration' => (string) $p['duration'], 'generate_audio' => false],
            default => array_filter(['prompt' => $gen->prompt, 'image_url' => $start, 'tail_image_url' => $end, 'duration' => (string) $p['duration'],
                'negative_prompt' => $p['negative'] ?? null]),
        };
    }

    public function storeResults(AiGeneration $gen, array $result): array
    {
        $shot = $gen->subject;
        if (! $shot instanceof Shot) {
            throw new RuntimeException('The shot for this generation no longer exists.');
        }
        $url = $result['video']['url'] ?? null;
        if (! $url) {
            throw new RuntimeException('fal.ai returned no video.');
        }
        $tmp = tempnam(sys_get_temp_dir(), 'falv');
        file_put_contents($tmp, $this->fal->download($url));
        try {
            $asset = $this->gen->storeShotVideo($shot, new UploadedFile($tmp, "{$shot->sceneCode()}-{$shot->shotCode()}-ai-g{$gen->id}.mp4", null, null, true),
                $gen->user ?? $shot->project->user, "AI video (".\App\Support\ProviderText::model($gen->model).", job #{$gen->id})", $gen, $gen->reference_asset_ids ?? []);
        } finally {
            @unlink($tmp);
        }

        return [$asset->id];
    }
}
