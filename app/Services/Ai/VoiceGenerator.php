<?php

namespace App\Services\Ai;

use App\Jobs\RunAiGeneration;
use App\Models\Activity;
use App\Models\AiGeneration;
use App\Models\ShotAudioTrack;
use App\Models\User;
use App\Services\Generation\GenerationService;
use Illuminate\Http\UploadedFile;
use RuntimeException;

/** Speech for one character's track in one shot (independent of the other characters). */
class VoiceGenerator
{
    public const MAX_CHARS = 5000;

    public function __construct(private FalClient $fal, private GenerationService $gen) {}

    public function start(ShotAudioTrack $track, User $user): AiGeneration
    {
        $text = trim((string) $track->text);
        if ($text === '') {
            throw new RuntimeException("Write {$track->character_name}’s line first.");
        }
        if (mb_strlen($text) > self::MAX_CHARS) {
            throw new RuntimeException('The line is too long for one request (max '.self::MAX_CHARS.' characters).');
        }
        $voice = $track->effectiveVoice();
        if (! $voice) {
            throw new RuntimeException("Choose a voice for {$track->character_name} (character default in Voices, or override on this track).");
        }
        $cfg = $this->gen->assertModel('voice_models', $voice['model'] ?? null);
        // I12 (H00): Character Voice Studio voices need an active speaker authorization at generation time.
        if (! empty($voice['voice_profile_id']) && ($profile = \App\Models\VoiceProfile::find($voice['voice_profile_id']))) {
            if ($why = app(\App\Services\Voice\VoiceStudio::class)->authorizationProblem($profile, 'generate', $track->project_id)) {
                throw new RuntimeException($why);
            }
        }
        $gen = AiGeneration::create([
            'project_id' => $track->project_id, 'user_id' => $user->id, 'subject_type' => ShotAudioTrack::class, 'subject_id' => $track->id,
            'purpose' => 'voice_line', 'provider' => 'fal', 'model' => $voice['model'], 'prompt' => $text,
            'params' => ['adapter' => $cfg['adapter'], 'voice' => $voice, 'characters' => mb_strlen($text), 'shot_id' => $track->shot_id, 'character' => $track->character_name],
            'reference_asset_ids' => [], 'estimated_cost' => GenerationService::estimate($cfg, mb_strlen($text)), 'status' => 'queued',
        ]);
        RunAiGeneration::dispatch($gen->id);
        Activity::log($track->project, 'ai.started', "Voice requested for {$track->character_name} in {$track->shot->code()} ({$voice['voice_id']})");

        return $gen;
    }

    public function input(AiGeneration $gen): array
    {
        $v = $gen->params['voice'];

        return match ($gen->params['adapter']) {
            'elevenlabs' => ['text' => $gen->prompt, 'voice' => $v['voice_id'], 'speed' => $v['speed'] ?? 1, 'stability' => 0.5, 'similarity_boost' => 0.75],
            default => ['text' => $gen->prompt, 'output_format' => 'url', 'voice_setting' => array_filter([
                'voice_id' => $v['voice_id'], 'speed' => $v['speed'] ?? 1, 'vol' => 1, 'pitch' => $v['pitch'] ?? 0, 'emotion' => $v['emotion'] ?? null,
            ], fn ($x) => $x !== null)] + (! empty($v['language']) ? ['language_boost' => VoiceStudioGenerator::languageBoost($v['language'])] : []),
        };
    }

    public function storeResults(AiGeneration $gen, array $result): array
    {
        $track = $gen->subject;
        if (! $track instanceof ShotAudioTrack) {
            throw new RuntimeException('The audio track for this generation no longer exists.');
        }
        $url = $result['audio']['url'] ?? null;
        if (! $url) {
            throw new RuntimeException('fal.ai returned no audio.');
        }
        $ext = strtolower(pathinfo(parse_url($url, PHP_URL_PATH) ?: '', PATHINFO_EXTENSION)) ?: 'mp3';
        $tmp = tempnam(sys_get_temp_dir(), 'fala');
        file_put_contents($tmp, $this->fal->download($url));
        try {
            $asset = $this->gen->storeTrackAudio($track, new UploadedFile($tmp, 'voice-'.$track->character_name."-g{$gen->id}.".(in_array($ext, ['mp3', 'wav', 'ogg', 'flac', 'm4a'], true) ? $ext : 'mp3'), null, null, true),
                $gen->user ?? $track->project->user, "AI voice ({$gen->params['voice']['voice_id']}, job #{$gen->id})", $gen);
        } finally {
            @unlink($tmp);
        }

        return [$asset->id];
    }
}
