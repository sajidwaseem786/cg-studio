<?php

namespace Tests\Feature;

use App\Livewire\Characters\Show as CharacterShow;
use App\Livewire\Screenplay\Index as ScreenplayIndex;
use App\Livewire\Screenplay\Workspace;
use App\Livewire\Storyboards\Board;
use App\Livewire\Storyboards\Index;
use App\Livewire\Storyboards\Panel;
use App\Models\AiGeneration;
use App\Models\Project;
use App\Models\ScreenplayAnalysis;
use App\Models\Storyboard;
use App\Models\User;
use App\Services\AssetService;
use App\Services\Characters\CharacterService;
use App\Services\Storyboards\StoryboardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class StoryboardStudioTest extends TestCase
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
        $this->project = $this->user->projects()->create(['title' => 'Harbour', 'type' => 'short_film', 'duration_minutes' => 8, 'aspect_ratio' => '2.39:1']);
        $path = tempnam(sys_get_temp_dir(), 'sp');
        file_put_contents($path, "EXT. HARBOUR - DUSK\n\nMAYA (30s) holds a folded LETTER.\n\nMAYA\nNothing here has changed.\n\nELI\nExcept us.\n\nINT. CAFE - NIGHT\n\nMaya waits.\n\nMAYA\nWhy now?\n");
        $sp = app(AssetService::class)->createFromUpload($this->project, $this->project->folders()->where('code', 'SCR')->first(), new UploadedFile($path, 'Harbour.fountain', null, null, true), $this->user);
        Livewire::test(ScreenplayIndex::class, ['project' => $this->project])->call('configure', $sp->id)->call('startAnalysis');
        Livewire::test(Workspace::class, ['project' => $this->project, 'analysis' => ScreenplayAnalysis::latest('id')->first()])->call('approve');
    }

    private function board(): Storyboard
    {
        Livewire::test(Index::class, ['project' => $this->project])->set('name', 'Sequence 01')->call('create')->assertHasNoErrors();

        return Storyboard::first();
    }

    public function test_sequence_from_breakdown_gets_starter_panels_per_scene(): void
    {
        $board = $this->board();
        $this->assertSame(['1', '2'], array_map('strval', $board->scene_numbers));
        $sc1 = $board->panels()->where('scene_number', '1')->get();
        // establishing wide + MAYA + ELI coverage + insert of the letter
        $this->assertSame(['ws', 'mcu', 'mcu', 'insert'], $sc1->pluck('framing')->all());
        $this->assertSame(['1', '2', '3', '4'], $sc1->pluck('shot_number')->all());
        $this->assertSame('HARBOUR', $sc1[0]->location);
        $this->assertStringContainsString('Letter', $sc1[3]->action);
        $this->assertSame('SC01 / SH04', $sc1[3]->code());
        $this->assertTrue($board->panels()->where('scene_number', '2')->exists());

        foreach ([route('storyboards.index', $this->project), route('storyboards.board', [$this->project, $board]),
            route('storyboards.panel', [$this->project, $board, $sc1[0]]), route('storyboards.reference', [$this->project, $board, $sc1[0]])] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_board_editing_reorder_renumber_duplicate_and_remove(): void
    {
        $board = $this->board();
        $lw = Livewire::test(Board::class, ['project' => $this->project, 'storyboard' => $board]);
        [$a, $b] = $board->panels()->where('scene_number', '1')->get()->all();
        $lw->call('move', $b->id, -1);
        $this->assertSame([$b->id, $a->id], $board->panels()->where('scene_number', '1')->limit(2)->pluck('id')->all());
        $lw->call('renumber', '1');
        $this->assertSame('1', $b->fresh()->shot_number);
        $lw->call('duplicate', $a->id)->call('addPanel', '2');
        $this->assertSame(5, $board->panels()->where('scene_number', '1')->count());
        $lw->call('remove', $a->id);
        $this->assertModelMissing($a);
        $lw->call('addPanel', '99')->assertStatus(422); // not in this sequence
    }

    public function test_sequence_settings_rename_and_change_scenes(): void
    {
        $board = $this->board();
        $other = app(StoryboardService::class)->createFromBreakdown($this->project, 'Sequence 02', ['2'], false);
        $lw = Livewire::test(Board::class, ['project' => $this->project, 'storyboard' => $other]);

        // Name must be unique per project
        $lw->call('openSettings')->set('name', 'Sequence 01')->call('saveSettings')->assertHasErrors('settings');
        $lw->set('sceneSelection', [])->set('name', 'Café')->call('saveSettings')->assertHasErrors('sceneSelection');

        // Rename + description + add scene 1 (scene order follows the breakdown, starter panels added first in order)
        $lw->set('name', 'Sequence 02 · Café')->set('description', 'The talk at the café.')->set('sceneSelection', ['2', '1'])->call('saveSettings')->assertHasNoErrors();
        $other->refresh();
        $this->assertSame('Sequence 02 · Café', $other->name);
        $this->assertSame('The talk at the café.', $other->description);
        $this->assertSame(['1', '2'], array_map('strval', $other->scene_numbers));
        $this->assertSame(4, $other->panels()->where('scene_number', '1')->count());
        $this->assertSame('1', (string) $other->panels()->first()->scene_number);

        // Remove scene 1 again: its panels go, the board reopens if it was approved
        $other->update(['status' => 'approved']);
        $lw->call('openSettings')->set('sceneSelection', ['2'])->call('saveSettings')->assertHasNoErrors();
        $this->assertSame(0, $other->panels()->where('scene_number', '1')->count());
        $this->assertSame('draft', $other->fresh()->status);
        $this->assertSame(['1', '2'], array_map('strval', $board->fresh()->scene_numbers)); // other board untouched
    }

    public function test_delete_storyboard_keeps_images_and_updates_stage(): void
    {
        $board = $this->board();
        $svc = app(StoryboardService::class);
        $panel = $board->panels()->first();
        $svc->quickSketch($panel, $this->user);
        $assetId = $panel->fresh()->asset_id;
        $second = $svc->createFromBreakdown($this->project, 'Sequence 02', ['1'], true);
        foreach ($second->panels()->get() as $p) {
            $svc->quickSketch($p, $this->user);
            $svc->setStatus($p->fresh(), 'approved');
        }
        $svc->approveBoard($second, $this->user);
        $this->assertSame('pending', $this->project->stages()->where('stage', 'storyboard')->value('status'));

        // Other users cannot delete
        $intruder = User::factory()->create();
        $this->actingAs($intruder);
        Livewire::test(Board::class, ['project' => $this->project, 'storyboard' => $board])->assertForbidden();
        $this->actingAs($this->user);

        Livewire::test(Board::class, ['project' => $this->project, 'storyboard' => $board])->call('deleteBoard')
            ->assertRedirect(route('storyboards.index', $this->project));
        $this->assertModelMissing($board);
        $this->assertSame(0, \App\Models\StoryboardPanel::where('storyboard_id', $board->id)->count());
        $this->assertDatabaseHas('assets', ['id' => $assetId]); // image kept in the library
        // Only the approved sequence is left, so the stage is approved
        $this->assertSame('approved', $this->project->stages()->where('stage', 'storyboard')->value('status'));
        $this->assertDatabaseHas('activities', ['action' => 'storyboard.deleted']);

        // Deleting the last one sets the stage back to pending; index suggests a free name
        $svc->deleteBoard($second);
        $this->assertSame('pending', $this->project->stages()->where('stage', 'storyboard')->value('status'));
        $this->assertSame('Sequence 01', Livewire::test(Index::class, ['project' => $this->project])->get('name'));
    }

    public function test_images_versions_quick_sketch_and_review_flow(): void
    {
        $board = $this->board();
        $panel = $board->panels()->first();
        $lw = Livewire::test(Panel::class, ['project' => $this->project, 'storyboard' => $board, 'panel' => $panel]);

        $lw->call('setStatus', 'approved')->assertHasErrors('status'); // no image yet
        $lw->call('sketch');
        $panel->refresh();
        $asset = $panel->asset;
        $this->assertSame('storyboard', $asset->context);
        $this->assertSame('SC01', $asset->scene_ref);
        $this->assertSame('SH01', $asset->shot_ref);
        $this->assertSame('03 Storyboards', $asset->folder->parent->name);
        [$w, $h] = getimagesizefromstring(Storage::disk('local')->get($asset->currentVersion->path));
        $this->assertGreaterThan(2, $w / ($h - 150)); // 2.39:1 project aspect

        // Upload replaces as a new version of the same asset
        $lw->set('upload', UploadedFile::fake()->image('drawing.png', 640, 270))->call('uploadImage')->assertHasNoErrors();
        $this->assertSame(2, $asset->versions()->count());
        $lw->set('upload', UploadedFile::fake()->create('x.pdf', 3, 'application/pdf'))->call('uploadImage')->assertHasErrors('upload');

        // Approve: panel and asset approved; approved version pinned
        $lw->call('setStatus', 'approved')->assertHasNoErrors();
        $this->assertSame('approved', $panel->fresh()->status);
        $this->assertSame('approved', $asset->fresh()->status);
        $this->assertSame($asset->fresh()->current_version_id, $asset->fresh()->approved_version_id);

        // Changing the shot sends it back to review
        $lw->set('form.framing', 'cu')->call('save')->assertHasNoErrors();
        $this->assertSame('under_review', $panel->fresh()->status);

        // Revert to v1
        $v1 = $asset->versions()->where('version', 1)->first();
        $lw->call('useVersion', $v1->id);
        $this->assertSame($v1->id, $asset->fresh()->current_version_id);
    }

    public function test_storyboard_approval_requires_all_panels_and_approves_stage(): void
    {
        $board = $this->board();
        $lw = Livewire::test(Board::class, ['project' => $this->project, 'storyboard' => $board]);
        $lw->call('approveBoard')->assertHasErrors('approve');
        $lw->call('sketchMissing');
        $this->assertSame(0, $board->panels()->whereNull('asset_id')->count());
        $this->assertNotEmpty($lw->viewData('animatic'));

        foreach ($board->panels()->get() as $p) {
            app(StoryboardService::class)->setStatus($p, 'approved');
        }
        $lw->call('approveBoard')->assertHasNoErrors();
        $this->assertSame('approved', $board->fresh()->status);
        $this->assertSame('approved', $this->project->stages()->where('stage', 'storyboard')->value('status'));

        // Editing any panel reopens the storyboard and the stage
        Livewire::test(Panel::class, ['project' => $this->project, 'storyboard' => $board, 'panel' => $board->panels()->first()])
            ->set('form.action', 'Changed action')->set('form.movement', 'pan')->call('save');
        $this->assertSame('draft', $board->fresh()->status);
        $this->assertSame('pending', $this->project->stages()->where('stage', 'storyboard')->value('status'));
    }

    public function test_ai_frame_uses_approved_character_images_and_becomes_new_version(): void
    {
        config(['cgstudio.ai.enabled' => true, 'cgstudio.ai.fal.key' => 'k']);
        $png = UploadedFile::fake()->image('o.png', 64, 27)->getContent();
        Http::fake([
            'queue.fal.run/fal-ai/flux-2-pro/edit' => Http::response(['request_id' => 'r9', 'status_url' => 'https://queue.fal.run/fal-ai/flux-2-pro/requests/r9/status',
                'response_url' => 'https://queue.fal.run/fal-ai/flux-2-pro/requests/r9', 'cancel_url' => null]),
            'queue.fal.run/fal-ai/flux-2-pro/requests/r9/status' => Http::response(['status' => 'COMPLETED']),
            'queue.fal.run/fal-ai/flux-2-pro/requests/r9' => Http::response(['images' => [['url' => 'https://v3b.fal.media/files/b/x/o.png', 'content_type' => 'image/png']]]),
            'v3b.fal.media/*' => Http::response($png, 200),
        ]);

        // Approve Maya's look so her main image is an approved reference
        app(CharacterService::class)->importFromAnalysis($this->project);
        $maya = $this->project->characters()->where('name', 'Maya')->first();
        $cl = Livewire::test(CharacterShow::class, ['project' => $this->project, 'character' => $maya]);
        $cl->set('upload', UploadedFile::fake()->image('maya.png', 300, 400))->set('uploadRole', 'portrait_front')->call('uploadReference');
        $cl->call('approveLook', $maya->looks()->first()->id);
        $mayaAsset = $maya->references()->first()->asset_id;

        $board = $this->board();
        $panel = $board->panels()->where('framing', 'mcu')->first(); // MAYA coverage
        $lw = Livewire::test(Panel::class, ['project' => $this->project, 'storyboard' => $board, 'panel' => $panel]);
        $lw->call('sketch')->call('generate')->assertHasNoErrors();

        $gen = AiGeneration::where('purpose', 'storyboard_panel')->first();
        $this->assertSame('completed', $gen->status, (string) $gen->error);
        $this->assertSame([$mayaAsset], $gen->reference_asset_ids);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'flux-2-pro/edit') && str_contains($r['prompt'], 'Medium close-up') && count($r['image_urls']) === 1
            && $r['image_size'] === ['width' => 1434, 'height' => 600]);
        $asset = $panel->fresh()->asset;
        $this->assertSame(2, $asset->versions()->count()); // sketch v1 + AI v2
        $this->assertContains('ai-generated', $asset->tags);
        $this->assertSame('draft', $panel->fresh()->status);
        $this->assertTrue($asset->outgoingLinks()->where('linked_asset_id', $mayaAsset)->exists()); // linked to character image
    }

    public function test_ai_frame_blocked_when_fal_not_configured_and_other_users_blocked(): void
    {
        $board = $this->board();
        $panel = $board->panels()->first();
        Livewire::test(Panel::class, ['project' => $this->project, 'storyboard' => $board, 'panel' => $panel])->call('generate')->assertHasErrors('generate');
        $this->assertSame(0, AiGeneration::count());

        $this->actingAs(User::factory()->create());
        $this->get(route('storyboards.index', $this->project))->assertForbidden();
        $this->get(route('storyboards.board', [$this->project, $board]))->assertForbidden();
        $this->get(route('storyboards.panel', [$this->project, $board, $panel]))->assertForbidden();
        $this->get(route('storyboards.reference', [$this->project, $board, $panel]))->assertForbidden();
    }
}
