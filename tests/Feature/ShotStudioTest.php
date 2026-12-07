<?php

namespace Tests\Feature;

use App\Livewire\Screenplay\Index as ScreenplayIndex;
use App\Livewire\Screenplay\Workspace;
use App\Livewire\Shots\Bridges;
use App\Livewire\Shots\Planner;
use App\Livewire\Shots\Show;
use App\Models\AiGeneration;
use App\Models\Project;
use App\Models\ScreenplayAnalysis;
use App\Models\Shot;
use App\Models\Storyboard;
use App\Models\User;
use App\Services\AssetService;
use App\Services\Shots\ShotDefaults;
use App\Services\Shots\ShotService;
use App\Services\Storyboards\StoryboardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ShotStudioTest extends TestCase
{
    use RefreshDatabase;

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
        file_put_contents($path, "EXT. HARBOUR - DUSK\n\nMAYA (30s) holds a folded LETTER.\n\nMAYA\nNothing here has changed.\n\nELI\nExcept us.\n\nINT. CAFE - NIGHT\n\nMaya waits.\n\nMAYA\nWhy now?\n");
        $sp = app(AssetService::class)->createFromUpload($this->project, $this->project->folders()->where('code', 'SCR')->first(), new UploadedFile($path, 'Harbour.fountain', null, null, true), $this->user);
        Livewire::test(ScreenplayIndex::class, ['project' => $this->project])->call('configure', $sp->id)->call('startAnalysis');
        Livewire::test(Workspace::class, ['project' => $this->project, 'analysis' => ScreenplayAnalysis::latest('id')->first()])->call('approve');
    }

    /** An approved storyboard (quick sketches, all panels approved). */
    private function approvedBoard(string $name = 'Sequence 01', ?array $scenes = null): Storyboard
    {
        $svc = app(StoryboardService::class);
        $board = $svc->createFromBreakdown($this->project, $name, $scenes);
        foreach ($board->panels()->get() as $p) {
            $svc->quickSketch($p, $this->user);
            $svc->setStatus($p->fresh(), 'approved');
        }
        $svc->approveBoard($board->fresh(), $this->user);

        return $board->fresh();
    }

    private function png(string $name = 'f.png'): UploadedFile
    {
        return UploadedFile::fake()->image($name, 320, 180);
    }

    public function test_shots_are_created_from_approved_storyboards_with_starting_values(): void
    {
        $draft = app(StoryboardService::class)->createFromBreakdown($this->project, 'Draft board', ['2']);
        $lw = Livewire::test(Planner::class, ['project' => $this->project]);
        $lw->call('import')->assertHasErrors('import'); // nothing approved yet

        $board = $this->approvedBoard();
        $lw->call('import')->assertHasNoErrors();
        $this->assertSame($board->panels()->count(), $this->project->shots()->count());
        $this->assertSame(0, $this->project->shots()->where('storyboard_id', $draft->id)->count());

        $wide = $this->project->shots()->where('framing', 'ws')->first();
        $panel = $wide->panel;
        $this->assertSame($panel->action, $wide->action);
        $this->assertSame('SC01 / SH01', $wide->code());
        $this->assertSame(24.0, $wide->lens_mm);
        $this->assertSame('Establish the location', $wide->purpose);
        $this->assertSame('golden', $wide->lighting['preset']); // DUSK
        $this->assertCount(1, $wide->camera_path['points']); // static
        $this->assertSame(3, count(array_filter(array_keys($wide->calibration), fn ($k) => in_array($k, ['lens_mm', 'camera_height_m', 'subject_distance_m'], true))));
        $this->assertSame('night_practical', $this->project->shots()->where('scene_number', '2')->first()->lighting['preset']); // INT. NIGHT

        // Second import adds nothing; including unapproved storyboards adds the draft board's panels
        $lw->call('import')->assertSee('already has a shot');
        $lw->set('includeUnapproved', true)->call('import');
        $this->assertSame($draft->panels()->count(), $this->project->shots()->where('storyboard_id', $draft->id)->count());

        // Pages render
        $this->get(route('shots.index', $this->project))->assertOk()->assertSee('SC01 / SH01');
        foreach (array_keys(Show::TABS) as $tab) {
            $this->get(route('shots.show', [$this->project, $wide, 'tab' => $tab]))->assertOk()->assertSee('STORYBOARD REFERENCE');
        }
        $this->get(route('shots.bridges', $this->project))->assertOk();
    }

    public function test_frames_review_and_shot_approval_drive_the_stage(): void
    {
        $this->approvedBoard('Only', ['2']);
        app(ShotService::class)->importFromStoryboards($this->project);
        $shots = $this->project->shots()->get();
        $shot = $shots->first();
        $lw = Livewire::test(Show::class, ['project' => $this->project, 'shot' => $shot])->set('tab', 'frames');

        $lw->call('setStatus', 'approved')->assertHasErrors('status'); // frames missing
        $lw->set('uploadStart', $this->png('start.png'))->call('uploadFrame', 'start')->assertHasNoErrors();
        $lw->set('uploadEnd', $this->png('end.png'))->call('uploadFrame', 'end')->assertHasNoErrors();
        $shot->refresh();
        $start = $shot->startFrame;
        $this->assertSame('start_frame', $start->context);
        $this->assertSame('SC02', $start->scene_ref);
        $this->assertSame('04 Scenes & Shots', $start->folder->parent->name);
        $this->assertTrue($shot->panel->asset->outgoingLinks()->where('linked_asset_id', $start->id)->where('relation', 'storyboard_for')->exists());

        // A second upload becomes v2 of the same asset
        $lw->set('uploadStart', $this->png('start2.png'))->call('uploadFrame', 'start');
        $this->assertSame(2, $start->versions()->count());
        $this->assertSame($start->id, $shot->fresh()->start_frame_asset_id);
        // Non-images are refused
        $lw->set('uploadEnd', UploadedFile::fake()->createWithContent('x.txt', 'hello'))->call('uploadFrame', 'end')->assertHasErrors('uploadEnd');

        $lw->call('frameStatus', 'start', 'approved')->call('frameStatus', 'end', 'approved')->call('setStatus', 'approved')->assertHasNoErrors();
        $this->assertSame('approved', $shot->fresh()->status);
        $this->assertSame('approved', $start->fresh()->status);
        $this->assertSame('pending', $this->project->stages()->where('stage', 'shot_planning')->value('status')); // other shots not approved yet

        foreach ($shots->skip(1) as $other) {
            $svc = app(ShotService::class);
            $svc->useLibraryFrame($other, 'start', $start->fresh());
            $svc->useLibraryFrame($other, 'end', $shot->fresh()->endFrame);
            $svc->setStatus($other->fresh(), 'approved');
        }
        $this->assertSame('approved', $this->project->stages()->where('stage', 'shot_planning')->value('status'));

        // Any edit reopens the shot and the stage
        $lw->set('tab', 'details')->set('form.lens_mm', '65')->call('saveDetails');
        $this->assertSame('draft', $shot->fresh()->status);
        $this->assertSame(65.0, $shot->fresh()->lens_mm);
        $this->assertSame('pending', $this->project->stages()->where('stage', 'shot_planning')->value('status'));
    }

    public function test_custom_camera_path_is_validated_and_saved(): void
    {
        $this->approvedBoard('Only', ['1']);
        app(ShotService::class)->importFromStoryboards($this->project);
        $shot = $this->project->shots()->first();
        $lw = Livewire::test(Show::class, ['project' => $this->project, 'shot' => $shot])->set('tab', 'camera');
        $p = fn ($x, $y, $t, $extra = []) => $extra + ['x' => $x, 'y' => $y, 'h' => 1.6, 't' => $t, 'ease' => 'ease_in_out', 'aim' => 'subject', 'heading' => 0, 'tilt' => 0];
        $subject = ['x' => 0, 'y' => 0, 'h' => 1.7];

        $lw->call('saveCameraPath', ['subject' => $subject, 'points' => []])->assertHasErrors('camera');
        $lw->call('saveCameraPath', ['subject' => $subject, 'points' => [$p(0, 3, 0), $p(1, 3, 0)]])->assertHasErrors('camera'); // same time
        $lw->call('saveCameraPath', ['subject' => $subject, 'points' => [$p(0, 3, 0, ['ease' => 'wobble'])]])->assertHasErrors('camera');
        $lw->call('saveCameraPath', ['subject' => $subject, 'points' => [$p(500, 3, 0)]])->assertHasErrors('camera');

        // Out of order times get sorted; a path longer than the shot extends its duration
        $lw->call('saveCameraPath', ['preset' => 'custom', 'subject' => $subject, 'notes' => 'slow arc', 'points' => [
            $p(2, 2, 6.5), $p(-2, 3, 0), $p(0, 2.5, 3, ['aim' => 'fixed', 'heading' => 15]),
        ]])->assertHasNoErrors();
        $shot->refresh();
        $this->assertSame([0.0, 3.0, 6.5], array_map('floatval', array_column($shot->camera_path['points'], 't')));
        $this->assertSame('fixed', $shot->camera_path['points'][1]['aim']);
        $this->assertSame('slow arc', $shot->camera_path['notes']);
        $this->assertSame(6.5, $shot->duration_seconds);

        // Presets produce valid paths
        foreach (array_keys(ShotDefaults::PATH_PRESETS) as $preset) {
            app(ShotService::class)->saveCameraPath($shot->fresh(), ShotDefaults::cameraPath($preset, 3, 4));
        }
        $this->assertSame(4, count(ShotDefaults::cameraPath('orbit', 3, 4)['points']));
    }

    public function test_lighting_exposure_and_calibration(): void
    {
        $this->approvedBoard('Only', ['1']);
        app(ShotService::class)->importFromStoryboards($this->project);
        $shot = $this->project->shots()->where('framing', 'ws')->first();
        $lw = Livewire::test(Show::class, ['project' => $this->project, 'shot' => $shot]);

        // Lighting: foreground and background are stored separately
        $lw->set('tab', 'lighting')->call('lightingPreset', 'noir')
            ->set('lighting.background.intensity', 12)->set('lighting.background.practicals', ['window', 'neon'])
            ->set('lighting.foreground.key_kelvin', 900)->call('saveLighting')->assertHasErrors('lighting.foreground.key_kelvin');
        $lw->set('lighting.foreground.key_kelvin', 4300)->call('saveLighting')->assertHasNoErrors();
        $l = $shot->fresh()->lighting;
        $this->assertSame('16:1', $l['foreground']['fill_ratio']);
        $this->assertSame(12, $l['background']['intensity']);
        $this->assertSame(['window', 'neon'], $l['background']['practicals']);
        $this->assertStringContainsString('Background: 12% at 4300K', ShotDefaults::lightingSummary($l));

        // Exposure targets
        $lw->set('tab', 'exposure')->set('exposure.subject_ire', 140)->call('saveExposure')->assertHasErrors('exposure.subject_ire');
        $lw->set('exposure.subject_ire', 62)->set('exposure.background_ire', 30)->call('saveExposure')->assertHasNoErrors();
        $this->assertSame(62, $shot->fresh()->exposure['subject_ire']);

        // Calibration accepts the four inputs (lens, camera height, distance, accuracy)
        $lw->set('tab', 'calibration')->set('calibration.subject_distance_m', '')->call('saveCalibration')->assertHasErrors('calibration.subject_distance_m');
        $lw->set('calibration.lens_mm', '28')->set('calibration.camera_height_m', '1.2')->set('calibration.subject_distance_m', '4.5')
            ->set('calibration.accuracy', 'measured')->set('calibration.tolerance_m', '0.05')->call('saveCalibration')->assertHasNoErrors();
        $c = $shot->fresh()->calibration;
        $this->assertEquals([28.0, 1.2, 4.5, 'measured', 0.05], [$c['lens_mm'], $c['camera_height_m'], $c['subject_distance_m'], $c['accuracy'], $c['tolerance_m']]);
        $fov = ShotDefaults::fieldOfView($c);
        $this->assertEqualsWithDelta(47.9, $fov['hfov'], 0.2); // Super 35 at 28mm
        $this->assertSame('ws', $fov['size']);
        $lw->call('useCalibrationLens');
        $this->assertSame(28.0, $shot->fresh()->lens_mm);
    }

    public function test_optional_bridge_between_sequences(): void
    {
        $a = $this->approvedBoard('Sequence 01', ['1']);
        $b = $this->approvedBoard('Sequence 02', ['2']);
        $svc = app(ShotService::class);
        $svc->importFromStoryboards($this->project);
        $pairs = $svc->boundaries($this->project);
        $this->assertCount(1, $pairs);
        $this->assertSame($a->shots()->get()->last()->id, $pairs[0]['out']->id);
        $this->assertSame($b->shots()->first()->id, $pairs[0]['in']->id);

        $key = "{$a->id}-{$b->id}";
        $lw = Livewire::test(Bridges::class, ['project' => $this->project]);
        $this->assertSame('skip', $lw->get("forms.{$key}.mode")); // direct cut by default — skippable
        $lw->call('save', $key, true)->assertHasNoErrors();
        $this->assertSame('approved', $this->project->bridgeShots()->first()->status);

        $lw->set("forms.{$key}.mode", 'bridge')->set("forms.{$key}.duration_seconds", '25')->call('save', $key, false)->assertHasErrors("forms.{$key}.duration_seconds");
        $lw->set("forms.{$key}.duration_seconds", '2.5')->call('save', $key, true)->assertHasErrors("bridge_{$key}"); // boundary frames not approved
        $out = $pairs[0]['out'];
        $in = $pairs[0]['in'];
        $svc->setFrame($out, 'end', $this->png(), $this->user, 'test');
        $svc->setFrame($in, 'start', $this->png(), $this->user, 'test');
        $svc->setFrameStatus($out->fresh(), 'end', 'approved');
        $svc->setFrameStatus($in->fresh(), 'start', 'approved');
        $lw->call('save', $key, true)->assertHasNoErrors();
        $bridge = $this->project->bridgeShots()->first();
        $this->assertSame(['bridge', 2.5, 'approved'], [$bridge->mode, $bridge->duration_seconds, $bridge->status]);
    }

    public function test_manual_shots_reorder_duplicate_delete_and_access(): void
    {
        $lw = Livewire::test(Planner::class, ['project' => $this->project]);
        $lw->set('newScene', '2')->call('add')->call('add');
        [$s1, $s2] = $this->project->shots()->get()->all();
        $this->assertSame(['1', '2'], [$s1->shot_number, $s2->shot_number]);
        $this->assertNull($s1->storyboard_panel_id);
        $lw->call('move', $s2->id, -1);
        $this->assertSame($s2->id, $this->project->shots()->first()->id);
        $lw->call('duplicate', $s1->id);
        $this->assertSame(3, $this->project->shots()->count());
        $this->assertTrue($this->project->shots()->where('shot_number', '1A')->exists());

        app(ShotService::class)->setFrame($s1, 'start', $this->png(), $this->user, 'test');
        $asset = $s1->fresh()->start_frame_asset_id;
        $lw->call('remove', $s1->id);
        $this->assertModelMissing($s1);
        $this->assertDatabaseHas('assets', ['id' => $asset]);
        $this->get(route('shots.show', [$this->project, $s2]))->assertOk()->assertSee('added by hand');

        $this->actingAs(User::factory()->create());
        $this->get(route('shots.index', $this->project))->assertForbidden();
        $this->get(route('shots.show', [$this->project, $s2]))->assertForbidden();
        $this->get(route('shots.bridges', $this->project))->assertForbidden();
    }

    public function test_ai_frames_off_by_default_and_use_storyboard_reference_when_on(): void
    {
        $this->approvedBoard('Only', ['2']);
        app(ShotService::class)->importFromStoryboards($this->project);
        $shot = $this->project->shots()->first();
        Livewire::test(Show::class, ['project' => $this->project, 'shot' => $shot])->set('tab', 'frames')->call('generate', 'start')->assertHasErrors('generate');
        $this->assertSame(0, AiGeneration::count());

        config(['cgstudio.ai.enabled' => true, 'cgstudio.ai.fal.key' => 'k']);
        $png = UploadedFile::fake()->image('o.png', 64, 36)->getContent();
        Http::fake([
            'queue.fal.run/fal-ai/flux-2-pro/edit' => Http::response(['request_id' => 'r5', 'status_url' => 'https://queue.fal.run/fal-ai/flux-2-pro/requests/r5/status',
                'response_url' => 'https://queue.fal.run/fal-ai/flux-2-pro/requests/r5', 'cancel_url' => null]),
            'queue.fal.run/fal-ai/flux-2-pro/requests/r5/status' => Http::response(['status' => 'COMPLETED']),
            'queue.fal.run/fal-ai/flux-2-pro/requests/r5' => Http::response(['images' => [['url' => 'https://v3b.fal.media/files/b/x/o.png']]]),
            'v3b.fal.media/*' => Http::response($png, 200),
        ]);
        Livewire::test(Show::class, ['project' => $this->project, 'shot' => $shot])->set('tab', 'frames')->call('generate', 'start')->assertHasNoErrors();
        $gen = AiGeneration::where('purpose', 'shot_frame')->first();
        $this->assertSame('completed', $gen->status, (string) $gen->error);
        $this->assertSame([$shot->panel->asset_id], $gen->reference_asset_ids);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'flux-2-pro/edit') && str_contains($r['prompt'], 'FIRST frame') && str_contains($r['prompt'], 'Lighting: Foreground'));
        $frame = $shot->fresh()->startFrame;
        $this->assertContains('ai-generated', $frame->tags);
        $this->assertSame('draft', $frame->status);
    }
}
