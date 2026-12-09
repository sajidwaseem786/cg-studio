<?php

namespace Tests\Feature;

use App\Livewire\Post\Export;
use App\Livewire\Post\Proxies;
use App\Livewire\Post\ReviewPlayer;
use App\Livewire\Post\ReviewQueue;
use App\Livewire\Post\Titles;
use App\Livewire\Post\Upscale;
use App\Livewire\Post\UpscaleJobs;
use App\Livewire\Screenplay\Index as ScreenplayIndex;
use App\Livewire\Screenplay\Workspace as ScreenplayWorkspace;
use App\Models\AiGeneration;
use App\Models\Project;
use App\Models\ResolveExport;
use App\Models\ScreenplayAnalysis;
use App\Models\Shot;
use App\Models\TitleAnimation;
use App\Models\UpscaleJob;
use App\Models\User;
use App\Services\AssetService;
use App\Services\Generation\GenerationService;
use App\Services\Post\ResolveExporter;
use App\Services\Post\Timeline;
use App\Services\Post\UpscaleService;
use App\Services\Shots\ShotService;
use App\Services\Storyboards\StoryboardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;
use ZipArchive;

class PostProductionTest extends TestCase
{
    use RefreshDatabase;

    private const TOPAZ = 'fal-ai/topaz/upscale/video';

    private const VEO = 'fal-ai/veo3.1/fast';

    private User $user;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
        $this->project = $this->user->projects()->create(['title' => 'Harbour', 'type' => 'short_film', 'duration_minutes' => 8, 'aspect_ratio' => '16:9', 'frame_rate' => 24]);
        $path = tempnam(sys_get_temp_dir(), 'sp');
        file_put_contents($path, "EXT. HARBOUR - DUSK\n\nMAYA holds a LETTER.\n\nMAYA\nNothing here has changed.\n\nINT. CAFE - NIGHT\n\nMaya waits by the window.\n\nEXT. PIER - NIGHT\n\nThe ferry leaves.\n");
        $sp = app(AssetService::class)->createFromUpload($this->project, $this->project->folders()->where('code', 'SCR')->first(), new UploadedFile($path, 'Harbour.fountain', null, null, true), $this->user);
        Livewire::test(ScreenplayIndex::class, ['project' => $this->project])->call('configure', $sp->id)->call('startAnalysis');
        Livewire::test(ScreenplayWorkspace::class, ['project' => $this->project, 'analysis' => ScreenplayAnalysis::latest('id')->first()])->call('approve');

        // Two sequences: scenes 1–2 and scene 3; one shot per scene, each with a take.
        $sb = app(StoryboardService::class);
        foreach ([['Sequence 01', ['1', '2']], ['Sequence 02', ['3']]] as [$name, $scenes]) {
            $board = $sb->createFromBreakdown($this->project, $name, $scenes, false);
            foreach ($scenes as $i => $sc) {
                $board->panels()->create(['project_id' => $this->project->id, 'scene_number' => $sc, 'shot_number' => '1', 'position' => $i + 1,
                    'framing' => 'ws', 'angle' => 'eye', 'movement' => 'static', 'action' => "Scene {$sc} action.", 'duration_seconds' => 4]);
            }
            foreach ($board->panels()->get() as $p) {
                $sb->quickSketch($p, $this->user);
                $sb->setStatus($p->fresh(), 'approved');
            }
            $sb->approveBoard($board->fresh(), $this->user);
        }
        app(ShotService::class)->importFromStoryboards($this->project);
    }

    /* ------------------------------------------------------------ helpers */

    private function mp4Bytes(float $seconds, int $w = 0, int $h = 0): string
    {
        $mvhd = pack('N', 0).pack('N', 0).pack('N', 0).pack('N', 1000).pack('N', (int) round($seconds * 1000)).str_repeat("\0", 80);
        $mvhd = pack('N', 8 + strlen($mvhd)).'mvhd'.$mvhd;
        $trak = '';
        if ($h) { // tkhd v0: 84 bytes of fields, then width / height 16.16
            $tkhd = str_repeat("\0", 76).pack('N', $w << 16).pack('N', $h << 16);
            $tkhd = pack('N', 8 + strlen($tkhd)).'tkhd'.$tkhd;
            $trak = pack('N', 8 + strlen($tkhd)).'trak'.$tkhd;
        }
        $moov = pack('N', 8 + strlen($mvhd) + strlen($trak)).'moov'.$mvhd.$trak;

        return pack('N', 20).'ftypisom'.pack('N', 0x200).'isom'.$moov;
    }

    private function take(Shot $shot, float $secs = 4, bool $approve = true, int $h = 480): void
    {
        $gs = app(GenerationService::class);
        $asset = $gs->storeShotVideo($shot->fresh(), UploadedFile::fake()->createWithContent('t.mp4', $this->mp4Bytes($secs, (int) round($h * 16 / 9), $h)), $this->user, 'test take');
        if ($approve) {
            $gs->review($asset->fresh(), 'approved');
        }
    }

    private function shots()
    {
        return $this->project->shots()->get();
    }

    private function enableAi(): void
    {
        $ai = config('cgstudio.ai');
        $ai['enabled'] = true;
        $ai['fal']['key'] = 'test-key';
        $ai['media_input'] = 'data_uri';
        config(['cgstudio.ai' => $ai]);
    }

    private function fakeFal(string $model, array $statuses = ['COMPLETED'], int $height = 1080): void
    {
        $base = 'queue.fal.run/'.$model;
        Http::fake([
            $base => Http::response(['request_id' => 'r1', 'status_url' => "https://{$base}/requests/r1/status", 'response_url' => "https://{$base}/requests/r1", 'cancel_url' => "https://{$base}/requests/r1/cancel"]),
            "{$base}/requests/r1/status" => Http::sequence(array_map(fn ($s) => is_array($s) ? $s : ['status' => $s], $statuses))->whenEmpty(Http::response(['status' => 'COMPLETED'])),
            "{$base}/requests/r1" => Http::response(['video' => ['url' => 'https://v3.fal.media/files/out.mp4']]),
            'v3.fal.media/*' => Http::response($this->mp4Bytes(4, (int) round($height * 16 / 9), $height), 200),
        ]);
    }

    /* ------------------------------------------------------------ scopes */

    public function test_the_four_scopes_select_the_right_clips(): void
    {
        $t = app(Timeline::class);
        $shots = $this->shots();
        $this->assertCount(3, $shots);
        $this->assertCount(3, $t->entries($this->project, 'movie'));
        $seq1 = $this->project->storyboards()->where('name', 'Sequence 01')->first();
        $this->assertSame(['1', '2'], $t->entries($this->project, 'sequence', ['storyboard_id' => $seq1->id])->map(fn ($e) => (string) $e['model']->scene_number)->all());
        $this->assertCount(1, $t->entries($this->project, 'scene', ['scene' => '3']));
        $first = $shots->first();
        $this->assertCount(1, $t->entries($this->project, 'beat', ['scene' => '1', 'from_shot_id' => $first->id, 'to_shot_id' => $first->id]));
        $this->assertSame('Sequence · Sequence 01', $t->label($this->project, 'sequence', ['storyboard_id' => $seq1->id]));
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $t->validate($this->project, 'beat', ['scene' => '1', 'from_shot_id' => $shots->last()->id]); // shot of another scene
    }

    public function test_upscale_plan_prices_clips_and_lists_skipped_ones(): void
    {
        [$a, $b, $c] = $this->shots()->all();
        $this->take($a, 4, true, 480);    // 480p → 1080p: ×2.25, $0.02/s
        $this->take($b, 5, false);        // take not approved → skipped
        $this->take($c, 6, true, 1080);   // already 1080p → skipped
        $s = app(UpscaleService::class);
        $plan = $s->plan($this->project, 'movie', [], $s->settings($this->project, ['target' => '1080', 'enhancer' => 'Proteus']));
        $this->assertSame(1, $plan['count']);
        $this->assertSame(2, $plan['skipped']);
        $this->assertEquals(2.25, $plan['rows'][0]['factor']);
        $this->assertEqualsWithDelta(0.08, $plan['cost'], 0.0001);
        $this->assertSame('Take not approved yet', $plan['rows'][1]['skip']);
        $this->assertStringContainsString('Already 1080p', $plan['rows'][2]['skip']);

        // 4K is the top Topaz tier ($0.08/s), 60 fps doubles, Gaia 2 is ×2 at half price.
        $k4 = $s->plan($this->project, 'movie', [], $s->settings($this->project, ['target' => '2160', 'enhancer' => 'Proteus', 'fps' => '60']));
        $this->assertEqualsWithDelta(4 * 0.08 * 2 + 6 * 0.08 * 2, $k4['cost'], 0.0001); // 1080p clip can go to 4K too
        $g2 = $s->plan($this->project, 'movie', [], $s->settings($this->project, ['target' => '1080', 'enhancer' => 'Gaia 2']));
        $this->assertEquals(2.0, $g2['rows'][0]['factor']);
        $this->assertEqualsWithDelta(4 * 0.01, $g2['rows'][0]['cost'], 0.0001); // 960p output → 1080 tier $0.02 / 2
    }

    public function test_upscaling_needs_the_fal_key(): void
    {
        $this->take($this->shots()->first());
        Livewire::test(Upscale::class, ['project' => $this->project])->set('scope', 'movie')->call('start')->assertHasErrors('start');
        $this->assertSame(0, UpscaleJob::count());
        Http::assertNothingSent();
    }

    public function test_a_movie_upscale_runs_clip_by_clip_and_saves_masters(): void
    {
        $this->enableAi();
        $this->fakeFal(self::TOPAZ);
        foreach ($this->shots() as $s) {
            $this->take($s);
        }
        Livewire::test(Upscale::class, ['project' => $this->project])->set('scope', 'movie')->assertSee('3 to upscale')->call('start')->assertRedirect();

        $job = UpscaleJob::first();
        $this->assertSame('completed', $job->status);
        $this->assertSame(3, $job->items_done);
        $this->assertSame(100, $job->percent());
        foreach ($this->shots() as $s) {
            $this->assertNotNull($s->master_asset_id);
            $this->assertSame('approved', $s->masterAsset->status);
            $this->assertSame('final', $s->masterAsset->context);
        }
        $gen = AiGeneration::where('purpose', 'upscale')->first();
        Http::assertSent(fn ($r) => str_ends_with($r->url(), self::TOPAZ) && $r['upscale_factor'] == 2.25 && $r['model'] === 'Proteus' && $r['H264_output'] === true && str_starts_with($r['video_url'], 'data:video/mp4'));
        $this->assertStringContainsString('upscale #'.$job->id, $this->shots()->first()->masterAsset->currentVersion->note);
        $this->assertSame('Upscaled masters', $this->shots()->first()->masterAsset->folder->parent->name);

        // Upscale clips are not retried from the general job queue (the upscale job owns them).
        $gen->update(['status' => 'failed']);
        $this->expectException(\RuntimeException::class);
        app(GenerationService::class)->retry($gen->fresh(), $this->user);
    }

    public function test_failed_clips_are_retried_then_reported_and_resume_sends_only_them(): void
    {
        $this->enableAi();
        config(['cgstudio.upscale.item_retries' => 1, 'cgstudio.upscale.concurrency' => 1]);
        [$a, $b] = $this->shots()->all();
        $this->take($a);
        $this->take($b);
        // Clip 1: fails, retried once, fails again → failed. Clip 2: completes.
        $this->fakeFal(self::TOPAZ, [
            ['status' => 'COMPLETED', 'error' => 'GPU out of memory'], ['status' => 'COMPLETED', 'error' => 'GPU out of memory'], 'COMPLETED',
        ]);
        $job = app(UpscaleService::class)->start($this->project, $this->user, 'sequence', ['storyboard_id' => $a->storyboard_id], ['target' => '1080']);
        $job->refresh();
        $this->assertSame('completed_with_errors', $job->status);
        $items = $job->items()->get();
        $this->assertSame('failed', $items[0]->status);
        $this->assertSame(2, $items[0]->attempts);
        $this->assertStringContainsString('GPU out of memory', $items[0]->error);
        $this->assertSame('completed', $items[1]->status);
        $doneVersion = $items[1]->result_version_id;

        // Resume: only the failed clip goes again; the finished clip is kept untouched.
        $this->fakeFal(self::TOPAZ);
        Livewire::test(UpscaleJobs::class, ['project' => $this->project])->call('resume', $job->id)->assertHasNoErrors();
        $job->refresh();
        $this->assertSame('completed', $job->status);
        $this->assertSame($doneVersion, $job->items()->get()[1]->result_version_id);
        $this->assertSame(1, $b->fresh()->masterAsset->versions()->count());
    }

    public function test_paused_jobs_keep_finished_clips_and_the_watchdog_resumes_stuck_jobs(): void
    {
        $this->enableAi();
        foreach ($this->shots() as $s) {
            $this->take($s);
        }
        // fal.ai keeps the request in progress: nothing finishes during the test.
        $this->fakeFal(self::TOPAZ, array_fill(0, 500, 'IN_PROGRESS'));
        config(['cgstudio.ai.fal.max_polls' => 2, 'cgstudio.upscale.concurrency' => 2]);
        $s = app(UpscaleService::class);
        $job = $s->start($this->project, $this->user, 'movie', [], ['target' => '1080']);
        // Sync queue: polling stops after max_polls with a timeout → retried → failed. Items never lost.
        $job->refresh();
        $this->assertTrue($job->isFinished());
        $this->assertSame(3, $job->items_failed + $job->items_done);
        $this->assertStringContainsString('Timed out', $job->items()->first()->error);

        // A job left "running" with an old checkpoint is picked up by the watchdog.
        $job->update(['status' => 'running', 'heartbeat_at' => now()->subHour(), 'finished_at' => null]);
        $job->items()->update(['status' => 'pending', 'attempts' => 0, 'error' => null]);
        Http::swap(new \Illuminate\Http\Client\Factory); // drop the "in progress" fakes
        $this->fakeFal(self::TOPAZ);
        $this->artisan('cgstudio:post-watchdog')->assertSuccessful();
        $this->assertSame('completed', $job->fresh()->status);

        // Pause stops new clips from being sent.
        $job2 = UpscaleJob::create(['project_id' => $this->project->id, 'user_id' => $this->user->id, 'scope' => 'movie', 'scope_label' => 'Whole movie', 'model' => self::TOPAZ,
            'settings' => ['enhancer' => 'Proteus', 'target' => '1080', 'fps' => null], 'status' => 'running', 'items_total' => 1]);
        $job2->items()->create(['project_id' => $this->project->id, 'position' => 1, 'subject_type' => Shot::class, 'subject_id' => $this->shots()->first()->id, 'label' => 'x', 'status' => 'pending',
            'source_version_id' => $this->shots()->first()->videoAsset->approved_version_id, 'upscale_factor' => 2]);
        $s->pause($job2);
        $s->advance($job2->fresh());
        $this->assertSame('pending', $job2->items()->first()->status);
        $this->assertSame('paused', $job2->fresh()->status);
    }

    /* ------------------------------------------------------------ review */

    public function test_review_queue_and_player_record_decisions_and_timecoded_notes(): void
    {
        [$a, $b] = $this->shots()->all();
        $this->take($a, 4, false);
        Livewire::test(ReviewQueue::class, ['project' => $this->project])->assertSee($a->code())->assertDontSee($b->code().'</b>', false)
            ->call('decide', 'shot:'.$a->id, 'approved')->assertHasNoErrors();
        $this->assertSame('approved', $a->fresh()->videoAsset->status);
        $this->assertNotNull(Timeline::approvedTake($a->fresh()));

        Livewire::test(ReviewPlayer::class, ['project' => $this->project, 'shot' => $a])
            ->set('body', 'Goose enters too early')->set('timecode', '1.5')->set('kind', 'changes')->call('addComment')->assertHasNoErrors()
            ->assertSee('Goose enters too early')->assertSee('00:01.50')
            ->set('decisionNote', 'Wrong lighting')->call('decide', 'rejected');
        $this->assertSame('rejected', $a->fresh()->videoAsset->status);
        $this->assertNull(Timeline::approvedTake($a->fresh()), 'a rejected approved take no longer counts');
        $this->assertSame(['rejected', 'changes', 'approved'], $a->fresh()->reviewComments()->pluck('kind')->all());

        Livewire::test(ReviewPlayer::class, ['project' => $this->project, 'shot' => $a])->call('regenerate')
            ->assertRedirect(route('generation.shot', [$this->project, $a, 'tab' => 'video']));
        $this->assertSame('regenerate', $a->fresh()->reviewComments()->first()->kind);
    }

    /* ------------------------------------------------------------ titles */

    public function test_title_animation_is_generated_and_stored_as_an_asset(): void
    {
        Livewire::test(Titles::class, ['project' => $this->project])
            ->set('form.title', 'Harbour')->set('form.subtitle', 'A short film')->call('save')->assertHasNoErrors()
            ->call('generate', TitleAnimation::first()->id)->assertHasErrors('ai.'.TitleAnimation::first()->id); // no key yet

        $this->enableAi();
        $this->fakeFal(self::VEO);
        $t = TitleAnimation::first();
        Livewire::test(Titles::class, ['project' => $this->project])->call('generate', $t->id)->assertHasNoErrors();
        $t->refresh();
        $this->assertNotNull($t->asset_id);
        $this->assertSame('final', $t->asset->context);
        $this->assertSame('Titles', $t->asset->folder->name);
        $this->assertContains('title-animation', $t->asset->tags);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), self::VEO) && $r['duration'] === '6s' && $r['generate_audio'] === false
            && str_contains($r['prompt'], '"Harbour"') && str_contains($r['prompt'], '"A short film"'));
        $this->assertEqualsWithDelta(0.90, AiGeneration::where('purpose', 'title_animation')->first()->estimated_cost, 0.001);

        // Upload instead, then approve.
        Livewire::test(Titles::class, ['project' => $this->project])
            ->set("upload.{$t->id}", UploadedFile::fake()->createWithContent('title.mp4', $this->mp4Bytes(5)))->call('uploadTake', $t->id)->assertHasNoErrors()
            ->call('review', $t->id, 'approved');
        $this->assertSame(2, $t->asset->versions()->count());
        $this->assertSame('approved', $t->asset->fresh()->status);
    }

    /* ------------------------------------------------------------ DaVinci Resolve */

    public function test_resolve_export_has_cuts_only_masters_gaps_titles_and_cue_sheets(): void
    {
        [$a, $b, $c] = $this->shots()->all();
        $this->take($a, 4);
        $this->take($b, 5);
        // $c has no take → named gap of its planned length.
        $this->enableAi();
        $this->fakeFal(self::TOPAZ);
        app(UpscaleService::class)->start($this->project, $this->user, 'beat', ['scene' => '1', 'from_shot_id' => $a->id], ['target' => '1080']);
        $this->assertNotNull($a->fresh()->master_asset_id);
        $title = TitleAnimation::create(['project_id' => $this->project->id, 'title' => 'Harbour', 'placement' => 'opening', 'style' => 'cinematic', 'duration_seconds' => 4]);
        $asset = app(\App\Services\Post\TitleService::class)->storeVideo($title, UploadedFile::fake()->createWithContent('t.mp4', $this->mp4Bytes(4)), $this->user, 'upload');
        app(GenerationService::class)->review($asset, 'approved');

        Livewire::test(Export::class, ['project' => $this->project])->assertSee('1 clip(s) without an approved take')->call('build')->assertHasNoErrors();
        $x = ResolveExport::first();
        $this->assertSame('ready', $x->status, (string) $x->error);
        $this->assertSame(1, $x->missing_count);
        $this->assertSame(1, $x->report['masters']);
        $this->assertSame(1, $x->report['proxies']);
        $this->assertSame(1, $x->report['titles']);
        $this->assertSame(0, $x->report['transitions']);

        $zip = new ZipArchive;
        $this->assertTrue($zip->open(Storage::disk('local')->path($x->file_path)) === true);
        $root = sprintf('P%03d_Resolve/', $this->project->id);
        $xml = $zip->getFromName($root.sprintf('P%03d', $this->project->id).'_Timeline.fcpxml');
        $this->assertStringContainsString('<fcpxml version="1.9">', $xml);
        $this->assertStringNotContainsString('<transition', $xml);
        $this->assertStringContainsString('frameDuration="1/24s"', $xml);
        $this->assertStringContainsString('<gap name="MISSING', $xml);
        $this->assertStringContainsString('Media/'.sprintf('P%03d', $this->project->id).'_SC01_SH01.mp4', $xml);
        $this->assertNotFalse(simplexml_load_string($xml), 'valid XML');
        $this->assertNotFalse($zip->locateName($root.'Media/'.sprintf('P%03d', $this->project->id).'_SC01_SH01.mp4'));
        $this->assertNotFalse($zip->locateName($root.'Media/Titles/'.sprintf('P%03d', $this->project->id).'_TITLE_HARBOUR.mp4'));
        $cues = json_decode($zip->getFromName($root.'Timing_Cue_Sheet.json'), true);
        $this->assertSame(['title', 'shot', 'shot', 'gap'], array_column($cues['events'], 'type'));
        $this->assertSame(['opening', 'master', 'proxy'], array_slice(array_column($cues['events'], 'subtype'), 0, 3));
        $this->assertSame('00:00:04:00', $cues['events'][1]['inTimecode']); // after the 4 s title
        $this->assertStringStartsWith('type,id,name,inTimecode', $zip->getFromName($root.'Timing_Cue_Sheet.csv'));
        $this->assertStringContainsString('C        00:00:00:00', $zip->getFromName($root.sprintf('P%03d', $this->project->id).'_Timeline.edl'));
        $this->assertStringContainsString('NO TRANSITIONS', $zip->getFromName($root.'README.txt'));
        $zip->close();

        $this->get(route('post.export.download', [$this->project, $x]))->assertOk()->assertDownload($x->fileName());

        // Method A: a master made from an older take is not used; the new approved take (proxy) is.
        $this->take($a, 3);
        [$master, $conflict] = ResolveExporter::masterFor($a->fresh(), Timeline::approvedTake($a->fresh()));
        $this->assertNull($master);
        $this->assertStringContainsString('older take', $conflict);
        Livewire::test(Proxies::class, ['project' => $this->project])->assertSee('master from an older take')->assertSee('Method A');
    }

    public function test_every_post_production_page_opens_and_strangers_are_blocked(): void
    {
        $shot = $this->shots()->first();
        $this->take($shot);
        foreach (['post.index', 'post.review', 'post.upscale', 'post.upscale.jobs', 'post.proxies', 'post.titles', 'post.export'] as $r) {
            $this->get(route($r, $this->project))->assertOk();
        }
        $this->get(route('post.review.shot', [$this->project, $shot]))->assertOk()->assertSee($shot->code());
        $this->get(route('post.review.scene', [$this->project, '1']))->assertOk();
        $this->get(route('projects.show', $this->project))->assertSee('Timeline &amp; Visual Guides', false)->assertSee('Export for DaVinci Resolve');

        $this->actingAs(User::factory()->create());
        $this->get(route('post.index', $this->project))->assertForbidden();
        $this->get(route('post.review.shot', [$this->project, $shot]))->assertForbidden();
    }
}
