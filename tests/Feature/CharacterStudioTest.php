<?php

namespace Tests\Feature;

use App\Livewire\Characters\Index;
use App\Livewire\Characters\Show;
use App\Livewire\Screenplay\Index as ScreenplayIndex;
use App\Livewire\Screenplay\Workspace;
use App\Models\AiGeneration;
use App\Models\Character;
use App\Models\Project;
use App\Models\ScreenplayAnalysis;
use App\Models\User;
use App\Services\AssetService;
use App\Services\Characters\CharacterService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class CharacterStudioTest extends TestCase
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
        $this->project = $this->user->projects()->create(['title' => 'Harbour', 'type' => 'short_film', 'duration_minutes' => 8]);
    }

    /** Upload + analyse + approve a small screenplay so characters can be imported. */
    private function approvedBreakdown(): ScreenplayAnalysis
    {
        $path = tempnam(sys_get_temp_dir(), 'sp');
        file_put_contents($path, "EXT. HARBOUR - DUSK\n\nMAYA (30s), in a blue wool coat, holds a LETTER.\n\nMAYA\nNothing here has changed.\n\nELI\nExcept us.\n\nINT. CAFE - NIGHT\n\nMaya waits.\n\nMAYA\nWhy now?\n");
        $sp = app(AssetService::class)->createFromUpload($this->project, $this->project->folders()->where('code', 'SCR')->first(), new UploadedFile($path, 'Harbour.fountain', null, null, true), $this->user);
        Livewire::test(ScreenplayIndex::class, ['project' => $this->project])->call('configure', $sp->id)->call('startAnalysis');
        $analysis = ScreenplayAnalysis::latest('id')->first();
        Livewire::test(Workspace::class, ['project' => $this->project, 'analysis' => $analysis])->call('approve');

        return $analysis->fresh();
    }

    private function image(string $name = 'maya.png'): UploadedFile
    {
        return UploadedFile::fake()->image($name, 300, 400);
    }

    public function test_import_from_breakdown_creates_characters_looks_folders_and_links_existing_images(): void
    {
        $this->approvedBreakdown();
        // An image already tagged with Maya in the project gets linked automatically.
        $chr = $this->project->folders()->where('code', 'CHR')->first();
        $existing = app(AssetService::class)->createFromUpload($this->project, $chr, UploadedFile::fake()->image('Maya portrait.png'), $this->user);
        $existing->update(['character_ref' => 'Maya']);

        Livewire::test(Index::class, ['project' => $this->project])->call('importFromBreakdown')->assertHasNoErrors();

        $maya = $this->project->characters()->where('name', 'Maya')->first();
        $this->assertNotNull($maya);
        $this->assertSame('lead', $maya->role);
        $this->assertStringContainsString('blue wool coat', $maya->description);
        $this->assertTrue($this->project->characters()->where('name', 'Eli')->exists());
        $this->assertSame('Maya', $maya->folder->name);
        $look = $maya->looks()->first();
        $this->assertTrue($look->is_default);
        $this->assertSame(['1', '2'], $look->scenes);
        $ref = $maya->references()->first();
        $this->assertSame($existing->id, $ref->asset_id);
        $this->assertSame('portrait_front', $ref->role);
        $this->assertTrue($ref->is_primary);
        $this->assertCount(2, $maya->scenes());

        // Import is idempotent
        Livewire::test(Index::class, ['project' => $this->project])->call('importFromBreakdown');
        $this->assertSame(2, $this->project->characters()->count());
    }

    public function test_manual_character_profile_references_consent_and_looks(): void
    {
        Livewire::test(Index::class, ['project' => $this->project])->set('newName', 'harbour master')->set('newRole', 'minor')->call('create');
        $c = $this->project->characters()->first();
        $this->assertSame('Harbour Master', $c->name);

        $lw = Livewire::test(Show::class, ['project' => $this->project, 'character' => $c]);
        foreach (['profile', 'references', 'looks', 'continuity', 'generate', 'approve'] as $tab) {
            $lw->set('tab', $tab)->assertOk();
        }
        $lw->set('profile.age_range', '60s')->set('profile.appearance', 'Weathered face, grey beard')->call('saveProfile')->assertHasNoErrors();
        $this->assertSame('60s', $c->fresh()->age_range);

        // Upload a portrait → stored in the character folder, becomes the main image
        $lw->set('tab', 'references')->set('uploadRole', 'portrait_front')->set('upload', $this->image())->call('uploadReference')->assertHasNoErrors();
        $ref = $c->references()->first();
        $this->assertTrue($ref->is_primary);
        $this->assertSame($c->fresh()->folder_id, $ref->asset->folder_id);
        $this->assertSame('character', $ref->asset->context);

        // A real person's photo needs permission
        $lw->set('uploadRole', 'user_photo')->set('upload', $this->image('actor.png'))->set('consent', false)->call('uploadReference')->assertHasErrors('upload');
        $lw->set('upload', $this->image('actor.png'))->set('consent', true)->call('uploadReference')->assertHasNoErrors();
        $this->assertNotNull($c->references()->where('role', 'user_photo')->first()->consent_confirmed_at);

        // Non-image is refused
        $lw->set('uploadRole', 'wardrobe')->set('upload', UploadedFile::fake()->create('notes.pdf', 5, 'application/pdf'))->call('uploadReference')->assertHasErrors('upload');

        // New look, reference moved to it, made main, approved
        $lw->set('tab', 'looks')->call('startLook')->set('look.name', 'Storm gear')->set('look.wardrobe', 'Yellow oilskin coat')->call('saveLook')->assertHasNoErrors();
        $storm = $c->looks()->where('name', 'Storm gear')->first();
        $lw->call('approveLook', $storm->id)->assertHasErrors('looks'); // no image yet
        $actor = $c->references()->where('role', 'user_photo')->first();
        $lw->call('updateReference', $actor->id, 'look', $storm->id)->call('updateReference', $actor->id, 'primary');
        $lw->call('approveLook', $storm->id)->assertHasNoErrors();
        $this->assertSame('approved', $storm->fresh()->status);
        $this->assertSame('approved', $actor->asset->fresh()->status);

        // Unlink keeps the asset
        $lw->call('removeReference', $actor->id);
        $this->assertModelExists($actor->asset);
        $this->assertModelMissing($actor);
    }

    public function test_character_approval_requires_approved_default_look_and_feeds_later_modules(): void
    {
        $this->approvedBreakdown();
        Livewire::test(Index::class, ['project' => $this->project])->call('importFromBreakdown');
        $maya = $this->project->characters()->where('name', 'Maya')->first();
        $lw = Livewire::test(Show::class, ['project' => $this->project, 'character' => $maya]);

        $lw->call('setStatus', 'approved')->assertHasErrors('approve');
        $this->assertSame([], $maya->approvedReferences()->all());

        $lw->set('upload', $this->image())->set('uploadRole', 'portrait_front')->call('uploadReference');
        $default = $maya->looks()->where('is_default', true)->first();
        $lw->call('approveLook', $default->id)->call('setStatus', 'approved')->assertHasNoErrors();
        $this->assertSame('approved', $maya->fresh()->status);
        $this->assertCount(1, $maya->approvedReferences());

        // Continuity: second look assigned to scene 2 but not approved → flagged
        $lw->call('startLook')->set('look.name', 'Café night')->call('saveLook');
        $cafe = $maya->looks()->where('name', 'Café night')->first();
        $lw->call('assignLook', '2', (string) $cafe->id);
        // V1.41.2 AM-035: replacing the look already used in scene 2 lists it and needs confirmation.
        $this->assertSame('2', $lw->get('pendingAssign')['affected'][0]['key'] ?? null);
        $lw->call('confirmAssign');
        $rows = app(CharacterService::class)->continuity($maya->fresh());
        $this->assertNull($rows[0]['issue']);
        $this->assertSame('Look not approved yet', $rows[1]['issue']);

        // Editing the profile of an approved character sends it back to review
        $lw->set('profile.appearance', 'Changed')->call('saveProfile');
        $this->assertSame('under_review', $maya->fresh()->status);
    }

    public function test_ai_generation_is_blocked_until_configured_and_price_confirmed(): void
    {
        $c = app(CharacterService::class)->create($this->project, 'Maya', 'lead');
        $lw = Livewire::test(Show::class, ['project' => $this->project, 'character' => $c])->set('tab', 'generate')
            ->set('gen.model', 'fal-ai/flux-2-pro')->call('generate')->assertHasErrors('generate');
        $this->assertSame(0, AiGeneration::count());

        config(['cgstudio.ai.enabled' => true, 'cgstudio.ai.fal.key' => 'test-key', 'cgstudio.ai.models.fal-ai/flux-2-pro.price' => null]);
        $lw->call('generate')->assertHasErrors('generate'); // no price set
        $this->assertSame(0, AiGeneration::count());
    }

    public function test_ai_generation_submits_to_fal_polls_and_saves_draft_references(): void
    {
        config([
            'cgstudio.ai.enabled' => true, 'cgstudio.ai.fal.key' => 'test-key',
        ]);
        $png = UploadedFile::fake()->image('out.png', 64, 64)->getContent();
        Http::fake([
            'queue.fal.run/fal-ai/flux-2-pro/edit' => Http::response(['request_id' => 'req-1', 'status_url' => 'https://queue.fal.run/fal-ai/flux-2-pro/requests/req-1/status',
                'response_url' => 'https://queue.fal.run/fal-ai/flux-2-pro/requests/req-1', 'cancel_url' => 'https://queue.fal.run/fal-ai/flux-2-pro/requests/req-1/cancel']),
            'queue.fal.run/fal-ai/flux-2-pro/requests/req-1/status' => Http::sequence()->push(['status' => 'IN_PROGRESS'])->push(['status' => 'COMPLETED']),
            'queue.fal.run/fal-ai/flux-2-pro/requests/req-1' => Http::response(['images' => [['url' => 'https://v3b.fal.media/files/b/x/out.png', 'content_type' => 'image/png']], 'seed' => 7]),
            'v3b.fal.media/*' => Http::response($png, 200, ['Content-Type' => 'image/png']),
        ]);

        $c = app(CharacterService::class)->create($this->project, 'Maya', 'lead');
        $lw = Livewire::test(Show::class, ['project' => $this->project, 'character' => $c]);
        $lw->set('upload', $this->image())->set('uploadRole', 'portrait_front')->call('uploadReference');
        $ref = $c->references()->first();

        $lw->set('tab', 'generate')->set('gen.model', 'fal-ai/flux-2-pro/edit')->set('gen.view', 'three_quarter')
            ->set('gen.variations', 1)->set('gen.refs', [(string) $ref->asset_id])->call('generate')->assertHasNoErrors();

        $gen = AiGeneration::first();
        $this->assertSame('completed', $gen->status, (string) $gen->error);
        $this->assertSame('req-1', $gen->provider_request_id);
        $this->assertEqualsWithDelta(0.045, $gen->estimated_cost, 0.0001); // $0.03 first megapixel + $0.015 for the reference image
        Http::assertSent(fn ($r) => $r->url() === 'https://queue.fal.run/fal-ai/flux-2-pro/edit'
            && $r->hasHeader('Authorization', 'Key test-key')
            && str_starts_with($r['image_urls'][0], 'data:image/jpeg;base64,')
            && str_contains($r['prompt'], 'three-quarter view'));

        $aiRef = $c->references()->where('source', 'ai')->first();
        $this->assertSame('three_quarter', $aiRef->role);
        $this->assertSame('draft', $aiRef->asset->status); // must be reviewed
        $this->assertContains('ai-generated', $aiRef->asset->tags);
        Storage::disk('local')->assertExists($aiRef->asset->currentVersion->path);
    }

    public function test_fal_errors_are_recorded_without_creating_assets(): void
    {
        config(['cgstudio.ai.enabled' => true, 'cgstudio.ai.fal.key' => 'bad']);
        Http::fake(['queue.fal.run/*' => Http::response(['detail' => 'Invalid key'], 401)]);
        $c = app(CharacterService::class)->create($this->project, 'Eli', 'supporting');
        Livewire::test(Show::class, ['project' => $this->project, 'character' => $c])->set('tab', 'generate')
            ->set('gen.model', 'fal-ai/flux-2-pro')->set('gen.variations', 1)->call('generate')->assertHasNoErrors();

        $gen = AiGeneration::first();
        $this->assertSame('failed', $gen->status);
        $this->assertStringContainsString('Check FAL_KEY', $gen->error);
        $this->assertSame(0, $c->references()->count());
    }

    public function test_other_users_cannot_access_characters(): void
    {
        $c = app(CharacterService::class)->create($this->project, 'Maya', 'lead');
        $this->get(route('characters.index', $this->project))->assertOk()->assertSee('Maya');
        $this->get(route('characters.show', [$this->project, $c]))->assertOk();

        $this->actingAs(User::factory()->create());
        $this->get(route('characters.index', $this->project))->assertForbidden();
        $this->get(route('characters.show', [$this->project, $c]))->assertForbidden();
    }
}
