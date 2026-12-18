<?php

namespace App\Services\Ai;

use App\Jobs\RunAiGeneration;
use App\Models\Activity;
use App\Models\AiGeneration;
use App\Models\Asset;
use App\Models\Character;
use App\Models\CharacterLook;
use App\Models\CharacterReference;
use App\Models\User;
use App\Services\AssetService;
use App\Services\Characters\CharacterService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Character portrait / reference generation through fal.ai.
 * Every image is saved as a Draft asset and must be reviewed before approval.
 */
class CharacterImageGenerator
{
    public function __construct(private FalClient $fal, private AssetService $assets, private CharacterService $characters) {}

    public static function viewPrompt(string $role): string
    {
        return match ($role) {
            'three_quarter' => 'three-quarter view, head and shoulders, face turned about 45 degrees',
            'profile_left' => 'left profile view, head and shoulders',
            'profile_right' => 'right profile view, head and shoulders',
            'full_body' => 'full body standing pose, head to toe, neutral stance',
            'back' => 'full body seen from behind',
            'expression' => 'expression sheet showing six facial expressions of the same face in a grid',
            'wardrobe' => 'full body costume reference, focus on clothing details',
            default => 'front-facing head and shoulders portrait, looking at camera, neutral expression',
        };
    }

    public function buildPrompt(Character $character, ?CharacterLook $look, string $role, string $notes = ''): string
    {
        $parts = [
            (\App\Support\VisualStyle::isRealistic($character->project) ? 'Cinematic film' : 'Animated film').' character reference image of '.$character->name.($character->age_range ? ', '.$character->age_range : '').'.',
            self::viewPrompt($role).'.',
            $character->appearance ? 'Appearance: '.rtrim($character->appearance, '. ').'.' : null,
            $character->description ? 'Story description: '.$character->description : null,
            $look?->wardrobe ? 'Wardrobe: '.rtrim($look->wardrobe, '. ').'.' : null,
            $look?->hair ? 'Hair: '.$look->hair.'.' : null,
            $look?->makeup ? 'Makeup: '.$look->makeup.'.' : null,
            $look?->accessories ? 'Accessories: '.$look->accessories.'.' : null,
            trim($notes) !== '' ? 'Director notes: '.trim($notes).'.' : null,
            'Plain neutral background, soft even studio lighting, '.\App\Support\VisualStyle::reference($character->project).', consistent identity with the reference images.',
        ];

        return Str::limit(implode(' ', array_filter($parts)), 3500, '');
    }

    /** Throws with a user-facing message when generation cannot run. */
    public function assertAvailable(string $model): array
    {
        $cfg = config("cgstudio.ai.models.{$model}");
        if (! $cfg) {
            throw new RuntimeException('Unknown AI model.');
        }
        // V1.41: a Runware-only model needs Runware, not fal.ai.
        $providers = (array) ($cfg['providers'] ?? ['fal']);
        $ready = (in_array('fal', $providers, true) && FalClient::configured())
            || (in_array('runware', $providers, true) && \App\Services\Ai\Providers\RunwareClient::configured());
        if (! $ready) {
            throw new RuntimeException(\App\Services\Generation\GenerationService::offMessage());
        }
        if (\App\Services\Generation\GenerationService::estimate($cfg, 0) === null) {
            throw new RuntimeException('No price is set for this model. Set it in config/cgstudio.php or .env before generating.');
        }

        return $cfg;
    }

    /** @return AiGeneration[] one job per image (FLUX.2 returns one image per request) */
    public function start(Character $character, ?CharacterLook $look, User $user, array $o): array
    {
        $cfg = $this->assertAvailable($o['model']);
        $refIds = array_values(array_unique(array_map('intval', $o['reference_asset_ids'] ?? [])));
        if ($cfg['needs_references'] && ! $refIds) {
            throw new RuntimeException('This model works from reference images. Select at least one reference image.');
        }
        $valid = $character->references()->whereIn('asset_id', $refIds)->pluck('asset_id')->all();
        if (count($valid) !== count($refIds)) {
            throw new RuntimeException('Reference images must belong to this character.');
        }
        $count = max(1, min((int) ($o['variations'] ?? 1), config('cgstudio.ai.max_variations')));
        $prompt = $this->buildPrompt($character, $look, $o['view'], $o['notes'] ?? '');

        $jobs = [];
        for ($i = 0; $i < $count; $i++) {
            $gen = AiGeneration::create([
                'project_id' => $character->project_id, 'user_id' => $user->id,
                'subject_type' => Character::class, 'subject_id' => $character->id,
                'purpose' => 'character_portrait', 'provider' => 'fal', 'model' => $o['model'], 'prompt' => $prompt,
                'params' => ['view' => $o['view'], 'image_size' => $o['image_size'], 'look_id' => $look?->id, 'variation' => $i + 1, 'output_format' => 'png'],
                'reference_asset_ids' => $cfg['needs_references'] ? $refIds : [],
                'estimated_cost' => \App\Services\Generation\GenerationService::imageEstimate($o['model'], count($refIds)),
                'status' => 'queued',
            ]);
            RunAiGeneration::dispatch($gen->id);
            $jobs[] = $gen;
        }
        Activity::log($character->project, 'ai.started', "AI generation started for {$character->name}: {$count} × ".CharacterReference::ROLES[$o['view']][0]
            .' (est. '.\App\Support\Coins::label($count * (float) \App\Services\Generation\GenerationService::imageEstimate($o['model'], count($refIds))).')');

        return $jobs;
    }

    /** Reference images as data URIs (stored files are private), downscaled to keep requests small. */
    public function referenceInputs(array $assetIds): array
    {
        $out = [];
        foreach (Asset::with('currentVersion')->whereIn('id', $assetIds)->get() as $asset) {
            $v = $asset->currentVersion;
            $bytes = Storage::disk($v->disk)->get($v->path);
            $img = @imagecreatefromstring($bytes);
            if ($img) {
                [$w, $h] = [imagesx($img), imagesy($img)];
                $scale = min(1, 1024 / max($w, $h));
                if ($scale < 1) {
                    $img = imagescale($img, (int) ($w * $scale), (int) ($h * $scale));
                }
                ob_start();
                imagejpeg($img, null, 88);
                $bytes = ob_get_clean();
                imagedestroy($img);
            }
            $out[] = 'data:image/jpeg;base64,'.base64_encode($bytes);
        }

        return $out;
    }

    public function input(AiGeneration $gen): array
    {
        $input = ['prompt' => $gen->prompt, 'image_size' => $gen->params['image_size'] ?? 'portrait_4_3', 'output_format' => 'png'];
        if ($gen->reference_asset_ids) {
            $input['image_urls'] = $this->referenceInputs($gen->reference_asset_ids);
        }

        return $input;
    }

    /** Saves each returned image as a Draft asset and links it to the character as an AI reference. */
    public function storeResults(AiGeneration $gen, array $result): array
    {
        $character = $gen->subject;
        if (! $character instanceof Character) {
            throw new RuntimeException('The character for this generation no longer exists.');
        }
        $look = ($gen->params['look_id'] ?? null) ? $character->looks()->find($gen->params['look_id']) : null;
        $view = $gen->params['view'] ?? 'portrait_front';
        $ids = [];
        foreach ($result['images'] ?? [] as $n => $image) {
            if (empty($image['url'])) {
                continue;
            }
            $bytes = str_starts_with($image['url'], 'data:')
                ? base64_decode(substr($image['url'], strpos($image['url'], ',') + 1))
                : $this->fal->download($image['url']);
            $ext = str_contains($image['content_type'] ?? '', 'jpeg') ? 'jpg' : 'png';
            $tmp = tempnam(sys_get_temp_dir(), 'falimg');
            file_put_contents($tmp, $bytes);
            try {
                $name = Str::slug($character->name)."-ai-{$view}-g{$gen->id}".($n ? "-{$n}" : '').".{$ext}";
                $asset = $this->assets->createFromUpload($character->project, $this->characters->folder($character), new UploadedFile($tmp, $name, null, null, true), $gen->user ?? $character->project->user);
            } finally {
                @unlink($tmp);
            }
            $asset->update([
                'title' => Str::limit("{$character->name} — AI ".CharacterReference::ROLES[$view][0]." #{$gen->id}", 150, ''),
                'context' => 'character', 'character_ref' => $character->name, 'tags' => ['character', 'ai-generated', $view],
                'description' => Str::limit("Generated with fal.ai {$gen->model} (request {$gen->provider_request_id}). Review before approving.\n\nPrompt: {$gen->prompt}", 5000, ''),
            ]);
            $this->characters->attach($character, $asset, $view, $look, 'ai');
            $ids[] = $asset->id;
        }
        if (! $ids) {
            throw new RuntimeException('fal.ai returned no images.');
        }
        Activity::log($character->project, 'ai.completed', "AI generation #{$gen->id} for {$character->name} produced ".count($ids).' image(s) — review required');

        return $ids;
    }
}
