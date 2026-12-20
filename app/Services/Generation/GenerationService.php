<?php

namespace App\Services\Generation;

use App\Jobs\RunAiGeneration;
use App\Models\Activity;
use App\Models\AiGeneration;
use App\Models\BridgeShot;
use App\Models\Asset;
use App\Models\Character;
use App\Models\PerformanceCapture;
use App\Models\ProjectFolder;
use App\Models\Shot;
use App\Models\ShotAudioTrack;
use App\Models\User;
use App\Services\Ai\FalClient;
use App\Services\AssetService;
use App\Services\Characters\CharacterService;
use App\Services\Shots\ShotService;
use App\Support\MediaDuration;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Module 6 — the shared generation engine around fal.ai jobs plus everything that also
 * works without AI: video takes per shot, per-character audio tracks and performance captures.
 */
class GenerationService
{
    public const GROUP_FOR_PURPOSE = [
        'shot_video' => 'video_models', 'voice_line' => 'voice_models', 'performance_video' => 'performance_models',
        'shot_frame' => 'models', 'storyboard_panel' => 'models', 'character_portrait' => 'models',
    ];

    public function __construct(private AssetService $assets, private ShotService $shots) {}

    /* ---------------------------------------------------------------- models & cost */

    /** Models of a group that can be offered today (models past fal.ai's removal date are hidden). */
    public static function models(string $group): array
    {
        return array_filter((array) (config('cgstudio.ai')[$group] ?? []),
            fn ($m) => empty($m['available_until']) || now()->lt(\Illuminate\Support\Carbon::parse($m['available_until'])));
    }

    public static function model(string $group, ?string $id): ?array
    {
        return $id ? (self::models($group)[$id] ?? null) : null;
    }

    /** Throws with a user-facing message when the model cannot run. */
    public function assertModel(string $group, ?string $id, ?string $variant = null): array
    {
        $cfg = self::model($group, $id);
        if (! $cfg) {
            throw new RuntimeException('This AI model is not available (unknown, or removed by fal.ai). Choose another model.');
        }
        if (! FalClient::configured()) {
            throw new RuntimeException(self::offMessage());
        }
        if (self::estimate($cfg, 1, $variant ?? ($cfg['resolutions'][0] ?? null)) === null) {
            throw new RuntimeException("No price is set for {$cfg['label']}. Paid generation is blocked until an administrator sets a price — nothing was charged.");
        }

        return $cfg;
    }

    public static function offMessage(): string
    {
        if (\App\Support\Admin\Platform::killSwitch()) {
            return 'Paid AI generation is temporarily stopped by the platform administrator. Nothing was charged.';
        }

        // V1.41.2 AM-040: no provider or key names in filmmaker-facing text (admins see provider status in the Admin Panel).
        return filled(config('cgstudio.ai.fal.key'))
            ? 'AI generation is switched off by the platform administrator. Nothing was charged.'
            : 'AI generation is not set up yet. The platform administrator must connect the AI service.';
    }

    /**
     * Estimated USD cost, or null when no price is set.
     * $units = seconds of video, characters of text or reference images (megapixel models);
     * $variant = resolution for models priced per resolution.
     */
    public static function estimate(?array $cfg, float $units, ?string $variant = null): ?float
    {
        if (! $cfg) {
            return null;
        }
        $price = isset($cfg['prices']) ? ($cfg['prices'][$variant ?? ''] ?? reset($cfg['prices'])) : ($cfg['price'] ?? null);
        if (! is_numeric($price)) {
            return null;
        }
        $cost = match ($cfg['price_unit'] ?? '') {
            '1k_chars' => $price * $units / 1000,
            // first output megapixel + one extra megapixel per reference image (sent at ≤ 1024 px)
            'megapixel' => $price + (float) ($cfg['price_extra_mp'] ?? 0) * max(0, $units),
            'megapixel_rounded' => $price * max(1, (int) ceil($units)), // $units = output megapixels
            'request' => (float) $price, // flat price per generation
            'minute_rounded' => $price * max(1, (int) ceil($units / 60)), // $units = seconds, billed per started minute
            'second' => $price * max(isset($cfg['billing_step']) ? ceil($units / $cfg['billing_step']) * $cfg['billing_step'] : $units, (float) ($cfg['min_units'] ?? 0)),
            default => $price * max($units, (float) ($cfg['min_units'] ?? 0)),
        };
        if ($fee = $cfg['token_fee'] ?? null) {
            $cost += max(0, $units * $fee['per_second'] - $fee['free']) / 1000 * (float) $fee['price_per_1k'];
        }

        return round($cost, 4);
    }

    /** Image models: estimate for one image made with $references reference images. */
    public static function imageEstimate(?string $model, int $references = 0): ?float
    {
        $cfg = $model ? (config('cgstudio.ai.models')[$model] ?? null) : null;

        return self::estimate($cfg, ! empty($cfg['needs_references']) ? $references : 0);
    }

    public static function unitLabel(?array $cfg): string
    {
        return match ($cfg['price_unit'] ?? '') {
            'second' => 'per second of video', '1k_chars' => 'per 1,000 characters', 'megapixel' => 'per image', 'request' => 'per generation', 'minute_rounded' => 'per started minute', default => 'per request',
        };
    }

    /* ---------------------------------------------------------------- job control */

    public function retry(AiGeneration $gen, User $user): AiGeneration
    {
        if (! $gen->canRetry()) {
            throw new RuntimeException('Only failed or cancelled jobs can be retried.');
        }
        if ($gen->purpose === 'upscale') {
            throw new RuntimeException('Upscale clips are retried from their upscale job (Post-production → Upscaling jobs → Resume).');
        }
        if (! FalClient::configured()) {
            throw new RuntimeException(self::offMessage());
        }
        // A retry is a new, explicitly requested job: new job ID, new idempotency key, fresh route and coin reservation.
        $copy = $gen->replicate(['provider_request_id', 'status_url', 'response_url', 'cancel_url', 'error', 'result_asset_ids', 'polls', 'submitted_at', 'finished_at',
            'display_id', 'idempotency_key', 'quote_id', 'stage', 'stage_log', 'progress', 'route_log', 'coin_state', 'provider_cost', 'purged_at']);
        $params = $copy->params ?? [];
        unset($params['coin_split'], $params['runware_result'], $params['reconciling'], $params['submit_tries']);
        $copy->fill(['status' => 'queued', 'user_id' => $user->id, 'attempt' => $gen->attempt + 1, 'retry_of_id' => $gen->id, 'polls' => 0,
            'idempotency_key' => (string) \Illuminate\Support\Str::uuid(), 'params' => $params]);
        if ($copy->coins && config('cgstudio.coins.debit_generation')) {
            $split = \App\Services\CoinWallet::reserve($user, (int) $copy->coins, 'Retry of '.$gen->display_id, $gen->project);
            if ($split === null) {
                throw new RuntimeException('Not enough CG Coins for this retry.');
            }
            $copy->fill(['coin_state' => 'reserved', 'params' => array_merge($params, ['coin_split' => $split])]);
        }
        $copy->save();
        if ($gen->subject instanceof PerformanceCapture) {
            $gen->subject->update(['ai_generation_id' => $copy->id]);
        }
        if ($gen->subject instanceof \App\Models\QuickCreation) {
            // The Quick Creation item follows its newest job (progress, errors and review use this link).
            $gen->subject->update(['ai_generation_id' => $copy->id, 'status' => 'generating']);
        }
        RunAiGeneration::dispatch($copy->id);
        Activity::log($gen->project, 'ai.retry', "{$gen->purposeLabel()} job #{$gen->id} retried as #{$copy->id} (attempt {$copy->attempt})");

        return $copy;
    }

    public function cancel(AiGeneration $gen, ?FalClient $fal = null): void
    {
        if (! $gen->isRunning()) {
            return;
        }
        try {
            app(\App\Services\Ai\Providers\ProviderRouter::class)->adapter($gen->provider ?: 'fal')->cancel($gen);
        } catch (\Throwable $e) {
            report($e);
        }
        $wasSubmitted = $gen->status !== 'queued';
        $gen->update(['status' => 'cancelled', 'finished_at' => now(), 'error' => 'Cancelled by user.']);
        $wasSubmitted ? $gen->settleCoins() : $gen->releaseCoins(); // a submitted request may already be billed by the provider
        Activity::log($gen->project, 'ai.cancelled', "{$gen->purposeLabel()} job #{$gen->id} cancelled");
        if ($gen->purpose === 'upscale') {
            app(\App\Services\Post\UpscaleService::class)->generationFinished($gen->fresh());
        }
    }

    /* ---------------------------------------------------------------- shot video takes */

    /** Every take (AI, performance capture or upload) is a new version of the shot's video asset. */
    public function storeShotVideo(Shot $shot, UploadedFile $file, User $user, string $note, ?AiGeneration $gen = null, array $sourceAssetIds = []): Asset
    {
        if (AssetService::detectType($file) !== 'video') {
            throw new RuntimeException('Shot takes must be video files (MP4, MOV, WebM…).');
        }
        if ($error = $this->assets->validate($file, $user)) {
            throw new RuntimeException($error);
        }

        return DB::transaction(function () use ($shot, $file, $user, $note, $gen, $sourceAssetIds) {
            if ($shot->videoAsset) {
                $version = $this->assets->addVersion($shot->videoAsset, $file, $user, $note);
                $asset = $shot->videoAsset->refresh();
            } else {
                $asset = $this->assets->createFromUpload($shot->project, $this->shots->folder($shot), $file, $user);
                $asset->update([
                    'title' => Str::limit("{$shot->code()} — Video", 150, ''), 'context' => 'generated_video',
                    'scene_ref' => $shot->sceneCode(), 'shot_ref' => $shot->shotCode(), 'tags' => ['shot', 'video'],
                    'description' => $note,
                ]);
                $asset->update(['base_name' => $this->assets->generateBaseName($shot->project, 'video', $asset->title, $asset->only('scene_ref', 'shot_ref'), $asset->id)]);
                $shot->update(['video_asset_id' => $asset->id]);
                $version = $asset->currentVersion;
                $version->update(['note' => $note]); // first take: say how it was made, not "Initial upload"
            }
            if ($gen) {
                $version->update(['ai_generation_id' => $gen->id]);
                $asset->update(['tags' => array_values(array_unique(array_merge($asset->tags ?? [], ['ai-generated'])))]);
            }
            foreach (array_unique(array_filter($sourceAssetIds)) as $id) {
                if ($id !== $asset->id) {
                    $asset->outgoingLinks()->firstOrCreate(['linked_asset_id' => $id, 'relation' => 'generated_from']);
                }
            }
            Activity::log($shot->project, 'shot.take', "Shot {$shot->code()}: video take v{$version->version} — {$note}", $asset);

            return $asset;
        });
    }

    /** Makes a version current; it needs review again unless it is the approved one. */
    /** Bridge shot video: each generation is a new version, saved next to the outgoing shot (04 Scenes & Shots). */
    public function storeBridgeVideo(BridgeShot $bridge, UploadedFile $file, User $user, string $note, ?AiGeneration $gen = null, array $sourceAssetIds = []): Asset
    {
        if ($error = $this->assets->validate($file, $user, 'video')) {
            throw new RuntimeException($error);
        }

        return DB::transaction(function () use ($bridge, $file, $user, $note, $gen, $sourceAssetIds) {
            $out = $bridge->fromShot;
            if ($bridge->videoAsset) {
                $version = $this->assets->addVersion($bridge->videoAsset, $file, $user, $note);
                $asset = $bridge->videoAsset->refresh();
            } else {
                $asset = $this->assets->createFromUpload($bridge->project, $this->shots->folder($out), $file, $user);
                $asset->update([
                    'title' => Str::limit('Bridge — '.$bridge->label(), 150, ''), 'context' => 'generated_video',
                    'scene_ref' => $out->sceneCode(), 'tags' => ['bridge', 'video'], 'description' => $note,
                ]);
                $asset->update(['base_name' => $this->assets->generateBaseName($bridge->project, 'video', $asset->title, $asset->only('scene_ref', 'shot_ref'), $asset->id)]);
                $bridge->update(['video_asset_id' => $asset->id]);
                $version = $asset->currentVersion;
                $version->update(['note' => $note]); // first take: say how it was made, not "Initial upload"
            }
            if ($gen) {
                $version->update(['ai_generation_id' => $gen->id]);
                $asset->update(['tags' => array_values(array_unique(array_merge($asset->tags ?? [], ['ai-generated'])))]);
            }
            foreach (array_unique(array_filter($sourceAssetIds)) as $id) {
                $asset->outgoingLinks()->firstOrCreate(['linked_asset_id' => $id, 'relation' => 'generated_from']);
            }
            Activity::log($bridge->project, 'bridge.video', "Bridge {$bridge->label()}: video v{$version->version} — {$note}", $asset);

            return $asset;
        });
    }

    public function useVersion(Asset $asset, int $versionId): void
    {
        $v = $asset->versions()->findOrFail($versionId);
        $asset->update(['current_version_id' => $v->id, 'status' => $v->id === $asset->approved_version_id ? 'approved' : 'draft', 'status_changed_at' => now()]);
    }

    /** Review status for any generated asset (take or audio). Approving pins the current version. */
    public function review(Asset $asset, string $status): void
    {
        if (! in_array($status, ['under_review', 'approved', 'rejected'], true) || $asset->status === $status) {
            return;
        }
        if ($status !== 'under_review' && $asset->status !== 'under_review') {
            $this->assets->changeStatus($asset, 'under_review', true);
        }
        $this->assets->changeStatus($asset->refresh(), $status, true);
    }

    /* ---------------------------------------------------------------- audio & voices */

    public static function voiceRules(): array
    {
        return array_keys(self::models('voice_models'));
    }

    public function setCharacterVoice(Character $character, ?array $voice): void
    {
        $character->update(['voice' => $voice ? $this->cleanVoice($voice) : null]);
        Activity::log($character->project, 'character.voice', "Default voice for {$character->name}: ".($voice ? "{$voice['voice_id']} ({$voice['model']})" : 'removed'));
    }

    public function cleanVoice(array $v): array
    {
        $cfg = self::model('voice_models', $v['model'] ?? null);
        if (! $cfg) {
            throw new RuntimeException('Choose a voice model.');
        }
        // I12 (H00): an approved, authorized Character Voice Studio voice is valid for its own provider model only.
        $profile = ! empty($v['voice_profile_id']) ? \App\Models\VoiceProfile::find($v['voice_profile_id']) : null;
        if ($profile) {
            if ($profile->status !== 'approved' || $profile->provider_voice_id !== ($v['voice_id'] ?? null)
                || (\App\Services\Voice\VoiceStudio::provider($profile->provider_model)['tts_model'] ?? null) !== $v['model']) {
                throw new RuntimeException('This character voice is not approved for this model.');
            }
            if ($why = app(\App\Services\Voice\VoiceStudio::class)->authorizationProblem($profile)) {
                throw new RuntimeException($why);
            }
        } elseif (! in_array($v['voice_id'] ?? null, $cfg['voices'], true)) {
            throw new RuntimeException('Choose a voice from the list.');
        }
        $speed = (float) ($v['speed'] ?? 1);
        $pitch = (int) ($v['pitch'] ?? 0);
        [$lo, $hi] = $cfg['speed'] ?? [0.5, 2];
        if ($speed < $lo || $speed > $hi || $pitch < -12 || $pitch > 12) {
            throw new RuntimeException("For {$cfg['label']} speed must be {$lo}–{$hi} and pitch −12 to +12.");
        }
        $emotion = $v['emotion'] ?? '';

        return array_filter(['model' => $v['model'], 'voice_id' => $v['voice_id'], 'speed' => round($speed, 2), 'pitch' => $pitch,
            'emotion' => in_array($emotion, $cfg['emotions'], true) ? $emotion : null]
            + ($profile ? ['voice_profile_id' => $profile->id, 'preset_id' => $v['preset_id'] ?? null, 'performance_preset_id' => $v['performance_preset_id'] ?? null,
                'language' => $v['language'] ?? $profile->primary_language, 'label' => $v['label'] ?? $profile->name] : []), fn ($x, $k) => $x !== null || $k === 'emotion', ARRAY_FILTER_USE_BOTH);
    }

    /**
     * One independent track per character in the shot. Dialogue written as "NAME: line" in the
     * shot is copied into that character's track. Returns how many tracks were created.
     */
    public function syncTracks(Shot $shot): int
    {
        $lines = $this->dialogueLines((string) $shot->dialogue);
        $existing = $shot->audioTracks()->pluck('character_name')->map(fn ($n) => mb_strtoupper($n))->all();
        $names = collect($shot->characters ?? [])->merge(array_keys($lines))->map(fn ($n) => mb_strtoupper(trim($n)))->filter()->unique();
        $created = 0;
        $pos = (int) $shot->audioTracks()->max('position');
        foreach ($names as $name) {
            if (in_array($name, $existing, true)) {
                continue;
            }
            $this->createTrack($shot, $name, $lines[$name] ?? null, ++$pos);
            $created++;
        }

        return $created;
    }

    public function addTrack(Shot $shot, string $name): ShotAudioTrack
    {
        $name = mb_strtoupper(trim($name));
        if ($name === '') {
            throw new RuntimeException('Enter a character or track name.');
        }
        if ($shot->audioTracks()->whereRaw('UPPER(character_name) = ?', [$name])->exists()) {
            throw new RuntimeException("{$name} already has a track in this shot.");
        }

        return $this->createTrack($shot, $name, null, (int) $shot->audioTracks()->max('position') + 1);
    }

    private function createTrack(Shot $shot, string $name, ?string $text, int $pos): ShotAudioTrack
    {
        $character = $shot->project->characters()->where('name', CharacterService::displayName($name))->first();

        return $shot->audioTracks()->create([
            'project_id' => $shot->project_id, 'character_id' => $character?->id, 'character_name' => $name,
            'text' => $text, 'position' => $pos, 'offset_seconds' => 0, 'volume' => 100,
        ]);
    }

    /** "MAYA: Nothing here has changed." → ['MAYA' => 'Nothing here has changed.'] (lines joined per speaker). */
    public function dialogueLines(string $dialogue): array
    {
        $out = [];
        foreach (preg_split('/\R/u', $dialogue) as $line) {
            if (preg_match('/^\s*([\p{Lu}][\p{Lu}\p{N} .\'\-]{0,40})\s*(?:\([^)]*\))?\s*:\s*(.+)$/u', $line, $m)) {
                $name = mb_strtoupper(trim($m[1]));
                $out[$name] = trim(($out[$name] ?? '').' '.trim($m[2]));
            }
        }

        return $out;
    }

    public function updateTrack(ShotAudioTrack $track, array $d): void
    {
        $offset = (float) ($d['offset_seconds'] ?? 0);
        $volume = (int) ($d['volume'] ?? 100);
        if ($offset < 0 || $offset > 600 || $volume < 0 || $volume > 100) {
            throw new RuntimeException('Start time must be 0–600 s and volume 0–100.');
        }
        $voice = ! empty($d['override']) ? $this->cleanVoice($d['voice'] ?? []) : null;
        $track->update(['text' => trim((string) ($d['text'] ?? '')) ?: null, 'offset_seconds' => round($offset, 2), 'volume' => $volume, 'voice' => $voice]);
    }

    public function audioFolder(Shot $shot): ProjectFolder
    {
        $root = $shot->project->folders()->whereNull('parent_id')->where('code', 'AUD')->firstOrFail();

        return $shot->project->folders()->firstOrCreate(['parent_id' => $root->id, 'name' => 'Dialogue'], ['position' => (int) $root->children()->max('position') + 1]);
    }

    /** Uploaded or generated audio for a track; later files become new versions (takes). */
    public function storeTrackAudio(ShotAudioTrack $track, UploadedFile $file, User $user, string $note, ?AiGeneration $gen = null): Asset
    {
        if (AssetService::detectType($file) !== 'audio') {
            throw new RuntimeException('Audio tracks must be audio files (WAV, MP3, M4A…).');
        }
        if ($error = $this->assets->validate($file, $user)) {
            throw new RuntimeException($error);
        }
        $shot = $track->shot;

        return DB::transaction(function () use ($track, $shot, $file, $user, $note, $gen) {
            if ($track->asset) {
                $version = $this->assets->addVersion($track->asset, $file, $user, $note);
                $asset = $track->asset->refresh();
            } else {
                $asset = $this->assets->createFromUpload($shot->project, $this->audioFolder($shot), $file, $user);
                $name = CharacterService::displayName($track->character_name);
                $asset->update([
                    'title' => Str::limit("{$shot->code()} — {$name} (voice)", 150, ''), 'context' => 'audio',
                    'scene_ref' => $shot->sceneCode(), 'shot_ref' => $shot->shotCode(), 'character_ref' => $name, 'tags' => ['dialogue', Str::slug($name)],
                ]);
                $asset->update(['base_name' => $this->assets->generateBaseName($shot->project, 'audio', $asset->title, $asset->only('scene_ref', 'shot_ref'), $asset->id)]);
                $track->update(['asset_id' => $asset->id]);
                $version = $asset->currentVersion;
                $version->update(['note' => $note]); // first take: say how it was made, not "Initial upload"
            }
            if ($gen) {
                $version->update(['ai_generation_id' => $gen->id]);
                $asset->update(['tags' => array_values(array_unique(array_merge($asset->tags ?? [], ['ai-generated'])))]);
            }
            if ($shot->video_asset_id) {
                $asset->outgoingLinks()->firstOrCreate(['linked_asset_id' => $shot->video_asset_id, 'relation' => 'audio_for']);
            }
            Activity::log($shot->project, 'shot.audio', "Shot {$shot->code()}: {$track->character_name} audio v{$version->version} — {$note}", $asset);

            return $asset;
        });
    }

    /* ---------------------------------------------------------------- performance capture */

    /**
     * Stores a recorded performance for a shot. One piece, 30 seconds maximum — longer recordings
     * are refused (never split into segments). The source video and calibration are kept.
     */
    public function createCapture(Shot $shot, UploadedFile $file, User $user, array $o): PerformanceCapture
    {
        if (AssetService::detectType($file) !== 'video') {
            throw new RuntimeException('Upload the performance as a video file (MP4, MOV, WebM…).');
        }
        if (empty($o['consent'])) {
            throw new RuntimeException('Confirm you have permission to use this person’s performance and likeness.');
        }
        $seconds = MediaDuration::seconds($file->getRealPath());
        $source = 'file';
        if ($seconds === null && is_numeric($o['client_duration'] ?? null) && (float) $o['client_duration'] > 0) {
            [$seconds, $source] = [(float) $o['client_duration'], 'browser'];
        }
        if ($seconds === null) {
            throw new RuntimeException('Could not read the length of this video. Export it as MP4 or WebM and try again.');
        }
        if ($seconds > PerformanceCapture::MAX_SECONDS + 0.05) {
            throw new RuntimeException('This recording is '.number_format($seconds, 1).' s long. Performance capture is limited to '.PerformanceCapture::MAX_SECONDS
                .' seconds in one piece — trim the recording and upload it again.');
        }
        [$identity, $character] = $this->identity($shot, (string) ($o['identity'] ?? 'start_frame'));
        if ($error = $this->assets->validate($file, $user)) {
            throw new RuntimeException($error);
        }

        return DB::transaction(function () use ($shot, $file, $user, $o, $seconds, $source, $identity, $character) {
            $asset = $this->assets->createFromUpload($shot->project, $this->shots->folder($shot), $file, $user);
            $asset->update([
                'title' => Str::limit("{$shot->code()} — Performance capture (source)", 150, ''), 'context' => 'reference',
                'scene_ref' => $shot->sceneCode(), 'shot_ref' => $shot->shotCode(), 'tags' => ['performance-capture', 'source'],
                'description' => trim((string) ($o['notes'] ?? '')) ?: null,
            ]);
            $capture = PerformanceCapture::create([
                'project_id' => $shot->project_id, 'shot_id' => $shot->id, 'source_asset_id' => $asset->id,
                'identity_asset_id' => $identity->id, 'character_id' => $character?->id,
                'duration_seconds' => round($seconds, 2), 'duration_source' => $source, 'calibration' => $shot->calibration,
                'consent' => true, 'consent_at' => now(), 'notes' => trim((string) ($o['notes'] ?? '')) ?: null,
            ]);
            Activity::log($shot->project, 'performance.captured', "Shot {$shot->code()}: performance recorded (".number_format($seconds, 1).' s)', $asset);

            return $capture;
        });
    }

    /** @return array{0: Asset, 1: ?Character} */
    private function identity(Shot $shot, string $choice): array
    {
        if ($choice === 'start_frame') {
            if (! $shot->startFrame) {
                throw new RuntimeException('This shot has no start frame yet. Add one in Scenes & Shots, or pick a character image.');
            }

            return [$shot->startFrame, null];
        }
        if (str_starts_with($choice, 'character:')) {
            $character = $shot->project->characters()->find((int) substr($choice, 10));
            $ref = $character?->approvedReferences()->firstWhere('is_primary', true);
            if (! $ref) {
                throw new RuntimeException('That character has no approved main image yet.');
            }

            return [$ref->asset, $character];
        }
        throw new RuntimeException('Choose who the performance becomes.');
    }
}
