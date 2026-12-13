<?php

namespace App\Services\Ai;

use App\Jobs\RunAiGeneration;
use App\Models\Activity;
use App\Models\AiGeneration;
use App\Models\Asset;
use App\Models\User;
use App\Models\VoiceProfile;
use App\Services\AssetService;
use App\Services\Generation\GenerationService;
use App\Services\Voice\VoiceStudio;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * I12 paid operations through the existing generation queue (RunAiGeneration):
 *  - voice_clone  MiniMax instant voice clone (one combined reference WAV) → provider voice id + preview.
 *  - voice_test   MiniMax Speech-02 HD with the cloned voice id → test sample.
 *  - voice_sts    Chatterbox speech-to-speech: a recorded performance converted into the approved voice.
 * Every call follows a confirmed quotation, is sent once (no automatic retry) and never fakes a result.
 */
class VoiceStudioGenerator
{
    public const PREVIEW = 'Hello. This is a short preview of my new character voice.';

    public function __construct(private FalClient $fal, private MediaInputs $media, private GenerationService $gen, private VoiceStudio $voice, private AssetService $assets) {}

    /* ------------------------------------------------------------------ quotes */

    public static function cloneQuote(array $prov): ?float
    {
        return $prov['price'] === null ? null : round((float) $prov['price'] + mb_strlen(self::PREVIEW) / 1000 * (float) ($prov['preview_price_1k'] ?? 0), 4);
    }

    public static function testQuote(string $text): ?float
    {
        return GenerationService::estimate(GenerationService::model('voice_models', 'fal-ai/minimax/speech-02-hd'), mb_strlen($text));
    }

    public static function stsQuote(string $model, float $seconds): ?float
    {
        $cfg = config("cgstudio.voice_studio.sts_models.{$model}");

        return $cfg ? round(max(0.01, (float) $cfg['price'] * $seconds / 60), 4) : null;
    }

    /** Duplicate-charge protection: one running paid operation per voice profile. */
    private function guard(VoiceProfile $p): void
    {
        $running = AiGeneration::where('subject_type', VoiceProfile::class)->where('subject_id', $p->id)->whereIn('status', ['queued', 'submitted', 'running'])->exists();
        if ($running) {
            throw new RuntimeException('A paid operation for this voice is already running. Wait for it to finish.');
        }
    }

    /* ------------------------------------------------------------------ start */

    public function startClone(VoiceProfile $p, User $user): AiGeneration
    {
        $prov = VoiceStudio::provider($p->provider_model);
        if (! $prov) {
            throw new RuntimeException('Choose a provider first.');
        }
        if ($why = VoiceStudio::providerAvailable($prov)) {
            throw new RuntimeException($why);
        }
        if ($why = $this->voice->authorizationProblem($p, 'train')) {
            throw new RuntimeException($why);
        }
        $cov = $this->voice->coverage($p);
        if ($cov['state'] !== 'Ready for Training') {
            throw new RuntimeException('Recording preparation is not complete: '.implode(' ', $cov['missing']));
        }
        $this->voice->pack($p, $prov['max_pack_seconds']); // fails early if nothing can be sent

        return DB::transaction(function () use ($p, $user, $prov) {
            VoiceProfile::whereKey($p->id)->lockForUpdate()->first();
            $this->guard($p);
            $gen = $this->create($p, $user, 'voice_clone', $p->provider_model, self::PREVIEW, ['method' => $p->method, 'language' => $p->primary_language], self::cloneQuote($prov));
            $p->update(['status' => 'queued', 'ai_generation_id' => $gen->id]);

            return $gen;
        });
    }

    public function startTest(VoiceProfile $p, User $user, string $text, array $s): AiGeneration
    {
        $text = trim($text);
        if ($text === '' || mb_strlen($text) > 1000) {
            throw new RuntimeException('Write a test line (up to 1,000 characters).');
        }
        if (! $p->provider_voice_id) {
            throw new RuntimeException('There is no cloned voice to test yet.');
        }
        if ($why = $this->voice->authorizationProblem($p, 'generate')) {
            throw new RuntimeException($why);
        }
        $this->gen->assertModel('voice_models', 'fal-ai/minimax/speech-02-hd');
        $lang = array_key_exists($s['language'] ?? '', VoiceProfile::LANGUAGES) ? $s['language'] : $p->primary_language;
        $params = ['language' => $lang, 'emotion' => in_array($s['emotion'] ?? null, ['neutral', 'happy', 'sad', 'angry', 'fearful', 'disgusted', 'surprised'], true) ? $s['emotion'] : null,
            'speed' => round(max(0.5, min(2, (float) ($s['speed'] ?? 1))), 2), 'pitch' => max(-12, min(12, (int) ($s['pitch'] ?? 0))), 'voice_id' => $p->provider_voice_id];

        return DB::transaction(function () use ($p, $user, $text, $params) {
            VoiceProfile::whereKey($p->id)->lockForUpdate()->first();
            $this->guard($p);

            return $this->create($p, $user, 'voice_test', 'fal-ai/minimax/speech-02-hd', $text, $params, self::testQuote($text));
        });
    }

    public function startSts(VoiceProfile $p, User $user, Asset $performance, float $seconds, string $model): AiGeneration
    {
        abort_unless($performance->project_id === $p->project_id && $performance->type === 'audio', 404);
        if (! config("cgstudio.voice_studio.sts_models.{$model}")) {
            throw new RuntimeException('Choose a speech-to-speech model.');
        }
        if ($p->status !== 'approved') {
            throw new RuntimeException('Approve the voice before converting performances into it.');
        }
        if ($why = $this->voice->authorizationProblem($p, 'generate')) {
            throw new RuntimeException($why);
        }
        if (! FalClient::configured()) {
            throw new RuntimeException(GenerationService::offMessage());
        }

        return DB::transaction(function () use ($p, $user, $performance, $seconds, $model) {
            VoiceProfile::whereKey($p->id)->lockForUpdate()->first();
            $this->guard($p);

            return $this->create($p, $user, 'voice_sts', $model, 'Speech-to-speech performance', ['source_asset_id' => $performance->id, 'seconds' => $seconds], self::stsQuote($model, $seconds));
        });
    }

    private function create(VoiceProfile $p, User $user, string $purpose, string $model, string $prompt, array $params, ?float $cost): AiGeneration
    {
        $gen = AiGeneration::create([
            'project_id' => $p->project_id, 'user_id' => $user->id, 'subject_type' => VoiceProfile::class, 'subject_id' => $p->id,
            'purpose' => $purpose, 'provider' => 'fal', 'model' => $model, 'prompt' => $prompt, 'params' => $params,
            'reference_asset_ids' => [], 'estimated_cost' => $cost, 'status' => 'queued',
        ]);
        RunAiGeneration::dispatch($gen->id);
        Activity::log($p->project, 'ai.started', str_replace('_', ' ', $purpose)." requested for voice {$p->name} (est. $".number_format((float) $cost, 2).' · '.VoiceStudio::coins($cost).' coins)');

        return $gen;
    }

    /* ------------------------------------------------------------------ request */

    public function input(AiGeneration $gen): array
    {
        $p = $gen->subject;
        if (! $p instanceof VoiceProfile) {
            throw new RuntimeException('The voice profile no longer exists.');
        }
        $p->update(['status' => match ($gen->purpose) { 'voice_clone' => $p->method === 'professional' ? 'training' : 'cloning', default => $p->status }]);

        return match ($gen->purpose) {
            'voice_clone' => ['audio_url' => $this->fal->upload($this->voice->pack($p, VoiceStudio::provider($p->provider_model)['max_pack_seconds'] ?? null), 'audio/wav', 'cgstudio-voice-'.$p->id.'.wav'),
                'need_volume_normalization' => true, 'noise_reduction' => false, 'text' => $gen->prompt, 'model' => 'speech-02-hd'],
            'voice_test' => array_filter(['text' => $gen->prompt, 'output_format' => 'url',
                'voice_setting' => array_filter(['voice_id' => $gen->params['voice_id'], 'speed' => $gen->params['speed'], 'vol' => 1, 'pitch' => $gen->params['pitch'], 'emotion' => $gen->params['emotion']], fn ($v) => $v !== null),
                'language_boost' => self::languageBoost($gen->params['language'] ?? null)]),
            'voice_sts' => ['source_audio_url' => $this->media->for(Asset::findOrFail($gen->params['source_asset_id'])),
                'target_voice_audio_url' => $this->fal->upload($this->voice->pack($p, 30), 'audio/wav', 'cgstudio-voice-ref-'.$p->id.'.wav')],
        };
    }

    /** MiniMax language_boost values (Haitian Kreyòl is not offered by the provider → automatic). */
    public static function languageBoost(?string $lang): ?string
    {
        return ['en' => 'English', 'fr' => 'French', 'es' => 'Spanish'][$lang] ?? 'auto';
    }

    /* ------------------------------------------------------------------ results (new versions only) */

    public function storeResults(AiGeneration $gen, array $result): array
    {
        $p = $gen->subject;
        if (! $p instanceof VoiceProfile) {
            throw new RuntimeException('The voice profile no longer exists.');
        }
        if ($gen->purpose === 'voice_clone') {
            $id = $result['custom_voice_id'] ?? null;
            if (! $id) {
                throw new RuntimeException('The provider returned no voice id.'); // never simulate success
            }
            $asset = ! empty($result['audio']['url']) ? $this->saveAudio($p, $gen, $result['audio']['url'], 'clone-preview') : null;
            $p->update(['provider_voice_id' => $id, 'voice_version' => $p->voice_version + 1, 'status' => 'ready_for_testing', 'preview_asset_id' => $asset?->id ?? $p->preview_asset_id,
                'review' => array_merge($p->review ?? [], ['decision' => null, 'cloned_at' => now()->toIso8601String()])]);
            Activity::log($p->project, 'voice.cloned', "Voice {$p->name} cloned (version {$p->voice_version}) — ready for testing");

            return array_filter([$asset?->id]);
        }
        $url = $result['audio']['url'] ?? null;
        if (! $url) {
            throw new RuntimeException('fal.ai returned no audio.');
        }
        $asset = $this->saveAudio($p, $gen, $url, $gen->purpose === 'voice_test' ? 'test' : 'sts');
        $key = $gen->purpose === 'voice_test' ? 'tests' : 'conversions';
        $review = $p->review ?? [];
        $review[$key][] = ['asset_id' => $asset->id, 'generation_id' => $gen->id, 'text' => $gen->prompt, 'params' => $gen->params, 'voice_version' => $p->voice_version, 'at' => now()->toIso8601String()];
        $p->update(['review' => $review]);

        return [$asset->id];
    }

    private function saveAudio(VoiceProfile $p, AiGeneration $gen, string $url, string $kind): Asset
    {
        $ext = strtolower(pathinfo(parse_url($url, PHP_URL_PATH) ?: '', PATHINFO_EXTENSION));
        $ext = in_array($ext, ['mp3', 'wav', 'flac', 'ogg', 'm4a'], true) ? $ext : 'mp3';
        $tmp = tempnam(sys_get_temp_dir(), 'falvo');
        file_put_contents($tmp, $this->fal->download($url));
        try {
            $user = $gen->user ?? $p->user;
            $asset = $this->assets->createFromUpload($p->project, $this->assets->folderForType($p->project, 'audio'), new UploadedFile($tmp, "voice-{$p->id}-{$kind}-g{$gen->id}.{$ext}", null, null, true), $user);
            $asset->update(['title' => mb_substr("{$p->name} — {$kind} (AI)", 0, 150), 'tags' => ['i12', 'ai-generated', "voice-{$kind}"], 'context' => 'voice_generated']);
            $asset->currentVersion?->update(['ai_generation_id' => $gen->id]);

            return $asset;
        } finally {
            @unlink($tmp);
        }
    }
}
