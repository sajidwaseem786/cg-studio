<?php

namespace Tests\Feature;

use App\Livewire\Generation\Index;
use App\Livewire\Generation\Jobs;
use App\Livewire\Generation\Voices;
use App\Livewire\Generation\Workspace;
use App\Livewire\Screenplay\Index as ScreenplayIndex;
use App\Livewire\Screenplay\Workspace as ScreenplayWorkspace;
use App\Livewire\Shots\Bridges;
use App\Services\Ai\FalClient;
use App\Models\AiGeneration;
use App\Models\Character;
use App\Models\PerformanceCapture;
use App\Models\Project;
use App\Models\ScreenplayAnalysis;
use App\Models\Shot;
use App\Models\User;
use App\Services\AssetService;
use App\Services\Characters\CharacterService;
use App\Services\Generation\GenerationService;
use App\Services\Shots\ShotService;
use App\Services\Storyboards\StoryboardService;
use App\Support\MediaDuration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class GenerationStudioTest extends TestCase
{
    use RefreshDatabase;

    private const KLING = 'fal-ai/kling-video/v2.5-turbo/pro/image-to-video';

    private const KLING_O3 = 'fal-ai/kling-video/o3/standard/image-to-video';

    private const MINIMAX = 'fal-ai/minimax/speech-02-hd';

    private const RECAST = 'minimax/h3-max/recast';

    private User $user;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
        $this->project = $this->user->projects()->create(['title' => 'Harbour', 'type' => 'short_film', 'duration_minutes' => 8, 'aspect_ratio' => '16:9']);
        $path = tempnam(sys_get_temp_dir(), 'sp');
        file_put_contents($path, "EXT. HARBOUR - DUSK\n\nMAYA (30s) holds a folded LETTER.\n\nMAYA\nNothing here has changed.\n\nELI\nExcept us.\n\nINT. CAFE - NIGHT\n\nMaya waits by the window.\n");
        $sp = app(AssetService::class)->createFromUpload($this->project, $this->project->folders()->where('code', 'SCR')->first(), new UploadedFile($path, 'Harbour.fountain', null, null, true), $this->user);
        Livewire::test(ScreenplayIndex::class, ['project' => $this->project])->call('configure', $sp->id)->call('startAnalysis');
        Livewire::test(ScreenplayWorkspace::class, ['project' => $this->project, 'analysis' => ScreenplayAnalysis::latest('id')->first()])->call('approve');
    }

    /* ------------------------------------------------------------ helpers */

    /** A shot with approved start + end frames; approved unless $approve is false. */
    private function shot(bool $approve = true): Shot
    {
        $sb = app(StoryboardService::class);
        $board = $sb->createFromBreakdown($this->project, 'Sequence 01', ['1']);
        foreach ($board->panels()->get() as $p) {
            $sb->quickSketch($p, $this->user);
            $sb->setStatus($p->fresh(), 'approved');
        }
        $sb->approveBoard($board->fresh(), $this->user);
        $svc = app(ShotService::class);
        $svc->importFromStoryboards($this->project);
        $shot = $this->project->shots()->orderBy('position')->first();
        $shot->update(['characters' => ['MAYA', 'ELI'], 'dialogue' => "MAYA: Nothing here has changed.\nELI (quietly): Except us."]);
        foreach (['start', 'end'] as $w) {
            $svc->setFrame($shot->fresh(), $w, UploadedFile::fake()->image("{$w}.png", 320, 180), $this->user, 'test');
            $svc->setFrameStatus($shot->fresh(), $w, 'approved');
        }
        if ($approve) {
            $svc->setStatus($shot->fresh(), 'approved');
        }

        return $shot->fresh();
    }

    /** Minimal MP4 (ftyp + moov/mvhd) with the given duration — enough for MediaDuration and MIME sniffing. */
    private function mp4Bytes(float $seconds): string
    {
        $mvhd = pack('N', 0).pack('N', 0).pack('N', 0).pack('N', 1000).pack('N', (int) round($seconds * 1000)).str_repeat("\0", 80);
        $mvhd = pack('N', 8 + strlen($mvhd)).'mvhd'.$mvhd;
        $moov = pack('N', 8 + strlen($mvhd)).'moov'.$mvhd;
        $ftyp = pack('N', 20).'ftypisom'.pack('N', 0x200).'isom';

        return $ftyp.$moov;
    }

    private function mp4(float $seconds, string $name = 'take.mp4'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $this->mp4Bytes($seconds));
    }

    private function wavBytes(float $seconds = 1.0): string
    {
        $rate = 8000;
        $data = str_repeat("\x80", (int) ($rate * $seconds));

        return 'RIFF'.pack('V', 36 + strlen($data)).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, $rate, $rate, 1, 8).'data'.pack('V', strlen($data)).$data;
    }

    private function wav(string $name = 'line.wav'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $this->wavBytes());
    }

    /** Turns AI on with prices for the given models (ids contain dots, so the array is replaced whole). */
    private function enableAi(array $prices, string $media = 'data_uri'): void
    {
        $ai = config('cgstudio.ai');
        $ai['enabled'] = true;
        $ai['fal']['key'] = 'test-key';
        $ai['media_input'] = $media;
        foreach ($prices as [$group, $id, $price]) {
            $ai[$group][$id]['price'] = $price;
        }
        config(['cgstudio.ai' => $ai]);
    }

    private function fakeFal(string $model, string $rid, array $result, string $fileUrl, string $bytes): void
    {
        $base = 'queue.fal.run/'.$model;
        Http::fake([
            $base => Http::response(['request_id' => $rid, 'status_url' => "https://{$base}/requests/{$rid}/status", 'response_url' => "https://{$base}/requests/{$rid}", 'cancel_url' => "https://{$base}/requests/{$rid}/cancel"]),
            "{$base}/requests/{$rid}/status" => Http::response(['status' => 'COMPLETED']),
            "{$base}/requests/{$rid}" => Http::response($result),
            $fileUrl => Http::response($bytes, 200),
        ]);
    }

    /* ------------------------------------------------------------ tests */

    public function test_media_duration_reads_mp4_and_wav(): void
    {
        $p = tempnam(sys_get_temp_dir(), 'm');
        file_put_contents($p, $this->mp4Bytes(31.5));
        $this->assertEquals(31.5, MediaDuration::seconds($p));
        file_put_contents($p, $this->wavBytes(2));
        $this->assertEquals(2.0, MediaDuration::seconds($p));
    }

    public function test_pages_render_and_other_users_are_blocked(): void
    {
        $shot = $this->shot();
        foreach (['generation.index' => [$this->project], 'generation.jobs' => [$this->project], 'generation.voices' => [$this->project]] as $route => $args) {
            $this->get(route($route, $args))->assertOk();
        }
        foreach (['video', 'audio', 'performance', 'takes'] as $tab) {
            $this->get(route('generation.shot', [$this->project, $shot, 'tab' => $tab]))->assertOk()->assertSee($shot->code());
        }
        $this->get(route('generation.index', $this->project))->assertSee('Ready')->assertSee('The platform administrator must connect the AI service')->assertDontSee('fal.ai');

        $this->actingAs(User::factory()->create());
        $this->get(route('generation.index', $this->project))->assertForbidden();
        $this->get(route('generation.jobs', $this->project))->assertForbidden();
        $this->get(route('generation.shot', [$this->project, $shot]))->assertForbidden();
    }

    public function test_video_generation_needs_an_approved_shot_and_keeps_lineage(): void
    {
        $this->enableAi([['video_models', self::KLING, 0.1]]);
        $this->fakeFal('fal-ai/kling-video', 'v1', ['video' => ['url' => 'https://v3b.fal.media/files/x/take.mp4']], 'v3b.fal.media/*', $this->mp4Bytes(5));
        Http::fake(['queue.fal.run/'.self::KLING => Http::response(['request_id' => 'v1', 'status_url' => 'https://queue.fal.run/fal-ai/kling-video/requests/v1/status', 'response_url' => 'https://queue.fal.run/fal-ai/kling-video/requests/v1'])]);

        $draft = $this->shot(false);
        Livewire::test(Workspace::class, ['project' => $this->project, 'shot' => $draft])
            ->set('video.model', self::KLING)->set('video.duration', '5')->call('generateVideo')->assertHasErrors('video');
        $this->assertSame(0, AiGeneration::count());

        app(ShotService::class)->setStatus($draft, 'approved');
        $shot = $draft->fresh();
        Livewire::test(Workspace::class, ['project' => $this->project, 'shot' => $shot])
            ->set('video.model', self::KLING)->set('video.duration', '5')->set('video.notes', 'Slow and calm')->call('generateVideo')->assertHasNoErrors();

        $gen = AiGeneration::where('purpose', 'shot_video')->first();
        $this->assertSame('completed', $gen->status, (string) $gen->error);
        $this->assertEquals(0.5, $gen->estimated_cost);
        $this->assertSame(5, $gen->params['duration']);
        $this->assertNotEmpty($gen->params['camera_path']);
        $this->assertContains($shot->start_frame_asset_id, $gen->reference_asset_ids);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), self::KLING) && str_starts_with($r['image_url'], 'data:image/')
            && str_starts_with($r['tail_image_url'], 'data:image/') && $r['duration'] === '5' && str_contains($r['prompt'], 'Slow and calm'));

        $video = $shot->fresh()->videoAsset;
        $this->assertNotNull($video);
        $this->assertSame('draft', $video->status);
        $this->assertSame(app(ShotService::class)->folder($shot)->id, $video->folder_id);
        $this->assertSame($gen->id, $video->currentVersion->ai_generation_id);
        $this->assertTrue($video->outgoingLinks()->where('linked_asset_id', $shot->start_frame_asset_id)->exists());

        // An uploaded take becomes v2; v1 can be restored; the current take can be approved.
        $lw = Livewire::test(Workspace::class, ['project' => $this->project, 'shot' => $shot->fresh()])->set('takeUpload', $this->mp4(5))->call('uploadTake')->assertHasNoErrors();
        $this->assertSame(2, $video->fresh()->currentVersion->version);
        $v1 = $video->versions()->where('version', 1)->first();
        $lw->call('useTake', $v1->id)->call('reviewTake', 'approved');
        $this->assertSame($v1->id, $video->fresh()->current_version_id);
        $this->assertSame('approved', $video->fresh()->status);
    }

    public function test_failed_jobs_show_the_error_and_can_be_retried_or_cancelled(): void
    {
        $this->enableAi([['video_models', self::KLING, 0.1]]);
        $shot = $this->shot();
        Http::fake(['queue.fal.run/*' => Http::response(['detail' => 'Invalid image'], 422)]);
        Livewire::test(Workspace::class, ['project' => $this->project, 'shot' => $shot])->set('video.model', self::KLING)->set('video.duration', '10')->call('generateVideo');
        $gen = AiGeneration::first();
        $this->assertSame('failed', $gen->status);
        $this->assertNotEmpty($gen->error);
        $this->assertEquals(1.0, $gen->estimated_cost);

        $jobs = Livewire::test(Jobs::class, ['project' => $this->project])->assertSee($gen->display_id)->assertSee($shot->code()); // V1.41 AM-017 Job IDs
        Http::fake(['queue.fal.run/*' => Http::response(['request_id' => 'r2', 'status_url' => 'https://queue.fal.run/x/requests/r2/status', 'response_url' => 'https://queue.fal.run/x/requests/r2'])]);
        \Illuminate\Support\Facades\Queue::fake();
        $jobs->call('retry', $gen->id)->assertHasNoErrors();
        $retry = AiGeneration::latest('id')->first();
        $this->assertSame(2, $retry->attempt);
        $this->assertSame($gen->id, $retry->retry_of_id);
        $this->assertSame('queued', $retry->status);

        $jobs->call('cancel', $retry->id);
        $this->assertSame('cancelled', $retry->fresh()->status);
        $jobs->set('status', 'failed')->assertSee($gen->display_id)->assertDontSee('attempt 2');
    }

    public function test_every_character_gets_an_independent_audio_track(): void
    {
        $shot = $this->shot();
        $cs = app(CharacterService::class);
        $maya = $cs->create($this->project, 'Maya', 'lead');
        $eli = $cs->create($this->project, 'Eli', 'supporting');

        Livewire::test(Voices::class, ['project' => $this->project])
            ->set("voices.{$maya->id}.voice_id", 'Calm_Woman')->set("voices.{$maya->id}.emotion", 'sad')->call('save', $maya->id)->assertHasNoErrors()
            ->set("voices.{$eli->id}.voice_id", 'Not_A_Voice')->call('save', $eli->id)->assertHasErrors("voice_{$eli->id}");
        $this->assertSame('Calm_Woman', $maya->fresh()->voice['voice_id']);
        $this->assertNull($eli->fresh()->voice);

        $lw = Livewire::test(Workspace::class, ['project' => $this->project, 'shot' => $shot, 'tab' => 'audio'])->call('syncTracks');
        $tracks = $shot->audioTracks()->get()->keyBy('character_name');
        $this->assertSame(['MAYA', 'ELI'], $tracks->keys()->all());
        $this->assertSame('Nothing here has changed.', $tracks['MAYA']->text);
        $this->assertSame('Except us.', $tracks['ELI']->text);
        $this->assertSame($maya->id, $tracks['MAYA']->character_id);
        $lw->call('syncTracks');
        $this->assertSame(2, $shot->audioTracks()->count()); // no duplicates

        // Eli overrides with his own voice and timing; Maya keeps her default.
        $eliId = $tracks['ELI']->id;
        $lw->set("tracks.{$eliId}.override", true)->set("tracks.{$eliId}.voice.model", self::MINIMAX)->set("tracks.{$eliId}.voice.voice_id", 'Deep_Voice_Man')
            ->set("tracks.{$eliId}.offset_seconds", 2.5)->set("tracks.{$eliId}.volume", 80)->call('saveTrack', $eliId)->assertHasNoErrors();
        $eliTrack = $tracks['ELI']->fresh();
        $this->assertSame('Deep_Voice_Man', $eliTrack->effectiveVoice()['voice_id']);
        $this->assertSame('Calm_Woman', $tracks['MAYA']->fresh()->effectiveVoice()['voice_id']);
        $this->assertEquals(2.5, $eliTrack->offset_seconds);

        // AI off: voice generation is refused, recorded audio still works.
        $lw->call('generateVoice', $tracks['MAYA']->id)->assertHasErrors("track_{$tracks['MAYA']->id}");
        $lw->set("trackFiles.{$eliId}", $this->wav())->call('uploadTrack', $eliId)->assertHasNoErrors();
        $audio = $eliTrack->fresh()->asset;
        $this->assertSame('audio', $audio->type);
        $this->assertSame('Dialogue', $audio->folder->name);
        $this->assertNull($tracks['MAYA']->fresh()->asset_id);

        // AI on: MiniMax gets Maya's own voice settings; the result lands on her track only.
        $this->enableAi([['voice_models', self::MINIMAX, 0.1]]);
        $this->fakeFal('fal-ai/minimax', 'a1', ['audio' => ['url' => 'https://v3b.fal.media/files/x/voice.wav']], 'v3b.fal.media/*', $this->wavBytes());
        Http::fake(['queue.fal.run/'.self::MINIMAX => Http::response(['request_id' => 'a1', 'status_url' => 'https://queue.fal.run/fal-ai/minimax/requests/a1/status', 'response_url' => 'https://queue.fal.run/fal-ai/minimax/requests/a1'])]);
        $lw->call('generateVoice', $tracks['MAYA']->id)->assertHasNoErrors();
        $gen = AiGeneration::where('purpose', 'voice_line')->first();
        $this->assertSame('completed', $gen->status, (string) $gen->error);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), self::MINIMAX) && $r['text'] === 'Nothing here has changed.'
            && $r['voice_setting']['voice_id'] === 'Calm_Woman' && $r['voice_setting']['emotion'] === 'sad');
        $mayaAudio = $tracks['MAYA']->fresh()->asset;
        $this->assertNotNull($mayaAudio);
        $this->assertNotSame($audio->id, $mayaAudio->id);
        $this->assertSame($gen->id, $mayaAudio->currentVersion->ai_generation_id);
    }

    public function test_performance_capture_is_limited_to_30_seconds_in_one_piece(): void
    {
        $shot = $this->shot();
        $lw = Livewire::test(Workspace::class, ['project' => $this->project, 'shot' => $shot, 'tab' => 'performance']);

        $lw->set('perfUpload', $this->mp4(12, 'perf.mp4'))->call('uploadPerformance')->assertHasErrors('perfUpload'); // no consent
        $lw->set('perf.consent', true)->set('perfUpload', $this->mp4(31.5, 'long.mp4'))->call('uploadPerformance')->assertHasErrors('perfUpload');
        $this->assertSame(0, PerformanceCapture::count());

        $lw->set('perf.consent', true)->set('perfUpload', $this->mp4(12, 'perf.mp4'))->call('uploadPerformance')->assertHasNoErrors();
        $capture = PerformanceCapture::first();
        $this->assertEquals(12, $capture->duration_seconds);
        $this->assertSame('file', $capture->duration_source);
        $this->assertSame($shot->start_frame_asset_id, $capture->identity_asset_id);
        $this->assertSame($shot->calibration, $capture->calibration);
        $this->assertTrue($capture->consent);
        $this->assertSame('video', $capture->source->type);

        // 12 s is fine for capture (≤ 30 s) and for H3 Max Recast (5–15 s); priced per resolution + input tokens.
        $this->enableAi([]);
        $this->fakeFal('minimax/h3-max', 'p1', ['video' => ['url' => 'https://v3b.fal.media/files/x/perf.mp4']], 'v3b.fal.media/*', $this->mp4Bytes(12));
        Http::fake(['queue.fal.run/'.self::RECAST => Http::response(['request_id' => 'p1', 'status_url' => 'https://queue.fal.run/minimax/h3-max/requests/p1/status', 'response_url' => 'https://queue.fal.run/minimax/h3-max/requests/p1'])]);
        $lw->set('perf.model', self::RECAST)->assertSet('perf.resolution', '768P')->call('generatePerformance', $capture->id)->assertHasNoErrors();
        $gen = AiGeneration::where('purpose', 'performance_video')->first();
        $this->assertSame('completed', $gen->status, (string) $gen->error);
        $this->assertEquals(round(12 * 0.085 + (12 * 6750 - 4096) / 1000 * 0.022, 4), $gen->estimated_cost);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), self::RECAST) && str_starts_with($r['video_url'], 'data:video/')
            && str_starts_with($r['reference_image_urls'][0], 'data:image/') && $r['resolution'] === '768P');
        $take = $shot->fresh()->videoAsset;
        $this->assertSame($gen->id, $take->currentVersion->ai_generation_id);
        $this->assertTrue($take->outgoingLinks()->where('linked_asset_id', $capture->source_asset_id)->exists());
        $this->assertNotNull($capture->source->fresh()); // the source recording is kept
    }

    public function test_generation_overview_shows_readiness(): void
    {
        $this->shot(false);
        Livewire::test(Index::class, ['project' => $this->project])->assertSee('0 / ')->assertSee('Shot draft')->assertSee('9 of 9 models have a price');
    }

    public function test_prices_follow_the_fal_model_pages(): void
    {
        $video = GenerationService::models('video_models');
        $this->assertEquals(0.35, GenerationService::estimate($video[self::KLING], 5));
        $this->assertEquals(0.70, GenerationService::estimate($video[self::KLING], 10));
        $this->assertEquals(1.2, GenerationService::estimate($video['fal-ai/veo3.1/fast/first-last-frame-to-video'], 8));
        $this->assertEquals(0.1, GenerationService::estimate(GenerationService::model('voice_models', self::MINIMAX), 1000));
        $this->assertEquals(0.03, GenerationService::imageEstimate('fal-ai/flux-2-pro'));
        $this->assertEquals(0.06, GenerationService::imageEstimate('fal-ai/flux-2-pro/edit', 2));
        // H3 Max Recast: 5 s minimum billing; 10 s at 768p ≈ $2.25 as on the fal.ai page.
        $recast = GenerationService::model('performance_models', self::RECAST);
        $this->assertEqualsWithDelta(2.25, GenerationService::estimate($recast, 10, '768P'), 0.01);
        $this->assertEqualsWithDelta(3.10, GenerationService::estimate($recast, 10, '1080P'), 0.01);
        // Wan is hidden once fal.ai removes it.
        $this->travelTo(now()->setDate(2027, 1, 5));
        $this->assertArrayNotHasKey('fal-ai/wan/v2.2-14b/animate/move', GenerationService::models('performance_models'));
        $this->travelBack();
        // AI switches on by itself when the key is set, and off again with CGSTUDIO_AI_ENABLED=false.
        config(['cgstudio.ai.fal.key' => 'k', 'cgstudio.ai.enabled' => true]);
        $this->assertTrue(FalClient::configured());
        config(['cgstudio.ai.enabled' => false]);
        $this->assertFalse(FalClient::configured());
        $this->assertStringContainsString('switched off by the platform administrator', GenerationService::offMessage());
    }

    public function test_files_are_uploaded_to_fal_storage_and_reused(): void
    {
        $shot = $this->shot();
        $this->enableAi([], 'fal_storage');
        $n = 0;
        Http::fake([
            'rest.fal.ai/storage/upload/initiate*' => function ($req) use (&$n) {
                $n++;

                return Http::response(['upload_url' => "https://upload.fal.test/put/{$n}", 'file_url' => "https://v3.fal.media/files/up/{$n}.png"]);
            },
            'upload.fal.test/*' => Http::response('', 200),
            'queue.fal.run/'.self::KLING_O3 => Http::response(['request_id' => 'o1', 'status_url' => 'https://queue.fal.run/fal-ai/kling-video/requests/o1/status', 'response_url' => 'https://queue.fal.run/fal-ai/kling-video/requests/o1']),
            'queue.fal.run/fal-ai/kling-video/requests/o1/status' => Http::response(['status' => 'COMPLETED']),
            'queue.fal.run/fal-ai/kling-video/requests/o1' => Http::response(['video' => ['url' => 'https://v3b.fal.media/files/x/o.mp4']]),
            'v3b.fal.media/*' => Http::response($this->mp4Bytes(7), 200),
        ]);
        Livewire::test(Workspace::class, ['project' => $this->project, 'shot' => $shot])
            ->set('video.model', self::KLING_O3)->set('video.duration', '7')->call('generateVideo')->assertHasNoErrors();
        $gen = AiGeneration::first();
        $this->assertSame('completed', $gen->status, (string) $gen->error);
        $this->assertEquals(round(7 * 0.14, 4), $gen->estimated_cost);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'storage/upload/initiate') && $r->hasHeader('Authorization', 'Key test-key')
            && str_starts_with($r['file_name'], 'cgstudio-') && $r['content_type'] === 'image/png');
        Http::assertSent(fn ($r) => str_ends_with($r->url(), self::KLING_O3) && $r['image_url'] === 'https://v3.fal.media/files/up/1.png'
            && $r['end_image_url'] === 'https://v3.fal.media/files/up/2.png' && $r['duration'] === '7' && $r['generate_audio'] === false);

        // Same files again → no new upload (fal URLs are reused for a day).
        Livewire::test(Workspace::class, ['project' => $this->project, 'shot' => $shot->fresh()])
            ->set('video.model', self::KLING_O3)->set('video.duration', '5')->call('generateVideo')->assertHasNoErrors();
        $this->assertSame(2, $n);
    }

    public function test_fal_errors_are_readable_and_busy_fal_is_retried(): void
    {
        $shot = $this->shot();
        $this->enableAi([]);
        Http::fake(['queue.fal.run/*' => Http::response(['detail' => 'Service unavailable', 'error_type' => 'runner_unavailable'], 503)]);
        Livewire::test(Workspace::class, ['project' => $this->project, 'shot' => $shot])->set('video.model', self::KLING)->set('video.duration', '5')->call('generateVideo');
        $gen = AiGeneration::first();
        $this->assertSame('failed', $gen->status);
        $this->assertSame(3, $gen->params['submit_tries']); // tried again 3 times before giving up
        $this->assertStringContainsString('temporary problem', $gen->error);
        Http::assertSentCount(4);

        $fal = app(FalClient::class);
        $err = fn ($status, $body) => $fal->error(new \Illuminate\Http\Client\Response(new \GuzzleHttp\Psr7\Response($status, ['Content-Type' => 'application/json'], json_encode($body))), 'Request failed')->getMessage();
        $this->assertStringContainsString('Check FAL_KEY', $err(401, ['detail' => 'Unauthorized']));
        $this->assertStringContainsString('out of credit', $err(403, ['detail' => 'Exhausted balance']));
        $this->assertSame('Request failed: image_url: Field required', $err(422, ['detail' => [['loc' => ['body', 'image_url'], 'msg' => 'Field required', 'type' => 'missing']]]));
        $this->assertStringContainsString('content safety filter', $err(422, ['detail' => [['loc' => ['body', 'prompt'], 'msg' => 'x', 'type' => 'content_policy_violation']]]));
    }

    public function test_performance_model_length_limits_are_checked(): void
    {
        $shot = $this->shot();
        $lw = Livewire::test(Workspace::class, ['project' => $this->project, 'shot' => $shot, 'tab' => 'performance'])
            ->set('perf.consent', true)->set('perfUpload', $this->mp4(20, 'perf.mp4'))->call('uploadPerformance')->assertHasNoErrors();
        $capture = PerformanceCapture::first();
        $this->enableAi([]);
        Http::fake();
        $lw->set('perf.model', self::RECAST)->call('generatePerformance', $capture->id)->assertHasErrors("perf_{$capture->id}");
        $this->assertSame(0, AiGeneration::count()); // 20 s is too long for H3 Max Recast (max 15 s): nothing sent
        Http::assertNothingSent();
    }

    public function test_bridge_shot_video_runs_from_the_last_frame_to_the_next_first_frame(): void
    {
        $this->shot();
        $sb = app(StoryboardService::class);
        $board2 = $sb->createFromBreakdown($this->project, 'Sequence 02', ['2']);
        foreach ($board2->panels()->get() as $p) {
            $sb->quickSketch($p, $this->user);
            $sb->setStatus($p->fresh(), 'approved');
        }
        $sb->approveBoard($board2->fresh(), $this->user);
        $svc = app(ShotService::class);
        $svc->importFromStoryboards($this->project);
        $b = $svc->boundaries($this->project)->first();
        $svc->setFrame($b['out']->fresh(), 'end', UploadedFile::fake()->image('out.png', 320, 180), $this->user, 'test');
        $svc->setFrameStatus($b['out']->fresh(), 'end', 'approved');
        $svc->setFrame($b['in']->fresh(), 'start', UploadedFile::fake()->image('in.png', 320, 180), $this->user, 'test');
        $svc->setFrameStatus($b['in']->fresh(), 'start', 'approved');
        $key = $b['from']->id.'-'.$b['to']->id;

        $lw = Livewire::test(Bridges::class, ['project' => $this->project])
            ->set("forms.{$key}.mode", 'bridge')->set("forms.{$key}.duration_seconds", 3)->set("forms.{$key}.notes", 'Camera drifts from the pier to the café window')
            ->call('save', $key, false)->assertHasNoErrors();
        $lw->call('generateVideo', $key)->assertHasErrors("video_{$key}"); // not approved yet (and AI off)

        $this->enableAi([]);
        $this->fakeFal('fal-ai/kling-video', 'b1', ['video' => ['url' => 'https://v3b.fal.media/files/x/bridge.mp4']], 'v3b.fal.media/*', $this->mp4Bytes(3));
        Http::fake(['queue.fal.run/'.self::KLING_O3 => Http::response(['request_id' => 'b1', 'status_url' => 'https://queue.fal.run/fal-ai/kling-video/requests/b1/status', 'response_url' => 'https://queue.fal.run/fal-ai/kling-video/requests/b1'])]);
        $lw->call('save', $key, true)->assertHasNoErrors()
            ->set("video.{$key}.model", self::KLING_O3)->assertSet("video.{$key}.duration", '3')
            ->call('generateVideo', $key)->assertHasNoErrors();

        $gen = AiGeneration::where('purpose', 'bridge_video')->first();
        $this->assertSame('completed', $gen->status, (string) $gen->error);
        $out = $b['out']->fresh()->endFrame;
        $in = $b['in']->fresh()->startFrame;
        $this->assertSame([$out->id, $in->id], $gen->reference_asset_ids);
        $this->assertSame($out->current_version_id, $gen->params['start_version_id']);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), self::KLING_O3) && $r['duration'] === '3' && str_contains($r['prompt'], 'café window')
            && str_contains($r['prompt'], 'No cuts, no dissolves'));
        $bridge = \App\Models\BridgeShot::first();
        $this->assertNotNull($bridge->video_asset_id);
        $this->assertSame($gen->id, $bridge->videoAsset->currentVersion->ai_generation_id);
        $this->assertTrue($bridge->videoAsset->outgoingLinks()->where('linked_asset_id', $in->id)->exists());
        $lw->assertSee('Bridge video')->assertDontSee('(fal.ai)');
        Livewire::test(Jobs::class, ['project' => $this->project])->assertSee('Bridge · Sequence 01 → Sequence 02');
    }

    public function test_fal_check_command_verifies_the_key_without_generating(): void
    {
        $this->artisan('cgstudio:fal-check')->expectsOutputToContain('FAL_KEY is missing')->assertFailed();

        config(['cgstudio.ai.fal.key' => 'test-key', 'cgstudio.ai.enabled' => true, 'queue.default' => 'database']);
        Http::fake(['api.fal.ai/*' => Http::sequence()->push(['error' => ['type' => 'authorization_error', 'message' => 'Invalid key']], 401)
            ->push(['prices' => [['endpoint_id' => self::KLING, 'unit_price' => 0.07, 'unit' => 'second', 'currency' => 'USD']], 'has_more' => false])]);
        $this->artisan('cgstudio:fal-check')->expectsOutputToContain('did not accept the API key')->assertFailed();
        Http::fake([
            'rest.fal.ai/storage/upload/initiate*' => Http::response(['upload_url' => 'https://upload.fal.test/p', 'file_url' => 'https://v3.fal.media/files/check.png']),
            'upload.fal.test/*' => Http::response('', 200),
        ]);
        $this->artisan('cgstudio:fal-check', ['--upload' => true])
            ->expectsOutputToContain('fal.ai accepted the key')
            ->expectsOutputToContain('Test upload to fal.ai storage worked')
            ->assertFailed(); // other models are "NOT FOUND" in this fake price list
        Http::assertSent(fn ($r) => str_contains($r->url(), 'endpoint_id=') && str_contains(urldecode($r->url()), self::RECAST));
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'queue.fal.run'));

    }
}
