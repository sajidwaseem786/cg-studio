<?php

namespace Tests\Feature;

use App\Jobs\RunAiGeneration;
use App\Livewire\Quick\Character;
use App\Livewire\Quick\Environment;
use App\Livewire\Quick\Image;
use App\Livewire\Quick\Library;
use App\Livewire\Quick\Performance;
use App\Livewire\Quick\Sound;
use App\Models\AiGeneration;
use App\Models\Project;
use App\Models\QuickCreation;
use App\Models\User;
use App\Services\Ai\QuickGenerator;
use App\Services\Quick\QuickStudio;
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
 * Quick Creation (routes 02–08 + My creations). No test reaches a provider: FAL_KEY is empty under phpunit;
 * tests that set a fake key also fake the queue and the HTTP client. Provider results are MOCKED.
 */
class QuickCreationTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Http::preventStrayRequests();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    private function png(string $name = 'ref.png'): UploadedFile
    {
        $img = imagecreatetruecolor(64, 36);
        imagefill($img, 0, 0, imagecolorallocate($img, 30, 80, 120));
        $path = tempnam(sys_get_temp_dir(), 'qc').'.png';
        imagepng($img, $path);

        return new UploadedFile($path, $name, 'image/png', null, true);
    }

    private function image(): QuickCreation
    {
        return app(QuickStudio::class)->upload($this->user, $this->png(), 'image');
    }

    private function fakeKey(): void
    {
        config(['cgstudio.ai.fal.key' => 'test-not-real', 'cgstudio.ai.enabled' => true]);
        Queue::fake();
    }

    public function test_pages_load_and_are_hidden_when_switched_off(): void
    {
        foreach (['quick.index', 'quick.image', 'quick.video', 'quick.character', 'quick.environment', 'quick.performance', 'quick.sound', 'quick.library'] as $r) {
            $this->get(route($r))->assertOk()->assertSee('QUICK CREATION');
        }
        $this->get(route('quick.index'))->assertSee('copy or import into a project')->assertSee('Image Creation');
        config(['cgstudio.quick.enabled' => false]);
        $this->get(route('quick.image'))->assertNotFound();
    }

    public function test_quick_workspace_is_not_a_project(): void
    {
        $film = $this->user->projects()->create(['title' => 'Harbour', 'type' => 'short_film', 'duration_minutes' => 8]);
        $this->image();
        $quick = Project::where('user_id', $this->user->id)->where('kind', 'quick')->sole();
        $this->assertSame([$film->id], $this->user->projects()->pluck('id')->all());
        $this->get(route('projects.index'))->assertSee('Harbour')->assertDontSee('Quick Creation · ');
        $this->assertGreaterThan(0, $this->user->storageUsedBytes()); // quick media count toward storage
        $this->assertSame($quick->id, Project::quickFor($this->user)->id); // one workspace per user
    }

    public function test_references_must_be_the_users_own_creations(): void
    {
        $other = User::factory()->create();
        $foreign = app(QuickStudio::class)->upload($other, $this->png(), 'image');
        Livewire::test(Image::class)->call('toggleRef', $foreign->asset_id)->assertSet('refs', [])->assertSet('notice', 'Choose one of your own creations.');
        $mine = $this->image();
        Livewire::test(Image::class)->call('toggleRef', $mine->asset_id)->assertSet('refs', [$mine->asset_id]);
        $this->assertContains($this->get(route('assets.file', $foreign->asset->currentVersion))->status(), [403, 404]); // other users' files are never served
    }

    public function test_paid_tools_refuse_without_fal_key_and_charge_nothing(): void
    {
        $img = $this->image();
        Livewire::test(Image::class)->set('prompt', 'A harbour at dusk')->call('openQuote')->assertSet('quoting', true)->call('confirm')
            ->assertSet('quoting', false)->assertSee('must connect the AI service')->assertDontSee('FAL_KEY');
        Livewire::test(Sound::class)->call('openQuote')->call('confirm')->assertSee('must connect the AI service')->assertDontSee('FAL_KEY');
        $this->assertSame(0, AiGeneration::count());
        $this->assertSame(1, QuickCreation::count()); // only the free upload
        $this->assertSame('uploaded', $img->fresh()->status);
    }

    public function test_image_generation_is_quoted_queued_once_and_stored_as_pending(): void
    {
        $this->fakeKey();
        $ref = $this->image();
        Livewire::test(Image::class)->set('prompt', 'A lighthouse keeper on the pier')->call('toggleRef', $ref->asset_id)
            ->set('model', 'fal-ai/flux-2-pro/edit')->set('aspect', '2.39:1')->call('openQuote')->assertSee('Review image creation')->call('confirm');
        $gen = AiGeneration::where('purpose', 'quick_image')->sole();
        Queue::assertPushed(RunAiGeneration::class, 1);
        $this->assertEqualsWithDelta(0.045, (float) $gen->estimated_cost, 0.0001); // $0.03 + $0.015 per reference
        $this->assertSame(['width' => 1536, 'height' => 640], $gen->params['image_size']);
        $qc = QuickCreation::where('kind', 'image')->where('status', 'generating')->sole();

        Http::fake(['https://v3.fal.media/*' => Http::response(file_get_contents($this->png()->getRealPath()), 200, ['Content-Type' => 'image/png'])]);
        app(QuickGenerator::class)->storeResults($gen, ['images' => [['url' => 'https://v3.fal.media/files/mock.png', 'content_type' => 'image/png']]]); // MOCK
        $qc->refresh();
        $this->assertSame('pending', $qc->status); // never approved automatically
        $this->assertSame('image', $qc->asset->type);

        Livewire::test(Library::class)->call('review', $qc->id, 'approved');
        $this->assertSame('approved', $qc->fresh()->status);
        $this->assertSame('approved', $qc->asset->fresh()->status);
    }

    public function test_empty_provider_result_is_never_a_success(): void
    {
        $this->fakeKey();
        Livewire::test(Sound::class)->call('openQuote')->call('confirm');
        $gen = AiGeneration::where('purpose', 'quick_audio')->sole();
        try {
            app(QuickGenerator::class)->storeResults($gen, []);
            $this->fail('Empty result must throw.');
        } catch (RuntimeException) {
        }
        $gen->update(['status' => 'failed']);
        $qc = QuickCreation::where('kind', 'audio')->sole();
        $this->assertSame('failed', $qc->syncStatus()->status);
        $this->assertNull($qc->asset_id);
    }

    public function test_sound_models_quotes_and_requests(): void
    {
        $this->assertEqualsWithDelta(0.04, QuickGenerator::audioQuote('fal-ai/elevenlabs/sound-effects/v2', 20), 0.0001);
        $this->assertEqualsWithDelta(0.20, QuickGenerator::audioQuote('fal-ai/stable-audio-25/text-to-audio', 30), 0.0001);
        $this->assertEqualsWithDelta(0.60, QuickGenerator::audioQuote('fal-ai/elevenlabs/music', 30), 0.0001);

        // Category drives the model list; duration and output stay within what the model supports.
        Livewire::test(Sound::class)->call('pickPreset', 'Score cue')->assertSet('category', 'music')
            ->assertSet('model', 'fal-ai/stable-audio-25/text-to-audio')->assertSet('format', 'wav')
            ->set('model', 'fal-ai/elevenlabs/music')->assertSet('format', 'mp3');

        $this->fakeKey();
        $qc = app(QuickGenerator::class)->startAudio($this->user, ['model' => 'fal-ai/elevenlabs/sound-effects/v2', 'category' => 'ambience', 'description' => 'Rain on a tin roof', 'seconds' => 12, 'format' => 'wav']);
        $gen = $qc->generation;
        $in = app(QuickGenerator::class)->input($gen);
        $this->assertSame(['text' => 'Rain on a tin roof', 'duration_seconds' => 12.0, 'prompt_influence' => 0.3, 'loop' => true, 'output_format' => 'pcm_44100'], $in);
        $this->expectException(RuntimeException::class);
        app(QuickGenerator::class)->startAudio($this->user, ['model' => 'fal-ai/elevenlabs/sound-effects/v2', 'category' => 'sfx', 'description' => 'x', 'seconds' => 25]); // > 22 s
    }

    public function test_raw_pcm_audio_is_saved_as_wav(): void
    {
        [$bytes, $ext] = QuickGenerator::audioFile(str_repeat("\x00\x01", 4410), 'https://v3.fal.media/x', ['adapter' => 'eleven_sfx', 'format' => 'wav']);
        $this->assertSame('wav', $ext);
        $this->assertSame('RIFF', substr($bytes, 0, 4));
        $this->assertSame(44100, VoiceStudio::parseWav($bytes)[0]['rate']);
        $this->assertSame('mp3', QuickGenerator::audioFile("ID3\x04rest", 'https://x/a', [])[1]);
    }

    public function test_character_versions_are_never_overwritten_and_approval_archives(): void
    {
        $ref = $this->image();
        $lw = Livewire::test(Character::class)->set('name', 'Maya')->set('wardrobe', 'Blue coat')->call('pickRef', $ref->asset_id)->call('save');
        $qc = QuickCreation::where('kind', 'character')->sole();
        $this->assertSame('pending', $qc->versions()[0]['status']);
        $lw->call('approve');
        $lw->set('wardrobe', 'Red coat')->call('save');
        $v = $qc->fresh()->versions();
        $this->assertCount(2, $v);
        $this->assertSame(['approved', 'pending'], array_column($v, 'status'));
        $this->assertSame('Blue coat', $v[0]['fields']['wardrobe']);
        $lw->call('approve');
        $this->assertSame(['archived', 'approved'], array_column($qc->fresh()->versions(), 'status'));
        $this->assertSame($ref->asset_id, $qc->fresh()->versions()[0]['refs']['portrait']);
    }

    public function test_environment_approval_saves_a_new_approved_version(): void
    {
        Livewire::test(Environment::class)->call('approveLocation')->assertSet('notice', 'Enter the location.');
        $lw = Livewire::test(Environment::class)->set('location', 'Harbour district')->set('atmosphere', 'Night')->set('note', 'Wet pavement')->call('approveLocation');
        $lw->set('atmosphere', 'Day')->call('approveLocation');
        $v = QuickCreation::where('kind', 'environment')->sole()->versions();
        $this->assertSame(['archived', 'approved'], array_column($v, 'status'));
        $this->assertSame('Night', $v[0]['fields']['atmosphere']);
    }

    public function test_performance_needs_consent_30_second_limit_and_target(): void
    {
        Livewire::test(Performance::class)->call('loadReference')->assertSet('notice', 'Load a video up to 30 seconds and confirm consent.');
        $video = UploadedFile::fake()->create('take.mp4', 200, 'video/mp4');
        Livewire::test(Performance::class)->set('consent', true)->set('upload', $video)->set('clientSeconds', 31.5)->call('loadReference')
            ->assertSee('limited to 30 seconds');
        $this->assertSame(0, QuickCreation::count());

        $this->fakeKey();
        $src = QuickCreation::create(['user_id' => $this->user->id, 'project_id' => Project::quickFor($this->user)->id, 'kind' => 'performance', 'title' => 'Walk',
            'status' => 'uploaded', 'asset_id' => $this->image()->asset_id, 'data' => ['seconds' => 20, 'consent' => true]]);
        try {
            app(QuickGenerator::class)->startPerformance($this->user, $src, ['model' => 'minimax/h3-max/recast', 'target' => $this->image()->asset_id]);
            $this->fail('Recast accepts 5–15 s only.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('5–15 s', $e->getMessage());
        }
        $src->update(['data' => ['seconds' => 10, 'consent' => true]]);
        $qc = app(QuickGenerator::class)->startPerformance($this->user, $src, ['model' => 'minimax/h3-max/recast', 'target' => $this->image()->asset_id, 'resolution' => '768P']);
        $this->assertSame('quick_performance', $qc->generation->purpose);
        $this->assertGreaterThan(0.85, (float) $qc->generation->estimated_cost); // 10 s × $0.085 + token fee
    }

    public function test_video_requires_start_frame_and_veo_needs_end_frame(): void
    {
        $this->fakeKey();
        $g = app(QuickGenerator::class);
        try {
            $g->startVideo($this->user, ['model' => 'fal-ai/kling-video/v2.5-turbo/pro/image-to-video', 'duration' => 5]);
            $this->fail('Start frame required.');
        } catch (RuntimeException $e) {
            $this->assertSame('Choose a start frame.', $e->getMessage());
        }
        $start = $this->image();
        try {
            $g->startVideo($this->user, ['model' => 'fal-ai/veo3.1/fast/first-last-frame-to-video', 'start' => $start->asset_id, 'duration' => 4]);
            $this->fail('Veo needs both frames.');
        } catch (RuntimeException) {
        }
        $qc = $g->startVideo($this->user, ['model' => 'fal-ai/kling-video/v2.5-turbo/pro/image-to-video', 'start' => $start->asset_id, 'duration' => 10, 'motion' => 'Pan right', 'prompt' => 'She turns']);
        $this->assertEqualsWithDelta(0.70, (float) $qc->generation->estimated_cost, 0.0001);
        $this->assertStringContainsString('pans smoothly to the right', $qc->generation->prompt);
        $this->assertNull($qc->generation->params['end_version_id']);
    }
}
