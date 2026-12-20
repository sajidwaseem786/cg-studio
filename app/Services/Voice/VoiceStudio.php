<?php

namespace App\Services\Voice;

use App\Models\Activity;
use App\Models\Asset;
use App\Models\Character;
use App\Models\LibraryPreset;
use App\Models\User;
use App\Models\VoiceProfile;
use App\Models\VoiceSample;
use App\Services\AssetService;
use App\Services\Generation\GenerationService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * H00 — Implementation & Compatibility Helper for I12 Character Voice Studio.
 * Validation, coverage, authorization checks, training-pack assembly and Character Voice Presets.
 * Reuses AssetService (versioned assets), LibraryPreset (Universal Preset Manager) and the AI job queue.
 */
class VoiceStudio
{
    /** V1.41.2 AM-023: longest single microphone recording. */
    public const MAX_RECORDING_SECONDS = 120;

    public const PRESET_CATEGORY = 'character_voice';

    public const PRESET_FIELDS = ['voice|identity' => 'Voice identity preset', 'voice|performance' => 'Voice performance preset', 'voice|combined' => 'Combined character voice preset'];

    /** Performance presets → provider controls. Unsupported emotions become delivery guidance only. */
    public const PERFORMANCES = [
        'Neutral conversation' => ['emotion' => 'neutral', 'speed' => 1.0, 'pitch' => 0, 'intensity' => 1.0],
        'Happy' => ['emotion' => 'happy', 'speed' => 1.05, 'pitch' => 1, 'intensity' => 1.1],
        'Sad' => ['emotion' => 'sad', 'speed' => 0.9, 'pitch' => -1, 'intensity' => 0.9],
        'Angry confrontation' => ['emotion' => 'angry', 'speed' => 1.05, 'pitch' => 0, 'intensity' => 1.3],
        'Afraid' => ['emotion' => 'fearful', 'speed' => 1.1, 'pitch' => 1, 'intensity' => 1.0],
        'Calm' => ['emotion' => 'neutral', 'speed' => 0.92, 'pitch' => 0, 'intensity' => 0.85],
        'Emotional confession' => ['emotion' => 'sad', 'speed' => 0.88, 'pitch' => 0, 'intensity' => 1.0],
        'Public speech' => ['emotion' => 'neutral', 'speed' => 0.95, 'pitch' => 0, 'intensity' => 1.2],
        'Sarcastic response' => ['emotion' => null, 'speed' => 0.95, 'pitch' => 0, 'intensity' => 1.0, 'guidance' => 'sarcastic'],
        'Whispering' => ['emotion' => null, 'speed' => 0.9, 'pitch' => 0, 'intensity' => 0.4, 'guidance' => 'whispering'],
        'Shouting' => ['emotion' => 'angry', 'speed' => 1.0, 'pitch' => 1, 'intensity' => 1.6, 'guidance' => 'shouting'],
        'Dramatic monologue' => ['emotion' => null, 'speed' => 0.9, 'pitch' => 0, 'intensity' => 1.3, 'guidance' => 'dramatic'],
    ];

    public function __construct(private AssetService $assets) {}

    public static function enabled(): bool
    {
        return (bool) config('cgstudio.voice_studio.enabled', true);
    }

    public static function providers(?string $method = null): array
    {
        return array_filter((array) config('cgstudio.voice_studio.providers', []), fn ($p) => ! $method || $p['method'] === $method);
    }

    public static function provider(?string $key): ?array
    {
        return $key ? (config('cgstudio.voice_studio.providers')[$key] ?? null) : null;
    }

    /** A provider can run only when its connector is configured (fal.ai today; ElevenLabs is not connected). */
    public static function providerAvailable(array $p): ?string
    {
        return match ($p['connector']) {
            'fal' => \App\Services\Ai\FalClient::configured() ? null : GenerationService::offMessage(),
            default => $p['provider'].' is not connected in this installation (needs a company account and server-side credentials).',
        };
    }

    public static function scripts(): array
    {
        static $s;

        return $s ??= json_decode(file_get_contents(database_path('data/voice-training-scripts-v1_40_1.json')), true);
    }

    public static function coins(?float $usd): ?int
    {
        return $usd === null ? null : (int) ceil($usd * (float) config('cgstudio.voice_studio.coins_per_usd', 137));
    }

    /* ------------------------------------------------------------------ authorization */

    /**
     * Null when allowed; otherwise the reason. $purpose: train | generate | share | public | cross_project.
     */
    public function authorizationProblem(VoiceProfile $p, string $purpose = 'generate', ?int $projectId = null): ?string
    {
        $a = $p->authorization();
        if (! $a) {
            return 'Record the speaker authorization first (Step 01).';
        }
        $state = $a->state();
        if ($state !== 'active') {
            return "The speaker authorization is {$state}. New voice generation is blocked.";
        }
        if ($projectId && $projectId !== $p->project_id && ! $a->cross_project_usage) {
            return 'The speaker authorized this voice for its original project only.';
        }
        if (in_array($purpose, ['share', 'public'], true) && ! $a->sharing_permission) {
            return 'The speaker did not allow this voice to be shared.';
        }

        return null;
    }

    /* ------------------------------------------------------------------ samples */

    /**
     * Store a sample: the original is kept unchanged; the locally processed copy (standard WAV) is a separate asset.
     */
    public function addSample(VoiceProfile $p, UploadedFile $original, ?UploadedFile $processed, array $meta, User $user): VoiceSample
    {
        $ext = strtolower($original->getClientOriginalExtension());
        if (! in_array($ext, config('cgstudio.voice_studio.formats'), true)) {
            throw new RuntimeException('Unsupported audio format. Use WAV, MP3, M4A, AAC, OGG or FLAC.');
        }
        // V1.41.2 AM-023: a microphone recording is at most 120 seconds (measured from the file when possible).
        if (($meta['source'] ?? '') === 'record') {
            $secs = \App\Support\MediaDuration::seconds($original->getRealPath(), $ext) ?? (float) ($meta['metrics']['duration'] ?? 0);
            if ($secs > self::MAX_RECORDING_SECONDS + 0.5) {
                throw new RuntimeException('A recording can be at most 120 seconds. Record it in shorter takes.');
            }
        }
        foreach (array_filter([$original, $processed]) as $f) {
            if ($error = $this->assets->validate($f, $user, 'audio')) {
                throw new RuntimeException($error);
            }
        }
        $folder = $this->assets->folderForType($p->project, 'audio');
        $asset = $this->assets->createFromUpload($p->project, $folder, $original, $user);
        $asset->update(['context' => 'voice_training', 'tags' => ['voice-training', 'i12'], 'title' => mb_substr(($meta['name'] ?? 'Recording').' — '.$p->name, 0, 150)]);
        $proc = null;
        if ($processed) {
            $proc = $this->assets->createFromUpload($p->project, $folder, $processed, $user);
            $proc->update(['context' => 'voice_training', 'tags' => ['voice-training', 'i12', 'processed'], 'title' => mb_substr(($meta['name'] ?? 'Recording').' (processed) — '.$p->name, 0, 150)]);
        }
        $sample = $p->samples()->create([
            'asset_id' => $asset->id, 'processed_asset_id' => $proc?->id, 'name' => mb_substr($meta['name'] ?? 'Recording', 0, 120),
            'source' => in_array($meta['source'] ?? '', ['record', 'upload', 'quick_load'], true) ? $meta['source'] : 'upload',
            'category' => array_key_exists($meta['category'] ?? '', self::scripts()['emotions']) ? $meta['category'] : 'neutral',
            'transcript' => mb_substr((string) ($meta['transcript'] ?? ''), 0, 2000), 'language' => array_key_exists($meta['language'] ?? '', VoiceProfile::LANGUAGES) ? $meta['language'] : $p->primary_language,
            'duration' => round(max(0, (float) ($meta['metrics']['duration'] ?? 0)), 2), 'metrics' => self::cleanMetrics($meta['metrics'] ?? []),
            'session' => (int) ($meta['session'] ?? 1),
        ]);
        $this->classify($sample);
        Activity::log($p->project, 'voice.sample', "Voice sample “{$sample->name}” added to {$p->name} (free)");

        return $sample;
    }

    public static function cleanMetrics(array $m): array
    {
        $f = fn ($k, $lo, $hi) => isset($m[$k]) && is_numeric($m[$k]) ? round(max($lo, min($hi, (float) $m[$k])), 3) : null;

        return array_filter(['duration' => $f('duration', 0, 7200), 'peak' => $f('peak', 0, 1), 'clip_pct' => $f('clip_pct', 0, 100), 'rms_db' => $f('rms_db', -120, 0),
            'noise_db' => $f('noise_db', -120, 0), 'silence_pct' => $f('silence_pct', 0, 100), 'sample_rate' => $f('sample_rate', 0, 384000), 'channels' => $f('channels', 0, 8)],
            fn ($v) => $v !== null);
    }

    /** Ready / Needs Improvement / Rejected with explanations and corrections. Local and free. */
    public function classify(VoiceSample $s): VoiceSample
    {
        $m = $s->metrics ?? [];
        $c = $s->checks ?? [];
        $issues = [];
        $bad = $warn = false;
        $add = function (string $sev, string $issue, string $fix) use (&$issues, &$bad, &$warn) {
            $issues[] = compact('sev', 'issue', 'fix');
            $sev === 'reject' ? $bad = true : $warn = true;
        };
        $d = (float) ($m['duration'] ?? $s->duration);
        if ($d < 1.5) {
            $add('reject', 'Insufficient duration (under 1.5 s).', 'Record a full sentence of at least 3 seconds.');
        }
        if (! isset($m['peak'])) {
            $add('warn', 'The browser could not analyse this file.', 'Convert it to WAV or MP3 and upload again, or check it by ear and confirm below.');
        }
        if (($m['clip_pct'] ?? 0) > 5) {
            $add('reject', 'Severe audio clipping.', 'Lower the input gain or move back from the microphone, then re-record.');
        } elseif (($m['clip_pct'] ?? 0) > 0.5) {
            $add('warn', 'Some audio clipping.', 'Lower the input gain slightly; normalisation cannot repair clipped peaks.');
        }
        if (($m['noise_db'] ?? -90) > -35) {
            $add('reject', 'Strong background noise.', 'Record in a quieter room; switch off fans, TV and music.');
        } elseif (($m['noise_db'] ?? -90) > -48) {
            $add('warn', 'Audible background noise.', 'Use the free noise gate when preparing, or record in a quieter place.');
        }
        if (($m['silence_pct'] ?? 0) > 70) {
            $add('reject', 'Mostly silence.', 'Re-record; speak continuously while recording.');
        } elseif (($m['silence_pct'] ?? 0) > 40) {
            $add('warn', 'Excessive silence.', 'Use “Trim silence” to remove long pauses.');
        }
        if (isset($m['rms_db']) && $m['rms_db'] < -38) {
            $add('warn', 'Speech is very quiet (poor clarity).', 'Move closer to the microphone or use “Normalise volume”.');
        }
        if (isset($m['sample_rate']) && $m['sample_rate'] < 16000) {
            $add('warn', 'Low sample rate (under 16 kHz).', 'Record at 44.1 or 48 kHz.');
        }
        if (($c['multiple_speakers'] ?? false)) {
            $add('reject', 'More than one speaker.', 'Use a recording with only the authorized speaker.');
        }
        if (($c['music'] ?? false)) {
            $add('reject', 'Music or other sound interference.', 'Record without background music.');
        }
        if (! ($c['confirmed'] ?? false)) {
            $add('warn', 'Single speaker and no music not yet confirmed (cannot be detected automatically).', 'Listen and tick “One speaker, no music”.');
        }
        $s->update(['issues' => $issues, 'status' => $bad ? 'rejected' : ($warn ? 'needs_improvement' : 'ready')]);

        return $s;
    }

    /* ------------------------------------------------------------------ coverage (Step 07) */

    public function coverage(VoiceProfile $p): array
    {
        $prov = self::provider($p->provider_model) ?? [];
        $samples = $p->samples()->get();
        $accepted = $samples->where('status', 'ready');
        $min = (float) ($prov['min_seconds'] ?? 0);
        $rec = (float) ($prov['recommended_seconds'] ?? $min);
        $acc = (float) $accepted->sum('duration');
        $missing = [];
        $auth = $this->authorizationProblem($p, 'train');
        if ($auth) {
            $missing[] = $auth;
        }
        if (! $prov) {
            $missing[] = 'Choose a voice creation method and provider (Step 02).';
        }
        if ($prov && $acc < $min) {
            $missing[] = 'Accepted recordings: '.self::dur($acc).' of '.self::dur($min).' minimum.';
        }
        if ($accepted->isNotEmpty() && $accepted->contains(fn ($s) => ! $s->processed_asset_id)) {
            $missing[] = 'Prepare every accepted recording (free local WAV conversion) before training.';
        }
        $lang = $samples->groupBy('language')->map(fn ($g) => (float) $g->where('status', 'ready')->sum('duration'));
        if ($prov && ($prov['languages'][$p->primary_language] ?? 'not validated') !== 'validated') {
            $missing[] = VoiceProfile::LANGUAGES[$p->primary_language].' is not validated for '.$prov['label'].'.';
        }
        $rmsSpread = $accepted->pluck('metrics.rms_db')->filter(fn ($v) => $v !== null);
        $consistent = $rmsSpread->count() < 2 || ($rmsSpread->max() - $rmsSpread->min()) <= 12;
        $pct = $min > 0 ? (int) min(100, floor($acc / $min * 100)) : 0;
        $state = $missing ? ($pct >= 80 && count($missing) === 1 && ! $auth ? 'Almost Ready' : 'Not Ready') : 'Ready for Training';

        return [
            'total' => $samples->count(), 'accepted' => $accepted->count(), 'rejected' => $samples->where('status', 'rejected')->count(),
            'improve' => $samples->where('status', 'needs_improvement')->count(),
            'total_seconds' => (float) $samples->sum('duration'), 'accepted_seconds' => $acc, 'min_seconds' => $min, 'recommended_seconds' => $rec,
            'remaining_seconds' => max(0, $min - $acc), 'languages' => $lang->all(), 'categories' => $samples->groupBy('category')->map->count()->all(),
            'consistent' => $consistent, 'authorization' => $auth ? 'Missing or invalid' : 'Active', 'missing' => $missing, 'percent' => $pct, 'state' => $state,
            'recommended_percent' => $rec > 0 ? (int) min(100, floor($acc / $rec * 100)) : 0,
        ];
    }

    public static function dur(float $s): string
    {
        return $s >= 60 ? floor($s / 60).' min '.str_pad((string) round(fmod($s, 60)), 2, '0', STR_PAD_LEFT).' s' : round($s, 1).' s';
    }

    /* ------------------------------------------------------------------ training pack */

    /** Join the processed (standard WAV) versions of accepted samples into one PCM WAV, up to $max seconds. */
    public function pack(VoiceProfile $p, ?float $max = null): string
    {
        $fmt = null;
        $data = '';
        $limit = null;
        foreach ($p->samples()->where('status', 'ready')->whereNotNull('processed_asset_id')->orderBy('id')->get() as $s) {
            $v = Asset::find($s->processed_asset_id)?->currentVersion;
            if (! $v) {
                continue;
            }
            [$f, $pcm] = self::parseWav(Storage::disk($v->disk)->get($v->path));
            $fmt ??= $f;
            if ($f['rate'] !== $fmt['rate'] || $f['channels'] !== $fmt['channels'] || $f['bits'] !== $fmt['bits']) {
                continue; // all prepared files share one format; skip any that do not
            }
            $limit ??= $max ? (int) ($max * $fmt['rate'] * $fmt['channels'] * $fmt['bits'] / 8) : PHP_INT_MAX;
            $data .= substr($pcm, 0, max(0, $limit - strlen($data)));
            if (strlen($data) >= $limit) {
                break;
            }
        }
        if (! $fmt || $data === '') {
            throw new RuntimeException('No prepared, accepted recordings to send.');
        }

        return self::wav($data, $fmt['rate'], $fmt['channels'], $fmt['bits']);
    }

    public static function parseWav(string $bytes): array
    {
        if (substr($bytes, 0, 4) !== 'RIFF' || substr($bytes, 8, 4) !== 'WAVE') {
            throw new RuntimeException('Prepared file is not a WAV file.');
        }
        $pos = 12;
        $fmt = null;
        while ($pos + 8 <= strlen($bytes)) {
            $id = substr($bytes, $pos, 4);
            $len = unpack('V', substr($bytes, $pos + 4, 4))[1];
            if ($id === 'fmt ') {
                $u = unpack('vformat/vchannels/Vrate/Vbyterate/vblock/vbits', substr($bytes, $pos + 8, 16));
                if ($u['format'] !== 1) {
                    throw new RuntimeException('Prepared WAV must be PCM.');
                }
                $fmt = ['rate' => $u['rate'], 'channels' => $u['channels'], 'bits' => $u['bits']];
            } elseif ($id === 'data' && $fmt) {
                return [$fmt, substr($bytes, $pos + 8, $len)];
            }
            $pos += 8 + $len + ($len % 2);
        }
        throw new RuntimeException('Prepared WAV has no audio data.');
    }

    public static function wav(string $pcm, int $rate, int $channels, int $bits): string
    {
        $block = $channels * $bits / 8;

        return 'RIFF'.pack('V', 36 + strlen($pcm)).'WAVEfmt '.pack('VvvVVvv', 16, 1, $channels, $rate, $rate * $block, $block, $bits).'data'.pack('V', strlen($pcm)).$pcm;
    }

    /* ------------------------------------------------------------------ presets (Universal Preset Manager) */

    /** Approved voice → Voice Identity Preset (private by default). Free: never triggers training. */
    public function saveIdentityPreset(VoiceProfile $p, User $user, array $o, bool $asNewVersion = false): LibraryPreset
    {
        if ($p->status !== 'approved' || ! $p->provider_voice_id) {
            throw new RuntimeException('Approve the generated voice first (Step 11).');
        }
        $prov = self::provider($p->provider_model);
        $existing = LibraryPreset::where('user_id', $user->id)->where('category', self::PRESET_CATEGORY)->where('field', 'voice|identity')
            ->where('meta->voice_profile_id', $p->id)->latest('id')->first();
        $version = $asNewVersion && $existing ? (int) ($existing->meta['preset_version'] ?? 1) + 1 : 1;
        $auth = $p->authorization();
        $meta = [
            'type' => 'identity', 'voice_profile_id' => $p->id, 'provider_voice_id' => $p->provider_voice_id, 'provider' => $prov['provider'] ?? null,
            'model' => $prov['tts_model'] ?? null, 'creation_model' => $p->provider_model, 'method' => $p->method, 'voice_version' => $p->voice_version,
            'preset_version' => $version, 'previous_id' => $asNewVersion ? $existing?->id : null, 'character_id' => $o['character_id'] ?? $p->character_id,
            'languages' => $p->languages(), 'accent' => $p->accent, 'emotion' => $o['emotion'] ?? 'neutral', 'speed' => (float) ($o['speed'] ?? 1),
            'pitch' => (int) ($o['pitch'] ?? 0), 'intensity' => (float) ($o['intensity'] ?? 1), 'pronunciation' => mb_substr((string) ($o['pronunciation'] ?? ''), 0, 1000),
            'authorization_id' => $auth?->id, 'scope' => $auth ? array_keys(array_filter(['project' => $auth->project_usage, 'commercial' => $auth->commercial_usage,
                'cross_project' => $auth->cross_project_usage, 'sharing' => $auth->sharing_permission])) : [],
            'visibility' => 'private', 'approval' => 'approved', 'preview_asset_id' => $p->preview_asset_id, 'project_id' => $p->project_id,
        ];
        $preset = LibraryPreset::create([
            'user_id' => $user->id, 'category' => self::PRESET_CATEGORY, 'field' => 'voice|identity', 'field_label' => self::PRESET_FIELDS['voice|identity'],
            'name' => mb_substr(($o['name'] ?? '') ?: $p->name.' — Original Voice', 0, 120).($version > 1 ? " · v{$version}" : ''),
            'value' => mb_substr((string) ($o['description'] ?? $p->description ?? ''), 0, 2000) ?: 'Approved character voice identity.',
            'tags' => ['voice', 'identity', $p->method], 'meta' => $meta, 'is_public' => false,
        ]);
        $preset->update(['meta' => $meta + ['canonical_id' => 'VP-'.str_pad((string) $preset->id, 6, '0', STR_PAD_LEFT)]]);
        Activity::log($p->project, 'voice.preset', "Character voice preset “{$preset->name}” saved (free)");

        return $preset;
    }

    /** Standard performance presets (free, shared by all identities). Idempotent. */
    public static function seedPerformancePresets(): void
    {
        foreach (self::PERFORMANCES as $name => $s) {
            LibraryPreset::updateOrCreate(['user_id' => null, 'category' => self::PRESET_CATEGORY, 'field' => 'voice|performance', 'name' => $name], [
                'field_label' => self::PRESET_FIELDS['voice|performance'], 'value' => self::performanceText($name, $s), 'tags' => ['voice', 'performance'],
                'meta' => ['type' => 'performance'] + $s + ['canonical_id' => 'VPF-'.strtoupper(substr(md5($name), 0, 8))], 'is_public' => false,
            ]);
        }
    }

    public static function performanceText(string $name, array $s): string
    {
        return "{$name}: ".($s['emotion'] ? "emotion {$s['emotion']}, " : '').'speed '.$s['speed'].', pitch '.$s['pitch'].', intensity '.$s['intensity']
            .(! empty($s['guidance']) ? " — {$s['guidance']} delivery is guidance only for providers without that emotion" : '').'.';
    }

    public function savePerformancePreset(User $user, string $name, array $s): LibraryPreset
    {
        $clean = ['emotion' => in_array($s['emotion'] ?? null, ['neutral', 'happy', 'sad', 'angry', 'fearful', 'disgusted', 'surprised'], true) ? $s['emotion'] : null,
            'speed' => round(max(0.5, min(2, (float) ($s['speed'] ?? 1))), 2), 'pitch' => max(-12, min(12, (int) ($s['pitch'] ?? 0))),
            'intensity' => round(max(0, min(2, (float) ($s['intensity'] ?? 1))), 2), 'guidance' => mb_substr((string) ($s['guidance'] ?? ''), 0, 200) ?: null];

        return LibraryPreset::create(['user_id' => $user->id, 'category' => self::PRESET_CATEGORY, 'field' => 'voice|performance', 'field_label' => self::PRESET_FIELDS['voice|performance'],
            'name' => mb_substr($name, 0, 120), 'value' => self::performanceText($name, $clean), 'tags' => ['voice', 'performance'], 'meta' => ['type' => 'performance'] + $clean, 'is_public' => false]);
    }

    /** Identity + performance → combined preset. No retraining, no charge. */
    public function saveCombinedPreset(User $user, LibraryPreset $identity, LibraryPreset $performance, ?string $name = null): LibraryPreset
    {
        abort_unless(($identity->meta['type'] ?? '') === 'identity' && ($performance->meta['type'] ?? '') === 'performance', 422);
        $meta = ['type' => 'combined', 'identity_preset_id' => $identity->id, 'performance_preset_id' => $performance->id,
            'voice_profile_id' => $identity->meta['voice_profile_id'], 'character_id' => $identity->meta['character_id'] ?? null, 'visibility' => 'private'];

        return LibraryPreset::create(['user_id' => $user->id, 'category' => self::PRESET_CATEGORY, 'field' => 'voice|combined', 'field_label' => self::PRESET_FIELDS['voice|combined'],
            'name' => mb_substr($name ?: preg_replace('/ — Original Voice.*$/', '', $identity->name).' — '.$performance->name, 0, 120),
            'value' => 'Uses '.$identity->name.' with “'.$performance->name.'” delivery.', 'tags' => ['voice', 'combined'], 'meta' => $meta, 'is_public' => false]);
    }

    /** Resolve any character-voice preset into the voice array used by Character->voice / ShotAudioTrack->voice. */
    public function voiceFor(LibraryPreset $preset, ?LibraryPreset $performance = null): array
    {
        $m = $preset->meta ?? [];
        if (($m['type'] ?? '') === 'combined') {
            $identity = LibraryPreset::findOrFail($m['identity_preset_id']);
            $performance ??= LibraryPreset::find($m['performance_preset_id']);
            $m = $identity->meta;
        } elseif (($m['type'] ?? '') !== 'identity') {
            throw new RuntimeException('Choose a voice identity or combined preset.');
        }
        $perf = $performance?->meta ?? [];
        $profile = VoiceProfile::find($m['voice_profile_id'] ?? 0);
        if (! $profile || $profile->status !== 'approved' || ! $profile->provider_voice_id) {
            throw new RuntimeException('This voice preset no longer points to an approved voice.');
        }

        return array_filter([
            'model' => $m['model'], 'voice_id' => $profile->provider_voice_id, 'voice_profile_id' => $profile->id, 'preset_id' => $preset->id,
            'performance_preset_id' => $performance?->id, 'speed' => (float) ($perf['speed'] ?? $m['speed'] ?? 1), 'pitch' => (int) ($perf['pitch'] ?? $m['pitch'] ?? 0),
            'emotion' => array_key_exists('emotion', $perf) ? $perf['emotion'] : ($m['emotion'] ?? null), 'language' => $profile->primary_language,
            'label' => $preset->name.($performance ? ' · '.$performance->name : ''),
        ], fn ($v) => $v !== null);
    }

    /** Per-line performance on the character's approved voice. Identity unchanged; free; no retraining. */
    public function setTrackPerformance(\App\Models\ShotAudioTrack $track, ?int $presetId, User $user): ?LibraryPreset
    {
        $identity = $track->character?->default_voice_preset_id ? LibraryPreset::find($track->character->default_voice_preset_id) : null;
        if (! $identity) {
            throw new RuntimeException("{$track->character_name} has no character voice preset.");
        }
        $perf = $presetId ? LibraryPreset::visibleTo($user->id)->where('category', self::PRESET_CATEGORY)->where('field', 'voice|performance')->find($presetId) : null;
        $track->update(['voice' => $perf ? app(GenerationService::class)->cleanVoice($this->voiceFor($identity, $perf)) : null]);

        return $perf;
    }

    /** Character Management: default Character Voice Preset (optional; characters without one keep working). */
    public function associate(Character $c, ?LibraryPreset $preset, User $user): void
    {
        if (! $preset) {
            $c->update(['default_voice_preset_id' => null]);
            Activity::log($c->project, 'character.voice', "Character voice preset removed from {$c->name}");

            return;
        }
        $profile = VoiceProfile::find($preset->meta['voice_profile_id'] ?? 0);
        if ($profile && ($why = $this->authorizationProblem($profile, 'generate', $c->project_id))) {
            throw new RuntimeException($why);
        }
        $c->update(['default_voice_preset_id' => $preset->id, 'voice' => $this->voiceFor($preset)]);
        Activity::log($c->project, 'character.voice', "Character voice preset “{$preset->name}” set as default for {$c->name}");
    }
}
