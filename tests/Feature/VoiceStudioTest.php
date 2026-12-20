<?php

namespace Tests\Feature;

use App\Jobs\RunAiGeneration;
use App\Livewire\Voice\Studio;
use App\Models\AiGeneration;
use App\Models\LibraryPreset;
use App\Models\Project;
use App\Models\User;
use App\Models\VoiceProfile;
use App\Services\Ai\VoiceGenerator;
use App\Services\Ai\VoiceStudioGenerator;
use App\Services\Generation\GenerationService;
use App\Services\Voice\VoiceStudio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/**
 * V1.40.1 I12 Character Voice Studio. No test reaches a provider: FAL_KEY is empty under phpunit, and the
 * tests that enable a fake key also fake the queue and the HTTP client. Provider results are MOCKED here.
 */
class VoiceStudioTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Http::preventStrayRequests();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
        $this->project = $this->user->projects()->create(['title' => 'Voices', 'type' => 'short_film', 'duration_minutes' => 5, 'aspect_ratio' => '16:9']);
    }

    private function wav(float $seconds, int $rate = 24000): UploadedFile
    {
        $pcm = '';
        for ($i = 0; $i < (int) ($seconds * $rate); $i++) {
            $pcm .= pack('v', (int) (sin($i / 8) * 8000) & 0xFFFF);
        }
        $path = tempnam(sys_get_temp_dir(), 'vw');
        file_put_contents($path, VoiceStudio::wav($pcm, $rate, 1, 16));

        return new UploadedFile($path, 'take.wav', 'audio/wav', null, true);
    }

    private const GOOD = ['duration' => 12, 'peak' => 0.7, 'clip_pct' => 0, 'rms_db' => -20, 'noise_db' => -62, 'silence_pct' => 10, 'sample_rate' => 48000, 'channels' => 1];

    /** Steps 01–07 through the real component and service. */
    private function readyProfile(): VoiceProfile
    {
        $c = $this->project->characters()->create(['name' => 'President']);
        $lw = Livewire::test(Studio::class, ['project' => $this->project])
            ->set('identity.name', 'President')->set('identity.character_id', (string) $c->id)->call('saveIdentity');
        $p = VoiceProfile::firstOrFail();
        $lw->set('auth.speaker_name', 'A. Speaker')->set('auth.consent_statement', 'I authorize this AI voice for this project only.')->set('auth.confirm', true)
            ->call('saveAuthorization')->call('chooseMethod', 'instant', 'fal-ai/minimax/voice-clone');
        $s = app(VoiceStudio::class)->addSample($p->fresh(), $this->wav(12), $this->wav(12), ['name' => 'Take 1', 'source' => 'upload', 'metrics' => self::GOOD], $this->user);
        $this->assertSame('needs_improvement', $s->status); // single speaker not yet confirmed by ear
        $lw->call('setCheck', $s->id, 'confirmed', true);
        $this->assertSame('ready', $s->fresh()->status);

        return $p->fresh();
    }

    public function test_preparation_reaches_ready_for_training_for_free(): void
    {
        $p = $this->readyProfile();
        $cov = app(VoiceStudio::class)->coverage($p);
        $this->assertSame('Ready for Training', $cov['state']);
        $this->assertSame(10.0, $cov['min_seconds']);                          // from the provider entry, not hardcoded
        $this->assertSame(0, AiGeneration::count());                            // preparation is free
        $this->assertSame(2, $this->project->assets()->where('context', 'voice_training')->count()); // original + processed kept separately
    }

    public function test_quality_classification_explains_issues(): void
    {
        $p = VoiceProfile::create(['user_id' => $this->user->id, 'project_id' => $this->project->id, 'name' => 'X']);
        $vs = app(VoiceStudio::class);
        $clip = $vs->addSample($p, $this->wav(3), null, ['metrics' => ['clip_pct' => 8] + self::GOOD], $this->user);
        $this->assertSame('rejected', $clip->status);
        $this->assertStringContainsString('clipping', $clip->issues[0]['issue']);
        $noisy = $vs->addSample($p, $this->wav(3), null, ['metrics' => ['noise_db' => -40] + self::GOOD], $this->user);
        $this->assertSame('needs_improvement', $noisy->status);
        $this->expectException(RuntimeException::class);
        $vs->addSample($p, UploadedFile::fake()->create('notes.txt', 1, 'text/plain'), null, [], $this->user);
    }

    public function test_coverage_blocks_without_authorization_and_enough_audio(): void
    {
        $p = VoiceProfile::create(['user_id' => $this->user->id, 'project_id' => $this->project->id, 'name' => 'X', 'provider_model' => 'fal-ai/minimax/voice-clone']);
        $cov = app(VoiceStudio::class)->coverage($p);
        $this->assertSame('Not Ready', $cov['state']);
        $this->assertNotEmpty(array_filter($cov['missing'], fn ($m) => str_contains($m, 'authorization')));
    }

    public function test_training_pack_joins_prepared_recordings_with_a_limit(): void
    {
        $p = $this->readyProfile();
        $s2 = app(VoiceStudio::class)->addSample($p, $this->wav(6), $this->wav(6), ['metrics' => self::GOOD], $this->user);
        $s2->update(['checks' => ['confirmed' => true]]);
        app(VoiceStudio::class)->classify($s2);
        [$fmt, $pcm] = VoiceStudio::parseWav(app(VoiceStudio::class)->pack($p));
        $this->assertSame(24000, $fmt['rate']);
        $this->assertEqualsWithDelta(18 * 24000 * 2, strlen($pcm), 4);
        [, $short] = VoiceStudio::parseWav(app(VoiceStudio::class)->pack($p, 5));
        $this->assertSame(5 * 24000 * 2, strlen($short));
    }

    public function test_clone_refuses_without_fal_key_and_charges_nothing(): void
    {
        $p = $this->readyProfile();
        Livewire::test(Studio::class, ['project' => $this->project, 'profile' => $p])->call('confirmClone')->assertSee('must connect the AI service')->assertDontSee('FAL_KEY');
        $this->assertSame(0, AiGeneration::count());
    }

    public function test_confirmed_clone_is_queued_once_with_duplicate_charge_protection(): void
    {
        config(['cgstudio.ai.fal.key' => 'test-not-real', 'cgstudio.ai.enabled' => true]);
        Queue::fake(); // nothing is submitted to a provider
        $p = $this->readyProfile();
        $g = app(VoiceStudioGenerator::class);
        $gen = $g->startClone($p, $this->user);
        $this->assertSame('voice_clone', $gen->purpose);
        $this->assertEqualsWithDelta(1.5, $gen->estimated_cost, 0.05);
        $this->assertSame('queued', $p->fresh()->status);
        Queue::assertPushed(RunAiGeneration::class, 1);
        $this->expectExceptionMessage('already running');
        $g->startClone($p->fresh()->forceFill(['status' => 'ready']), $this->user);
    }

    public function test_provider_result_is_never_simulated_and_failure_is_reported(): void
    {
        $p = $this->readyProfile();
        $gen = AiGeneration::create(['project_id' => $p->project_id, 'user_id' => $this->user->id, 'subject_type' => VoiceProfile::class, 'subject_id' => $p->id,
            'purpose' => 'voice_clone', 'provider' => 'fal', 'model' => 'fal-ai/minimax/voice-clone', 'prompt' => 'x', 'params' => [], 'status' => 'running']);
        $p->update(['status' => 'cloning', 'ai_generation_id' => $gen->id]);
        try {
            app(VoiceStudioGenerator::class)->storeResults($gen, []); // provider returned nothing
            $this->fail('An empty provider result must not count as success.');
        } catch (RuntimeException) {
        }
        $this->assertNull($p->fresh()->provider_voice_id);
        $gen->update(['status' => 'failed']);
        $p->fresh()->syncStatus();
        $this->assertSame('failed', $p->fresh()->status);
    }

    /** Mocked provider result → test → approve → presets → character → dialogue voice; then revocation. */
    public function test_approved_voice_becomes_reusable_presets_and_character_voice(): void
    {
        $p = $this->readyProfile();
        $gen = AiGeneration::create(['project_id' => $p->project_id, 'user_id' => $this->user->id, 'subject_type' => VoiceProfile::class, 'subject_id' => $p->id,
            'purpose' => 'voice_clone', 'provider' => 'fal', 'model' => 'fal-ai/minimax/voice-clone', 'prompt' => 'x', 'params' => [], 'status' => 'running']);
        app(VoiceStudioGenerator::class)->storeResults($gen, ['custom_voice_id' => 'mock_voice_1']); // MOCK provider response
        $this->assertSame('ready_for_testing', $p->fresh()->status);

        $lw = Livewire::test(Studio::class, ['project' => $this->project, 'profile' => $p->fresh()])->set('assessment.similarity', '4')->call('approve');
        $this->assertSame('approved', $p->fresh()->status);
        $lw->set('presetForm.name', 'President — Original Voice')->call('saveIdentityPreset', false);
        $identity = LibraryPreset::where('field', 'voice|identity')->firstOrFail();
        $this->assertFalse($identity->is_public);
        $this->assertArrayNotHasKey('consent_statement', $identity->meta);
        $this->assertSame(1, AiGeneration::count()); // saving presets never charges or retrains

        VoiceStudio::seedPerformancePresets();
        $angry = LibraryPreset::whereNull('user_id')->where('name', 'Angry confrontation')->firstOrFail();
        $combined = app(VoiceStudio::class)->saveCombinedPreset($this->user, $identity, $angry);
        $this->assertSame('President — Angry confrontation', $combined->name);

        $c = $this->project->characters()->firstOrFail();
        app(VoiceStudio::class)->associate($c, $identity, $this->user);
        $voice = $c->fresh()->voice;
        $this->assertSame('mock_voice_1', $voice['voice_id']);
        $this->assertSame('fal-ai/minimax/speech-02-hd', $voice['model']);
        app(GenerationService::class)->cleanVoice($voice); // accepted by the existing voice workflow

        // TTS request uses the cloned id, the line's performance and the language
        $shot = $this->project->shots()->create(['scene_number' => '1', 'shot_number' => '1', 'position' => 1, 'duration_seconds' => 5]);
        $track = \App\Models\ShotAudioTrack::create(['project_id' => $this->project->id, 'shot_id' => $shot->id, 'character_id' => $c->id, 'character_name' => 'PRESIDENT', 'text' => 'We begin.']);
        app(VoiceStudio::class)->setTrackPerformance($track->fresh(), $angry->id, $this->user);
        $in = app(VoiceGenerator::class)->input(new AiGeneration(['prompt' => 'We begin.', 'params' => ['adapter' => 'minimax', 'voice' => $track->fresh()->effectiveVoice()]]));
        $this->assertSame('mock_voice_1', $in['voice_setting']['voice_id']);
        $this->assertSame('angry', $in['voice_setting']['emotion']);
        $this->assertSame('English', $in['language_boost']);
        $this->assertSame('mock_voice_1', $c->fresh()->voice['voice_id']); // identity unchanged by performance

        // Revocation blocks new generation
        $p->authorization()->update(['revoked_at' => now()]);
        $this->expectExceptionMessage('revoked');
        app(GenerationService::class)->cleanVoice($voice);
    }

    public function test_cross_project_use_needs_permission(): void
    {
        $p = $this->readyProfile();
        $other = $this->user->projects()->create(['title' => 'Other', 'type' => 'short_film', 'duration_minutes' => 5, 'aspect_ratio' => '16:9']);
        $this->assertStringContainsString('original project', app(VoiceStudio::class)->authorizationProblem($p, 'generate', $other->id));
        $this->assertStringContainsString('shared', app(VoiceStudio::class)->authorizationProblem($p, 'share'));
    }

    public function test_disabling_i12_hides_it_and_keeps_existing_workflow_and_data(): void
    {
        $this->readyProfile();
        config(['cgstudio.voice_studio.enabled' => false]);
        $this->get(route('voice.studio', $this->project))->assertNotFound();
        $this->get(route('generation.voices', $this->project))->assertOk()->assertDontSee('Character voice preset');
        $this->assertSame(1, VoiceProfile::count()); // nothing deleted
    }

    public function test_voice_studio_pages_render(): void
    {
        $p = $this->readyProfile();
        foreach (range(1, 12) as $step) {
            $this->get(route('voice.studio', [$this->project, $p, 'step' => $step]))->assertOk();
        }
        $this->get(route('presets.index', ['category' => 'character_voice']))->assertOk()->assertSee('Character voice presets');
    }

    public function test_i11_speaker_swap_keeps_voice_identity(): void
    {
        $shot = $this->project->shots()->create(['scene_number' => '1', 'shot_number' => '1', 'position' => 1, 'duration_seconds' => 6]);
        $voice = fn ($id) => ['model' => 'fal-ai/minimax/speech-02-hd', 'voice_id' => $id, 'speed' => 1, 'pitch' => 0, 'emotion' => null];
        $a = $this->project->characters()->create(['name' => 'Ana', 'voice' => $voice('Wise_Woman')]);
        $b = $this->project->characters()->create(['name' => 'Ben', 'voice' => $voice('Casual_Guy')]);
        foreach ([$a, $b] as $c) {
            \App\Models\ShotAudioTrack::create(['project_id' => $this->project->id, 'shot_id' => $shot->id, 'character_id' => $c->id, 'character_name' => strtoupper($c->name), 'text' => 'Hello there.']);
        }
        $lw = Livewire::test(\App\Livewire\Dialogue\Studio::class, ['project' => $this->project, 'shot' => $shot])->call('move', 'c'.$a->id, 1);
        $this->assertSame(['c'.$b->id, 'c'.$a->id], $lw->get('order'));
        $this->assertSame('Wise_Woman', $a->fresh()->voice['voice_id']);
        $this->assertSame('Casual_Guy', $b->fresh()->voice['voice_id']);
        $this->assertSame('Wise_Woman', \App\Models\ShotAudioTrack::where('character_id', $a->id)->first()->effectiveVoice()['voice_id']);
    }
}
