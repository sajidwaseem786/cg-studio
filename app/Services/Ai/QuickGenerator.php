<?php

namespace App\Services\Ai;

use App\Jobs\RunAiGeneration;
use App\Models\Activity;
use App\Models\AiGeneration;
use App\Models\Asset;
use App\Models\AssetVersion;
use App\Models\QuickCreation;
use App\Models\User;
use App\Services\AssetService;
use App\Services\Generation\GenerationService;
use App\Services\Quick\QuickStudio;
use App\Services\Voice\VoiceStudio;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Quick Creation paid jobs (routes 03, 04, 07, 08). Each runs only after the user confirmed the quotation,
 * is submitted once (no automatic retry that spends money) and saves its result as a new Pending creation.
 *
 *   quick_image        FLUX.2 [pro] (text) or FLUX.2 [pro] Edit (with reference images)
 *   quick_video        Kling / Veo image-to-video from a start frame (+ optional end frame)
 *   quick_performance  H3 Max Recast / Wan Animate: reference performance → target image
 *   quick_audio        ElevenLabs Sound Effects, Stable Audio 2.5 or ElevenLabs Music
 */
class QuickGenerator
{
    public function __construct(private FalClient $fal, private MediaInputs $media, private GenerationService $gen,
        private AssetService $assets, private QuickStudio $quick, private CharacterImageGenerator $images) {}

    /* ------------------------------------------------------------------ quotations (free) */

    public static function imageQuote(string $model, int $refs): ?float
    {
        return GenerationService::imageEstimate($model, $refs);
    }

    public static function videoQuote(string $model, int $seconds): ?float
    {
        return GenerationService::estimate(GenerationService::model('video_models', $model), $seconds);
    }

    public static function performanceQuote(string $model, float $seconds, ?string $resolution): ?float
    {
        return GenerationService::estimate(GenerationService::model('performance_models', $model), $seconds, $resolution);
    }

    public static function audioQuote(string $model, float $seconds): ?float
    {
        return GenerationService::estimate(GenerationService::model('sound_models', $model), $seconds);
    }

    /* ------------------------------------------------------------------ start */

    public function startImage(User $user, array $o): QuickCreation
    {
        $model = (string) ($o['model'] ?? '');
        $cfg = config("cgstudio.ai.models.{$model}");
        if (! $cfg) {
            throw new RuntimeException('Choose an image model.');
        }
        $this->images->assertAvailable($model);
        $prompt = trim((string) ($o['prompt'] ?? ''));
        if ($prompt === '') {
            throw new RuntimeException('Describe the image first.');
        }
        $refs = collect($o['refs'] ?? [])->filter()->map(fn ($id) => $this->quick->ownedAsset($user, (int) $id, 'image')->id)->unique()->values()->all();
        if (count($refs) > config('cgstudio.quick.max_references', 3)) {
            throw new RuntimeException('Use up to '.config('cgstudio.quick.max_references', 3).' reference images.');
        }
        if (! empty($cfg['needs_references']) && ! $refs) {
            throw new RuntimeException('This model works from reference images. Select at least one, or choose the text-only model.');
        }
        $aspect = array_key_exists($o['aspect'] ?? '', QuickStudio::ASPECTS) ? $o['aspect'] : '16:9';
        $style = array_key_exists($o['style'] ?? '', QuickStudio::IMAGE_STYLES) ? $o['style'] : 'Cinematic';
        $strength = max(0, min(100, (int) ($o['strength'] ?? 75)));
        $full = Str::limit(implode(' ', array_filter([$prompt, 'Visual style: '.QuickStudio::IMAGE_STYLES[$style].'.',
            $refs ? ($strength >= 67 ? 'Follow the reference images closely (identity, wardrobe, palette).' : ($strength >= 34 ? 'Use the reference images as a clear guide.' : 'Use the reference images only as loose inspiration.')) : null,
            ! empty($o['camera']) ? 'Camera: '.$o['camera'].'.' : null])), 3500, '');

        return $this->create($user, 'image', mb_substr($prompt, 0, 80), 'quick_image', $model, $full,
            ['image_size' => QuickStudio::ASPECTS[$aspect], 'aspect' => $aspect, 'style' => $style, 'strength' => $strength, 'output_format' => 'png'],
            ! empty($cfg['needs_references']) ? $refs : [], self::imageQuote($model, count($refs)));
    }

    public function startVideo(User $user, array $o): QuickCreation
    {
        $cfg = $this->gen->assertModel('video_models', $o['model'] ?? null);
        $start = $this->quick->ownedAsset($user, (int) ($o['start'] ?? 0), 'image');
        if (! $start) {
            throw new RuntimeException('Choose a start frame.');
        }
        $end = $this->quick->ownedAsset($user, (int) ($o['end'] ?? 0) ?: null, 'image');
        if (($cfg['adapter'] ?? '') === 'veo' && ! $end) {
            throw new RuntimeException('Veo needs both a start and an end frame.');
        }
        $duration = (int) ($o['duration'] ?? 0);
        if (! in_array($duration, $cfg['durations'], true)) {
            throw new RuntimeException('Choose a duration this model supports: '.implode(', ', $cfg['durations']).' s.');
        }
        $motion = array_key_exists($o['motion'] ?? '', QuickStudio::MOTIONS) ? $o['motion'] : 'Static';
        $prompt = Str::limit(trim(implode(' ', array_filter([trim((string) ($o['prompt'] ?? '')), QuickStudio::MOTIONS[$motion]]))), 2500, '');

        return $this->create($user, 'video', mb_substr(trim((string) ($o['prompt'] ?? '')) ?: $motion, 0, 80), 'quick_video', $o['model'], $prompt,
            ['adapter' => $cfg['adapter'], 'duration' => $duration, 'motion' => $motion, 'start_version_id' => $start->current_version_id, 'end_version_id' => $end?->current_version_id],
            array_values(array_filter([$start->id, $end?->id])), self::videoQuote($o['model'], $duration));
    }

    public function startPerformance(User $user, QuickCreation $source, array $o): QuickCreation
    {
        $cfg = $this->gen->assertModel('performance_models', $o['model'] ?? null, $o['resolution'] ?? null);
        abort_unless($source->user_id === $user->id && $source->kind === 'performance' && $source->asset, 403);
        if (empty($source->data['consent'])) {
            throw new RuntimeException('Confirm consent for this reference first.');
        }
        $seconds = (float) ($source->data['seconds'] ?? 0);
        if ($seconds <= 0 || $seconds > config('cgstudio.quick.max_seconds', 30) + 0.05) {
            throw new RuntimeException('The reference must be 30 seconds or shorter.');
        }
        if ($seconds < ($cfg['min_seconds'] ?? 0) || $seconds > ($cfg['max_seconds'] ?? 30) + 0.05) {
            throw new RuntimeException("{$cfg['label']} accepts references of ".($cfg['min_seconds'] ?? 1).'–'.$cfg['max_seconds'].' s. Choose another model or trim the clip.');
        }
        $target = $this->quick->ownedAsset($user, (int) ($o['target'] ?? 0), 'image');
        if (! $target) {
            throw new RuntimeException('Choose the target image (who should perform).');
        }
        $res = in_array($o['resolution'] ?? '', $cfg['resolutions'], true) ? $o['resolution'] : $cfg['resolutions'][0];
        $pick = array_key_exists($o['pick'] ?? '', QuickStudio::PERFORMANCE_PICKS) ? $o['pick'] : 'Walk';

        return $this->create($user, 'performance', mb_substr($source->title, 0, 80).' · transfer', 'quick_performance', $o['model'], 'Performance transfer · '.QuickStudio::PERFORMANCE_PICKS[$pick],
            ['adapter' => $cfg['adapter'], 'resolution' => $res, 'seconds' => $seconds, 'pick' => $pick, 'source_version_id' => $source->asset->current_version_id,
                'identity_version_id' => $target->current_version_id, 'source_creation_id' => $source->id],
            [$source->asset_id, $target->id], self::performanceQuote($o['model'], $seconds, $res));
    }

    public function startAudio(User $user, array $o): QuickCreation
    {
        $cfg = $this->gen->assertModel('sound_models', $o['model'] ?? null);
        $category = array_key_exists($o['category'] ?? '', QuickStudio::SOUND_CATEGORIES) ? $o['category'] : 'ambience';
        if (! in_array($category, $cfg['categories'], true)) {
            throw new RuntimeException("{$cfg['label']} does not make ".QuickStudio::SOUND_CATEGORIES[$category].'. Choose another model.');
        }
        $text = trim((string) ($o['description'] ?? ''));
        if ($text === '') {
            throw new RuntimeException('Describe the sound first.');
        }
        $seconds = (int) ($o['seconds'] ?? 0);
        if ($seconds < $cfg['min_seconds'] || $seconds > min($cfg['max_seconds'], config('cgstudio.quick.max_seconds', 30))) {
            throw new RuntimeException("Duration for {$cfg['label']}: {$cfg['min_seconds']}–".min($cfg['max_seconds'], 30).' seconds.');
        }
        $format = in_array($o['format'] ?? '', $cfg['formats'], true) ? $o['format'] : $cfg['formats'][0];

        return $this->create($user, 'audio', mb_substr($text, 0, 80), 'quick_audio', $o['model'], Str::limit($text, 2000, ''),
            ['adapter' => $cfg['adapter'], 'category' => $category, 'seconds' => $seconds, 'format' => $format, 'loop' => $category === 'ambience'],
            [], self::audioQuote($o['model'], $seconds));
    }

    private function create(User $user, string $kind, string $title, string $purpose, string $model, string $prompt, array $params, array $refs, ?float $cost): QuickCreation
    {
        if ($cost === null) {
            throw new RuntimeException('No price is set for this model. Set it in config/cgstudio.php or .env before generating.');
        }
        $ws = $this->quick->workspace($user);
        [$qc, $gen] = DB::transaction(function () use ($user, $ws, $kind, $title, $purpose, $model, $prompt, $params, $refs, $cost) {
            $qc = QuickCreation::create(['user_id' => $user->id, 'project_id' => $ws->id, 'kind' => $kind, 'title' => $title ?: ucfirst($kind), 'status' => 'generating',
                'data' => ['source' => 'ai', 'model' => $model, 'prompt' => $prompt, 'params' => $params, 'estimate' => $cost, 'reference_asset_ids' => $refs]]);
            $gen = AiGeneration::create(['project_id' => $ws->id, 'user_id' => $user->id, 'subject_type' => QuickCreation::class, 'subject_id' => $qc->id,
                'purpose' => $purpose, 'provider' => 'fal', 'model' => $model, 'prompt' => $prompt, 'params' => $params,
                'reference_asset_ids' => $refs, 'estimated_cost' => $cost, 'status' => 'queued']);
            $qc->update(['ai_generation_id' => $gen->id]);

            return [$qc, $gen];
        });
        RunAiGeneration::dispatch($gen->id);
        Activity::log($ws, 'ai.started', "Quick Creation {$qc->code()} requested (est. $".number_format($cost, 2).' · '.VoiceStudio::coins($cost).' coins)');

        return $qc;
    }

    /* ------------------------------------------------------------------ request */

    public function input(AiGeneration $gen): array
    {
        $p = $gen->params;
        $v = fn ($id) => $this->media->for(AssetVersion::findOrFail($id));

        return match ($gen->purpose) {
            'quick_image' => array_filter(['prompt' => $gen->prompt, 'image_size' => $p['image_size'] ?? 'landscape_16_9', 'output_format' => 'png',
                'image_urls' => $gen->reference_asset_ids ? $this->images->referenceInputs($gen->reference_asset_ids) : null]),
            'quick_video' => match ($p['adapter']) {
                'veo' => ['prompt' => $gen->prompt, 'first_frame_url' => $v($p['start_version_id']), 'last_frame_url' => $v($p['end_version_id']),
                    'duration' => $p['duration'].'s', 'generate_audio' => false, 'resolution' => '720p', 'aspect_ratio' => 'auto'],
                'kling_o3' => array_filter(['prompt' => $gen->prompt, 'image_url' => $v($p['start_version_id']),
                    'end_image_url' => $p['end_version_id'] ? $v($p['end_version_id']) : null, 'duration' => (string) $p['duration'], 'generate_audio' => false], fn ($x) => $x !== null),
                default => array_filter(['prompt' => $gen->prompt, 'image_url' => $v($p['start_version_id']),
                    'tail_image_url' => $p['end_version_id'] ? $v($p['end_version_id']) : null, 'duration' => (string) $p['duration']]),
            },
            'quick_performance' => $p['adapter'] === 'recast'
                ? ['video_url' => $v($p['source_version_id']), 'reference_image_urls' => [$v($p['identity_version_id'])], 'resolution' => $p['resolution'],
                    'prompt' => 'Replace the performer with the person in the reference image, keeping their face, costume and look. Keep the performance, timing and camera exactly.']
                : ['video_url' => $v($p['source_version_id']), 'image_url' => $v($p['identity_version_id']), 'resolution' => $p['resolution']],
            'quick_audio' => match ($p['adapter']) {
                'eleven_sfx' => ['text' => $gen->prompt, 'duration_seconds' => (float) $p['seconds'], 'prompt_influence' => 0.3,
                    'loop' => (bool) ($p['loop'] ?? false), 'output_format' => ($p['format'] ?? 'mp3') === 'wav' ? 'pcm_44100' : 'mp3_44100_128'],
                'stable_audio' => ['prompt' => $gen->prompt, 'seconds_total' => (int) $p['seconds']],
                'eleven_music' => ['prompt' => $gen->prompt, 'music_length_ms' => (int) $p['seconds'] * 1000, 'force_instrumental' => true, 'output_format' => 'mp3_44100_128'],
            },
        };
    }

    /* ------------------------------------------------------------------ results (new Pending creations) */

    public function storeResults(AiGeneration $gen, array $result): array
    {
        $qc = $gen->subject;
        if (! $qc instanceof QuickCreation) {
            throw new RuntimeException('This creation no longer exists.');
        }
        [$url, $ext] = match ($gen->purpose) {
            'quick_image' => [$result['images'][0]['url'] ?? null, str_contains($result['images'][0]['content_type'] ?? '', 'jpeg') ? 'jpg' : 'png'],
            'quick_video', 'quick_performance' => [$result['video']['url'] ?? null, 'mp4'],
            'quick_audio' => [is_string($result['audio'] ?? null) ? $result['audio'] : ($result['audio']['url'] ?? null), null],
        };
        if (! $url) {
            throw new RuntimeException('fal.ai returned no file.'); // never simulate a result
        }
        $bytes = str_starts_with($url, 'data:') ? base64_decode(substr($url, strpos($url, ',') + 1)) : $this->fal->download($url);
        if ($gen->purpose === 'quick_audio') {
            [$bytes, $ext] = self::audioFile($bytes, $url, $gen->params);
        }
        $user = $gen->user ?? $qc->user;
        $ws = $qc->project;
        $tmp = tempnam(sys_get_temp_dir(), 'falq');
        file_put_contents($tmp, $bytes);
        try {
            $type = ['quick_image' => 'image', 'quick_video' => 'video', 'quick_performance' => 'video', 'quick_audio' => 'audio'][$gen->purpose];
            $file = new UploadedFile($tmp, Str::slug($qc->kind.'-'.$qc->title, '-').'-g'.$gen->id.'.'.$ext, null, null, true);
            $asset = $this->assets->createFromUpload($ws, $this->assets->folderForType($ws, $type), $file, $user);
        } finally {
            @unlink($tmp);
        }
        $asset->update(['title' => mb_substr("{$qc->title} (AI)", 0, 150), 'context' => 'quick_creation', 'tags' => ['quick-creation', 'ai-generated', $qc->kind],
            'description' => Str::limit("Generated with fal.ai {$gen->model} (job #{$gen->id}). Review before use.\n\n{$gen->prompt}", 5000, '')]);
        $asset->currentVersion?->update(['ai_generation_id' => $gen->id]);
        $data = $qc->data ?? [];
        if ($gen->purpose === 'quick_audio' || $gen->purpose === 'quick_performance') {
            $data['seconds'] = (float) ($gen->params['seconds'] ?? 0);
        }
        $qc->update(['asset_id' => $asset->id, 'status' => 'pending', 'data' => $data]);
        Activity::log($ws, 'ai.completed', "Quick Creation {$qc->code()} ready — review required");

        return [$asset->id];
    }

    /** Raw PCM from ElevenLabs (output_format pcm_44100) is wrapped as a standard WAV; other files keep their type. */
    public static function audioFile(string $bytes, string $url, array $p): array
    {
        $head = substr($bytes, 0, 4);
        if ($head === 'RIFF') {
            return [$bytes, 'wav'];
        }
        if ($head === 'fLaC') {
            return [$bytes, 'flac'];
        }
        if (str_starts_with($head, 'ID3') || (strlen($bytes) > 1 && ord($bytes[0]) === 0xFF && (ord($bytes[1]) & 0xE0) === 0xE0)) {
            return [$bytes, 'mp3'];
        }
        if (($p['adapter'] ?? '') === 'eleven_sfx' && ($p['format'] ?? '') === 'wav') {
            return [VoiceStudio::wav($bytes, 44100, 1, 16), 'wav'];
        }
        $ext = strtolower(pathinfo(parse_url($url, PHP_URL_PATH) ?: '', PATHINFO_EXTENSION));

        return [$bytes, in_array($ext, ['mp3', 'wav', 'ogg', 'flac', 'm4a'], true) ? $ext : 'mp3'];
    }
}
