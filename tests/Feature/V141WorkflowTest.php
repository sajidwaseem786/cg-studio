<?php

namespace Tests\Feature;

use App\Jobs\RunAiGeneration;
use App\Livewire\Admin\Exports as AdminExports;
use App\Livewire\Admin\Models as AdminModels;
use App\Livewire\Admin\Providers as AdminProviders;
use App\Livewire\Generation\Jobs;
use App\Livewire\Post\Export;
use App\Models\AdminAudit;
use App\Services\AssetService;
use App\Livewire\Media\QuickLoad;
use App\Livewire\Quick\Image;
use App\Livewire\Quick\Library;
use App\Livewire\Quick\Video;
use App\Models\AiCatalogueModel;
use App\Models\AiGeneration;
use App\Models\Asset;
use App\Models\GenerationQuote;
use App\Models\Project;
use App\Models\QuickCreation;
use App\Models\TransferEvent;
use App\Models\User;
use App\Services\Ai\Providers\ProviderRouter;
use App\Services\Ai\Providers\RunwareAdapter;
use App\Services\Ai\QuickGenerator;
use App\Services\CoinWallet;
use App\Services\Generation\QuoteService;
use App\Services\History\HistoryService;
use App\Services\Media\MediaNaming;
use App\Services\Media\TransferService;
use App\Services\Post\ResolveExporter;
use App\Services\Quick\QuickStudio;
use App\Support\Admin\ModelCatalogue;
use App\Support\Admin\Platform;
use App\Support\Admin\PriceBook;
use App\Support\JobIds;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/** V1.41 Enhanced Production Workflow — acceptance checklist R01–R20 where testable without a browser or provider. */
class V141WorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Http::preventStrayRequests();
        PriceBook::boot();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    private function png(string $name = 'ref.png', int $w = 64): UploadedFile
    {
        $img = imagecreatetruecolor($w, 36);
        imagefill($img, 0, 0, imagecolorallocate($img, random_int(0, 255), random_int(0, 255), random_int(0, 255)));
        $path = tempnam(sys_get_temp_dir(), 'v141').'.png';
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

    private function film(string $title = 'The Last Harbour'): Project
    {
        return $this->user->projects()->create(['title' => $title, 'type' => 'short_film', 'duration_minutes' => 8]);
    }

    public function test_r01_pages_render_with_v141_tools(): void
    {
        $this->image();
        $this->get(route('quick.image'))->assertOk()->assertSee('instant review')->assertSee('Latest media')->assertSee('Quick Load');
        $this->get(route('quick.video'))->assertOk()->assertSee('Input 1')->assertSee('Input 2')->assertSee('30 s')->assertSee('Dolly in');
        $this->get(route('quick.library'))->assertOk()->assertSee('Quick Creation (1)')->assertSee('Copy or move');
        $this->get(route('quick.library', ['tab' => 'history']))->assertOk()->assertSee('Automatic deletion');
        $film = $this->film();
        $this->get(route('quick.library', ['env' => $film->id]))->assertOk()->assertSee('Import to Project · The Last Harbour');
    }

    public function test_r17_job_ids_are_monthly_unique_and_never_reused(): void
    {
        $a = JobIds::next(now()->setDate(2026, 12, 5));
        $b = JobIds::next(now()->setDate(2026, 12, 6));
        $c = JobIds::next(now()->setDate(2027, 1, 1));
        $this->assertSame('JOB-202612-000001', $a);
        $this->assertSame('JOB-202612-000002', $b);
        $this->assertSame('JOB-202701-000001', $c);
        $this->assertTrue(JobIds::valid($b));
    }

    public function test_r14_quote_is_coins_only_used_once_and_requotes_on_change(): void
    {
        $this->fakeKey();
        $lw = Livewire::test(Image::class)->set('prompt', 'A harbour at dawn')->call('openQuote')->assertSet('quoting', true);
        $html = $lw->html();
        $this->assertDoesNotMatchRegularExpression('/\$\s?\d/', $html, 'No provider cost in the filmmaker page');
        $this->assertStringNotContainsString('0.03', $html);
        $quoteId = $lw->get('quoteId');
        $this->assertNotNull(GenerationQuote::find($quoteId)?->coins);

        // A material change after the quote invalidates it.
        $lw->set('aspect', '1:1')->assertSet('quoting', false)->assertSet('quoteId', null);
        $lw->call('openQuote')->call('confirm');
        $gen = AiGeneration::where('purpose', 'quick_image')->sole();
        $this->assertMatchesRegularExpression('/^JOB-\d{6}-\d{6}$/', $gen->display_id);
        $this->assertSame($gen->quote_id, $gen->idempotency_key);
        $this->assertArrayNotHasKey('estimated_cost', $gen->toArray()); // hidden from serialization
        Queue::assertPushed(RunAiGeneration::class, 1);

        // The same quote can never be redeemed twice (one charge).
        try {
            app(QuoteService::class)->redeem($gen->quote_id, $this->user, 'quick_image', 'fal-ai/flux-2-pro', QuickGenerator::imageInputs(['prompt' => 'A harbour at dawn', 'aspect' => '1:1']));
            $this->fail('Quote reused');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('already used', $e->getMessage());
        }
    }

    public function test_r14_filmmaker_pages_show_no_provider_cost(): void
    {
        $this->image();
        foreach (['quick.image', 'quick.video', 'quick.sound', 'quick.performance', 'quick.library', 'presets.ai'] as $r) {
            $html = $this->get(route($r))->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/\$\s?\d+\.\d/', strip_tags($html), "Provider cost shown on {$r}");
        }
    }

    public function test_coins_are_reserved_and_released_exactly_once(): void
    {
        $this->fakeKey();
        config(['cgstudio.coins.debit_generation' => true]);
        $before = CoinWallet::balance($this->user->fresh());
        $qc = app(QuickGenerator::class)->startImage($this->user, ['model' => 'fal-ai/flux-2-pro', 'prompt' => 'Pier at night']);
        $gen = $qc->generation;
        $this->assertSame('reserved', $gen->coin_state);
        $this->assertSame($before - $gen->coins, CoinWallet::balance($this->user->fresh()));
        $gen->releaseCoins();
        $gen->fresh()->releaseCoins(); // second release is a no-op
        $this->assertSame($before, CoinWallet::balance($this->user->fresh()));
        $this->assertSame('released', $gen->fresh()->coin_state);
    }

    public function test_r16_durations_in_five_second_steps_and_visual_motion(): void
    {
        $this->fakeKey();
        $start = $this->image();
        $lw = Livewire::test(Video::class)->set('model', 'fal-ai/kling-video/v2.5-turbo/pro/image-to-video');
        $lw->call('pickDuration', 15)->assertSet('duration', 5); // unsupported by this model: refused
        $lw->call('pickDuration', 10)->assertSet('duration', 10);
        $lw->set('model', 'fal-ai/veo3.1/fast/first-last-frame-to-video')->assertSee('not one of the 5-second choices');
        try {
            app(QuickGenerator::class)->startVideo($this->user, ['model' => 'fal-ai/kling-video/o3/standard/image-to-video', 'start' => $start->asset_id, 'duration' => 7]);
            $this->fail('7 s accepted');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('never split', $e->getMessage());
        }
        $this->assertNotNull(QuickStudio::motionText('Dolly in'));
    }

    public function test_r04_inline_frames_map_to_inputs_and_swap(): void
    {
        $this->fakeKey();
        $lw = Livewire::test(Video::class)->set('frameDesc.start', 'Harbour at dawn')->call('frameQuote', 'start')->assertSet('frameQuoting', 'start')->call('frameConfirm');
        $frame = QuickCreation::where('kind', 'image')->where('data->frame_slot', 'start')->sole();
        $this->assertSame('generating', $frame->status);
        $lw->call('useFrame', $frame->id, 'start')->assertSee('This frame is not ready'); // never used before it exists

        $a = $this->image();
        $b = $this->image();
        $lw->set('slot', 'start')->call('pickFrame', $a->asset_id)->set('slot', 'end')->call('pickFrame', $b->asset_id)
            ->assertSet('start', $a->asset_id)->assertSet('end', $b->asset_id)->call('swap')->assertSet('start', $b->asset_id)->assertSet('end', $a->asset_id);
    }

    public function test_r02_rejected_output_stays_selectable(): void
    {
        $qc = $this->image();
        $qc->update(['status' => 'pending']);
        Livewire::test(Image::class)->call('reviewItem', $qc->id, 'rejected');
        $this->assertSame('rejected', $qc->fresh()->status);
        $this->assertNotNull($qc->fresh()->asset);
        $this->assertTrue(app(QuickStudio::class)->media($this->user, 'image')->contains('id', $qc->id));
    }

    public function test_r08_r11_quick_load_is_current_environment_only(): void
    {
        $mine = $this->image();
        $other = User::factory()->create();
        $foreign = app(QuickStudio::class)->upload($other, $this->png(), 'image');
        $lw = Livewire::test(QuickLoad::class)->call('show', 'refs', 'image', true)->assertSee(MediaNaming::display($mine->asset));
        $lw->call('pick', $foreign->asset_id)->assertSet('picked', []);
        $lw->call('pick', $mine->asset_id)->call('load')->assertDispatched('quick-loaded', target: 'refs', ids: [$mine->asset_id])->assertSet('open', false);

        $film = $this->film();
        Livewire::test(QuickLoad::class, ['projectId' => $film->id])->call('show', 'refs')->assertDontSee(MediaNaming::display($mine->asset));
        $this->actingAs($other);
        Livewire::test(QuickLoad::class, ['projectId' => $film->id])->assertForbidden();
    }

    public function test_r09_copy_is_independent_and_move_is_validated(): void
    {
        $film = $this->film();
        $qc = $this->image();
        $t = app(TransferService::class);
        $res = $t->transfer($this->user, [$qc->asset_id], $film, 'copy');
        $this->assertTrue($res[0]['ok']);
        $copy = Asset::find($res[0]['target']);
        $this->assertSame($film->id, $copy->project_id);
        $this->assertSame($qc->asset_id, $copy->origin['asset_id']);
        $this->assertSame('draft', $copy->status); // independent approval
        $this->assertNotNull(Asset::find($qc->asset_id)); // source kept
        $this->assertStringStartsWith('TLH_', $copy->display_name);

        // Duplicate refused; approved source cannot be moved; failed move keeps the source.
        $this->assertFalse($t->transfer($this->user, [$qc->asset_id], $film, 'copy')[0]['ok']);
        $second = $this->image();
        $second->asset->update(['approved_version_id' => $second->asset->current_version_id, 'status' => 'approved']);
        $r = $t->transfer($this->user, [$second->asset_id], $film, 'move');
        $this->assertFalse($r[0]['ok']);
        $this->assertStringContainsString('approved', $r[0]['message']);
        $this->assertNotNull(Asset::find($second->asset_id));

        $third = $this->image();
        $moved = $t->transfer($this->user, [$third->asset_id], $film, 'move');
        $this->assertTrue($moved[0]['ok']);
        $this->assertNull(Asset::find($third->asset_id));
        $this->assertSame(4, TransferEvent::count());

        // Another user's media is never found.
        $stranger = User::factory()->create();
        $this->assertFalse($t->transfer($stranger, [$copy->id], Project::quickFor($stranger), 'copy')[0]['ok']);
    }

    public function test_r15_import_limit_and_naming(): void
    {
        $film = $this->film();
        $this->assertSame(128, config('cgstudio.max_upload_mb'));
        $a = app(TransferService::class)->importUpload($this->user, $this->png('harbour.png'), $film);
        $this->assertSame('harbour.png', $a->currentVersion->original_filename);
        $this->assertSame(64, $a->currentVersion->width);
        $this->assertMatchesRegularExpression('/^TLH_IMG0001_V01\.png$/', MediaNaming::display($a));

        $this->user->forceFill(['quick_prefix' => 'HARBOUR'])->save();
        $qc = app(QuickStudio::class)->upload($this->user->fresh(), $this->png(), 'image');
        $this->assertStringStartsWith('HARBOUR_', $qc->asset->fresh()->display_name);
        // approved assets are never renamed
        $qc->asset->update(['approved_version_id' => $qc->asset->current_version_id, 'display_name' => null]);
        app(MediaNaming::class)->nameNew($qc->asset->fresh());
        $this->assertNull($qc->asset->fresh()->display_name);
    }

    public function test_r17_history_retention_and_delete_all(): void
    {
        $this->fakeKey();
        $ws = Project::quickFor($this->user);
        $old = AiGeneration::create(['project_id' => $ws->id, 'user_id' => $this->user->id, 'purpose' => 'quick_image', 'provider' => 'fal', 'model' => 'm', 'prompt' => 'old', 'status' => 'completed']);
        $old->forceFill(['created_at' => now()->subYears(5)->subDay()])->save();
        $recent = AiGeneration::create(['project_id' => $ws->id, 'user_id' => $this->user->id, 'purpose' => 'quick_image', 'provider' => 'fal', 'model' => 'm', 'prompt' => 'new', 'status' => 'completed']);
        $active = AiGeneration::create(['project_id' => $ws->id, 'user_id' => $this->user->id, 'purpose' => 'quick_image', 'provider' => 'fal', 'model' => 'm', 'prompt' => 'run', 'status' => 'queued']);
        $active->forceFill(['created_at' => now()->subYears(6)])->save();
        $h = app(HistoryService::class);

        $this->assertSame(1, $h->retain($this->user, null)); // only the old finished job
        $this->assertNotNull($old->fresh()->purged_at);
        $this->assertNull($active->fresh()->purged_at); // active jobs are never deleted

        $h->setAutoDelete($this->user, null, false);
        $recent->forceFill(['created_at' => now()->subYears(7)])->save();
        $this->assertSame(0, $h->retain($this->user, null)); // toggle OFF honoured

        $this->assertSame(['eligible' => 1, 'protected' => 1], $h->deleteAll($this->user, null, true));
        $this->assertSame(1, $h->deleteAll($this->user, null, false)['deleted']);
        $this->assertNull($active->fresh()->purged_at);
        $next = AiGeneration::create(['project_id' => $ws->id, 'user_id' => $this->user->id, 'purpose' => 'quick_image', 'provider' => 'fal', 'model' => 'm', 'prompt' => 'x', 'status' => 'queued']);
        $this->assertNotContains($next->display_id, [$old->display_id, $recent->display_id]); // never reused

        // Project history is separate and owner-scoped.
        $film = $this->film();
        $this->actingAs(User::factory()->create());
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $h->deleteAll(auth()->user(), $film, true);
    }

    public function test_r05_catalogue_disable_propagates_and_runware_needs_verification(): void
    {
        ModelCatalogue::sync();
        $row = AiCatalogueModel::where('model_key', 'models|fal-ai/flux-2-pro')->sole();
        $row->update(['enabled' => false]);
        PriceBook::apply();
        $this->assertArrayNotHasKey('fal-ai/flux-2-pro', config('cgstudio.ai.models'));
        $row->update(['enabled' => true, 'secondary_provider' => 'runware', 'secondary_endpoint' => 'bfl:flux@3-image-klein']);
        PriceBook::apply();
        $this->assertArrayHasKey('fal-ai/flux-2-pro', config('cgstudio.ai.models'));

        config(['cgstudio.ai.fal.key' => 'x', 'cgstudio.ai.runware.key' => 'y']);
        $gen = new AiGeneration(['purpose' => 'quick_image', 'model' => 'fal-ai/flux-2-pro', 'estimated_cost' => 0.03]);
        $router = app(ProviderRouter::class);
        Platform::set('routing', ['mode' => 'cost', 'provider' => 'fal', 'overrides' => []]);
        $this->assertSame(['fal'], array_column($router->candidates($gen), 0)); // Runware route not verified yet
        $row->update(['verified_at' => now(), 'constraints' => ['route_costs' => ['fal' => 0.03, 'runware' => 0.01]]]);
        $this->assertSame(['runware', 'fal'], array_column($router->candidates($gen), 0)); // cost routing
        Platform::set('routing', ['mode' => 'single', 'provider' => 'fal', 'overrides' => []]);
        $this->assertSame(['fal'], array_column($router->candidates($gen), 0));
        Platform::set('providers', ['fal' => ['enabled' => true, 'daily_limit_usd' => 0], 'runware' => ['enabled' => true, 'daily_limit_usd' => null]]);
        Platform::set('routing', ['mode' => 'balanced', 'provider' => 'fal', 'overrides' => []]);
        $this->assertSame(['runware'], array_column($router->candidates($gen), 0)); // fal over its spending limit
    }

    public function test_r06_runware_async_submission_is_reconciled_by_task_uuid(): void
    {
        config(['cgstudio.ai.runware.key' => 'y', 'cgstudio.ai.enabled' => true]);
        $ws = Project::quickFor($this->user);
        $gen = AiGeneration::create(['project_id' => $ws->id, 'user_id' => $this->user->id, 'purpose' => 'quick_image', 'provider' => 'runware', 'model' => 'm',
            'prompt' => 'p', 'status' => 'queued', 'idempotency_key' => '6f1c2f0e-1111-4c4c-8888-123456789abc', 'params' => ['image_size' => 'landscape_16_9']]);
        Http::fake(['https://api.runware.ai/v1' => Http::sequence()
            ->push(['errors' => [['code' => 'conflictTaskUUID', 'message' => 'exists', 'taskUUID' => $gen->idempotency_key]]], 400)
            ->push(['data' => [['taskType' => 'imageInference', 'taskUUID' => $gen->idempotency_key, 'status' => 'processing', 'progress' => 40]]])
            ->push(['data' => [['taskType' => 'imageInference', 'taskUUID' => $gen->idempotency_key, 'status' => 'success', 'imageURL' => 'https://im.runware.ai/a.png', 'cost' => 0.0024]]]),
        ]);
        $a = app(RunwareAdapter::class);
        $task = $a->task($gen, 'bfl:flux@3-image-klein', ['prompt' => 'p', 'image_size' => 'landscape_16_9']);
        $this->assertSame([1344, 768], [$task['width'], $task['height']]);
        $this->assertSame('async', $task['deliveryMethod']);
        $sub = $a->submit($gen, 'bfl:flux@3-image-klein', ['prompt' => 'p']); // duplicate refused = already accepted
        $this->assertSame($gen->idempotency_key, $sub['request_id']);
        $gen->update(['provider_request_id' => $sub['request_id'], 'status' => 'submitted']);
        $this->assertSame(['state' => 'running', 'progress' => 40], $a->status($gen));
        $done = $a->status($gen->fresh());
        $this->assertSame('completed', $done['state']);
        $this->assertSame('https://im.runware.ai/a.png', $a->result($gen->fresh())['images'][0]['url']);
        Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Bearer y'));
    }

    public function test_r10_export_packages_validate_and_include_subtitles(): void
    {
        $this->assertTrue(ResolveExporter::validXml('<?xml version="1.0"?><fcpxml version="1.9"><resources/></fcpxml>'));
        $this->assertFalse(ResolveExporter::validXml('<fcpxml><broken></fcpxml>'));
        $this->assertTrue(ResolveExporter::validEdl("TITLE: P001\r\nFCM: NON-DROP FRAME\r\n\r\n001  AX       V     C        00:00:00:00 00:00:05:00 01:00:00:00 01:00:05:00\r\n"));
        $this->assertFalse(ResolveExporter::validEdl('no title'));
        $srt = app(ResolveExporter::class)->srt(['fps' => 24, 'events' => [['in' => 0, 'out' => 48, 'frames' => 48, 'subs' => [['offset' => 0, 'character' => 'Nina', 'text' => 'Hello']]]]]);
        $this->assertStringContainsString("00:00:00,000 --> 00:00:02,000\r\nNina: Hello", $srt);
        Platform::set('integrations', ['resolve' => true, 'invideo' => false]);
        $film = $this->film();
        $this->expectExceptionMessage('switched off');
        app(ResolveExporter::class)->request($film, $this->user, 'movie', [], ['target' => 'invideo']);
    }
    private function admin(string $role = 'Super Admin'): User
    {
        $u = User::factory()->create();
        $u->forceFill(['admin_role' => $role])->save();

        return $u;
    }

    public function test_r05_admin_catalogue_runware_route_needs_recorded_verification(): void
    {
        $lw = Livewire::actingAs($this->admin())->test(AdminModels::class);
        $key = AiCatalogueModel::where('model_key', 'like', 'models|%')->value('model_key');
        $lw->call('open', 'model', $key)->set('secondaryProvider', 'runware')->set('secondaryEndpoint', 'bfl:flux@3-image-klein')
            ->set('verified', true)->set('verifiedNote', '')->set('reason', 'Add Runware route')->call('saveModel')->assertHasErrors('verifiedNote');
        $lw->set('verifiedNote', 'Runware model page, checked 18 Dec 2026')->set('durations', '5, 45')->call('saveModel')->assertHasErrors('durations');
        $lw->set('durations', '')->set('coins', '12')->call('saveModel')->assertHasNoErrors();
        $e = AiCatalogueModel::where('model_key', $key)->first();
        $this->assertSame('runware', $e->secondary_provider);
        $this->assertNotNull($e->verified_at);
        $this->assertSame(12, $e->coins);
        $this->assertTrue(AdminAudit::where('action', 'Model catalogue updated')->exists());
        [$group, $id] = explode('|', $key, 2);
        $this->assertSame(['fal', 'runware'], config("cgstudio.ai.{$group}.{$id}.providers"));
    }

    public function test_r05_admin_routing_and_spending_limits_are_saved_and_audited(): void
    {
        Livewire::actingAs($this->admin())->test(AdminProviders::class)->assertSee('RUNWARE_API_KEY')->assertDontSee('test-not-real')
            ->set('mode', 'cost')->set('overrides.video', 'runware')->set('limits.runware', '5')->set('reason', 'Cost trial')->call('saveRouting')->assertHasNoErrors();
        Platform::flush();
        $this->assertSame('cost', Platform::get('routing')['mode']);
        $this->assertSame('runware', Platform::get('routing')['overrides']['video']);
        $this->assertEquals(5.0, Platform::get('providers')['runware']['daily_limit_usd']);
        $this->assertTrue(AdminAudit::where('action', 'Provider routing updated')->exists());
        $this->assertFalse(app(ProviderRouter::class)->overLimit('runware'));
    }

    public function test_r10_admin_switches_invideo_off_and_reimport_is_a_new_pending_version(): void
    {
        Livewire::actingAs($this->admin())->test(AdminExports::class)->set('invideo', false)->set('reason', 'Not offered yet')->call('saveIntegrations')->assertHasNoErrors();
        Platform::flush();
        $this->assertFalse(Platform::get('integrations')['invideo']);

        $this->actingAs($this->user);
        $film = $this->film();
        $svc = app(AssetService::class);
        $asset = $svc->createFromUpload($film, $svc->folderForType($film, 'image'), $this->png('still.png'), $this->user);
        $svc->changeStatus($asset, 'approved', true);
        $approved = $asset->fresh()->approved_version_id;
        Livewire::actingAs($this->user)->test(Export::class, ['project' => $film])->set('target', 'invideo')->call('build')->assertHasErrors('export')
            ->set('reimportFile', UploadedFile::fake()->image('graded.png', 80, 36))->set('reimportAsset', (string) $asset->id)->call('reimport')->assertHasNoErrors();
        $asset->refresh();
        $this->assertSame(2, $asset->versions()->count());
        $this->assertSame($approved, $asset->approved_version_id); // never overwritten
        $this->assertNotSame('approved', $asset->status);
    }

    public function test_r17_project_job_queue_has_history_filters_and_delete_all(): void
    {
        $film = $this->film();
        $done = AiGeneration::create(['project_id' => $film->id, 'user_id' => $this->user->id, 'purpose' => 'video', 'provider' => 'fal', 'model' => 'm', 'prompt' => 'a', 'status' => 'completed']);
        $run = AiGeneration::create(['project_id' => $film->id, 'user_id' => $this->user->id, 'purpose' => 'video', 'provider' => 'fal', 'model' => 'm', 'prompt' => 'b', 'status' => 'queued']);
        $lw = Livewire::test(Jobs::class, ['project' => $film])->assertSee($done->display_id)->assertSee('Automatic deletion')
            ->set('jobId', $run->display_id)->assertSee($run->display_id)->assertDontSee($done->display_id)->set('jobId', '');
        $lw->call('previewDeleteAll')->assertSet('deletePreview', ['eligible' => 1, 'protected' => 1])->call('deleteAll');
        $this->assertNotNull($done->fresh()->purged_at);
        $this->assertNull($run->fresh()->purged_at);
        $lw->assertDontSee($done->display_id)->assertSee($run->display_id);
    }
}
