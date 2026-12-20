<?php

namespace App\Services\Ai;

use App\Jobs\RunAiGeneration;
use App\Models\Activity;
use App\Models\AiGeneration;
use App\Models\StoryboardPanel;
use App\Models\User;
use App\Services\Characters\CharacterService;
use App\Services\Storyboards\StoryboardService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * AI storyboard frames through fal.ai. Approved character images are sent as
 * references so faces and costumes stay consistent. Results become a new
 * version of the panel image (Draft, needs review).
 */
class StoryboardImageGenerator
{
    public const STYLES = [
        'pencil' => ['Pencil sketch', 'black and white pencil storyboard sketch, loose confident lines, light grey shading'],
        'ink' => ['Ink & wash', 'ink and grey wash storyboard drawing, strong contrast'],
        'colour' => ['Cinematic colour', 'cinematic colour concept frame, film lighting, painterly'],
    ];

    public function __construct(private FalClient $fal, private CharacterImageGenerator $characters, private StoryboardService $boards) {}

    public function buildPrompt(StoryboardPanel $panel, string $style, string $notes = ''): string
    {
        $framing = StoryboardPanel::FRAMINGS[$panel->framing] ?? null;
        $names = collect($panel->characters ?? [])->map(fn ($n) => CharacterService::displayName($n))->implode(' and ');
        $parts = [
            'Storyboard panel, '.(self::STYLES[$style][1] ?? self::STYLES['pencil'][1]).'.',
            $framing ? "{$framing[0]} shot ({$framing[1]})".', '.strtolower(StoryboardPanel::ANGLES[$panel->angle] ?? 'eye level').'.' : null,
            $names ? "Characters: {$names}." : null,
            $panel->location ? 'Location: '.Str::title(mb_strtolower($panel->location)).($panel->time_of_day ? ', '.strtolower($panel->time_of_day) : '').'.' : null,
            $panel->action ? 'Action: '.$panel->action : null,
            $panel->movement !== 'static' ? 'Camera move: '.strtolower(StoryboardPanel::MOVEMENTS[$panel->movement]).' (show with an arrow).' : null,
            trim($notes) !== '' ? 'Director notes: '.trim($notes).'.' : null,
            'Composition for a '.($panel->project->aspect_ratio ?: '16:9').' film frame. Keep character identity consistent with the reference images. No text or captions in the image.',
        ];

        return Str::limit(implode(' ', array_filter($parts)), 3500, '');
    }

    /** Approved main images of the characters in the panel (for consistency). */
    public function characterReferenceIds(StoryboardPanel $panel): array
    {
        $names = array_map(fn ($n) => CharacterService::displayName($n), $panel->characters ?? []);

        return $panel->project->characters()->whereIn('name', $names)->get()
            ->map(fn ($c) => $c->approvedReferences()->firstWhere('is_primary', true)?->asset_id)->filter()->values()->all();
    }

    public function start(StoryboardPanel $panel, User $user, array $o): AiGeneration
    {
        $cfg = $this->characters->assertAvailable($o['model']);
        $refs = $cfg['needs_references'] ? $this->characterReferenceIds($panel) : [];
        if ($cfg['needs_references'] && ! $refs) {
            throw new RuntimeException('No approved character images for this panel. Approve the characters’ looks first, or use the text-only model.');
        }
        $gen = AiGeneration::create([
            'project_id' => $panel->project_id, 'user_id' => $user->id, 'subject_type' => StoryboardPanel::class, 'subject_id' => $panel->id,
            'purpose' => 'storyboard_panel', 'provider' => 'fal', 'model' => $o['model'],
            'prompt' => $this->buildPrompt($panel, $o['style'], $o['notes'] ?? ''),
            'params' => ['style' => $o['style'], 'image_size' => $this->imageSize($panel), 'output_format' => 'png'],
            'reference_asset_ids' => $refs, 'estimated_cost' => \App\Services\Generation\GenerationService::imageEstimate($o['model'], count($refs)), 'status' => 'queued',
        ]);
        RunAiGeneration::dispatch($gen->id);
        Activity::log($panel->project, 'ai.started', "AI storyboard frame requested for {$panel->code()} (est. ".\App\Support\Coins::label((float) $gen->estimated_cost).')');

        return $gen;
    }

    private function imageSize(StoryboardPanel $panel): string|array
    {
        return match ($panel->project->aspect_ratio) {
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
        $panel = $gen->subject;
        if (! $panel instanceof StoryboardPanel) {
            throw new RuntimeException('The storyboard panel for this generation no longer exists.');
        }
        $image = collect($result['images'] ?? [])->first(fn ($i) => ! empty($i['url']));
        if (! $image) {
            throw new RuntimeException('fal.ai returned no images.');
        }
        $bytes = str_starts_with($image['url'], 'data:') ? base64_decode(substr($image['url'], strpos($image['url'], ',') + 1)) : $this->fal->download($image['url']);
        $tmp = tempnam(sys_get_temp_dir(), 'falsb');
        file_put_contents($tmp, $bytes);
        try {
            $asset = $this->boards->setImage($panel, new UploadedFile($tmp, "storyboard-{$panel->sceneCode()}-{$panel->shotCode()}-ai-g{$gen->id}.png", null, null, true),
                $gen->user ?? $panel->project->user, "AI frame (".\App\Support\ProviderText::model($gen->model).", request {$gen->provider_request_id})");
        } finally {
            @unlink($tmp);
        }
        $tags = array_values(array_unique(array_merge($asset->tags ?? [], ['ai-generated'])));
        $asset->update(['tags' => $tags]);

        return [$asset->id];
    }
}
