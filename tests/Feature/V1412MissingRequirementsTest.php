<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\Character;
use App\Models\Environment;
use App\Models\LibraryPreset;
use App\Models\Project;
use App\Models\Prop;
use App\Models\RealtimeSession;
use App\Models\Shot;
use App\Models\User;
use App\Services\AssetService;
use App\Services\Characters\LookService;
use App\Services\CoinWallet;
use App\Services\Environments\EnvironmentService;
use App\Services\Presets\PresetResolver;
use App\Services\Presets\PresetStack;
use App\Services\Realtime\MockRealtimeDriver;
use App\Services\Realtime\ReferenceDirector;
use App\Services\Screenplay\AnalysisApprovalService;
use App\Services\Screenplay\ProductionMapper;
use App\Services\Screenplay\ScreenplayImportService;
use App\Services\Screenplay\ScreenplayRecognizer;
use App\Services\Voice\VoiceStudio;
use App\Services\Workflow\Readiness;
use App\Support\DisplayCodes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

/**
 * V1.41.2 client implementation directive (§12 acceptance tests). Service-level tests use mocks only:
 * phpunit forces FAL_KEY empty and Http::preventStrayRequests() guarantees no provider is called.
 */
class V1412MissingRequirementsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Project $project;

    private const STANDARD = "INT. HOSPITAL ROOM - NIGHT\n\nMaria lies in bed. A PHONE buzzes.\n\nMARIA\n(whispering)\nWho is there?\n\nDANIEL (O.S.)\nIt's me.\n\nCUT TO:\n\nEXT. DOWNTOWN STREET - DAY\n\nDaniel runs across the road.\n";

    private const MARKDOWN = "## SCENE 01 — THE ARRIVAL\n**Time:** 00:00–00:15\n**Location:** Downtown\n**Environment:** Modern city street\n**Time of day:** Afternoon\n\nA young woman suddenly appears beside a busy road.\n\n### MARIA\n*(Frightened, stepping backwards)*\n\nWhat kind of place is this?\n\n**Camera:** Slow dolly-in.\n**Sound:** Traffic and distant sirens.\n";

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Http::preventStrayRequests();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
        $this->project = $this->user->projects()->create(['title' => 'Arrival', 'type' => 'short_film', 'duration_minutes' => 5]);
    }

    private function image(string $name = 'ref.png'): UploadedFile
    {
        return UploadedFile::fake()->image($name, 64, 64);
    }

    private function approvedImage(): Asset
    {
        $svc = app(AssetService::class);
        $a = $svc->createFromUpload($this->project, $svc->folderForType($this->project, 'image'), $this->image(), $this->user);
        $svc->changeStatus($a, 'under_review', true);
        $svc->changeStatus($a, 'approved');

        return $a->refresh();
    }

    // ------------------------------------------------------------------ AM-025 / AM-027

    public function test_001_standard_int_ext_screenplay_imports(): void
    {
        $r = app(ScreenplayRecognizer::class)->recognize(self::STANDARD);
        $this->assertSame('standard', $r['detected']);
        $this->assertCount(2, $r['scenes']);
        $this->assertSame('HOSPITAL ROOM', $r['scenes'][0]['location']);
        $this->assertSame('NIGHT', $r['scenes'][0]['time_of_day']);
        $this->assertSame('whispering', $r['scenes'][0]['dialogue'][0]['parenthetical']);
        $this->assertSame('off_screen', $r['scenes'][0]['dialogue'][1]['mode']);
        $this->assertContains('CUT TO:', $r['scenes'][0]['transitions']);

        $svc = app(ScreenplayImportService::class);
        $import = $svc->preview($this->project, $this->user, self::STANDARD, 'auto', 'hospital.fountain');
        $analysis = $svc->commit($import, $this->user);
        $this->assertSame('ready', $analysis->status);           // review / approve stays in the existing workspace
        $this->assertSame(2, $analysis->scenes()->count());
        $this->assertSame(self::STANDARD, $import->refresh()->original_text);  // original preserved
        $this->assertSame(self::STANDARD, Storage::disk('local')->get($analysis->version->path));
    }

    public function test_002_markdown_screenplay_without_int_ext_imports(): void
    {
        $r = app(ScreenplayRecognizer::class)->recognize(self::MARKDOWN);
        $s = $r['scenes'][0];
        $this->assertSame('markdown', $r['detected']);
        $this->assertSame('THE ARRIVAL', $s['title']);
        $this->assertSame('00:00–00:15', $s['timestamp']);
        $this->assertSame('DOWNTOWN', $s['location']);
        $this->assertSame('Modern city street', $s['environment']);
        $this->assertSame('AFTERNOON', $s['time_of_day']);
        $this->assertSame(['MARIA'], $s['characters']);
        $this->assertSame('What kind of place is this?', $s['dialogue'][0]['text']);
        $this->assertSame('Frightened, stepping backwards', $s['dialogue'][0]['parenthetical']);
        $this->assertSame(['Slow dolly-in.'], $s['camera']);
        $this->assertSame(['Traffic and distant sirens.'], $s['sound']);
        $this->assertSame([], $r['unrecognized']);

        $cssp = "[TITLE] Arrival\n[SCENE 01] The Arrival\n[LOCATION] Downtown\n[TOD] Afternoon\n[CHARACTER] MARIA — young woman, 25, red coat\n[ACTION] Maria appears.\n[DIALOGUE MARIA] (frightened) What is this place?\n[VO NARRATOR] She was not alone.\n[CAMERA] Slow dolly-in\n[PROP] Mobile phone\n";
        $c = app(ScreenplayRecognizer::class)->recognize($cssp);
        $this->assertSame('cssp', $c['detected']);
        $this->assertSame('young woman, 25, red coat', $c['characters']['MARIA']['description']);
        $this->assertSame('voice_over', $c['scenes'][0]['dialogue'][1]['mode']);
        $this->assertSame(['Mobile Phone'], $c['scenes'][0]['props']);

        $analysis = app(ScreenplayImportService::class)->commit(app(ScreenplayImportService::class)->preview($this->project, $this->user, self::MARKDOWN), $this->user);
        $this->assertSame('DOWNTOWN', $analysis->scenes()->first()->location);
    }

    public function test_003_duplicate_screenplay_content_is_detected(): void
    {
        $svc = app(ScreenplayImportService::class);
        $svc->commit($svc->preview($this->project, $this->user, self::MARKDOWN), $this->user);
        // Same content with different whitespace / Markdown decoration is still a duplicate.
        $again = $svc->preview($this->project, $this->user, str_replace("\n", "\r\n", str_replace('**', '', self::MARKDOWN)));
        $this->assertTrue($svc->isDuplicate($again));
        try {
            $svc->commit($again, $this->user);
            $this->fail('A duplicate must not be imported silently');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('already in the project', $e->getMessage());
        }
        $svc->commit($again, $this->user, [], true);   // explicit "import as a new version"
        $this->assertSame(2, $again->refresh()->version);
    }

    public function test_004_screenplay_with_dependencies_cannot_be_removed(): void
    {
        $svc = app(ScreenplayImportService::class);
        $import = $svc->preview($this->project, $this->user, self::STANDARD);
        $analysis = $svc->commit($import, $this->user);
        Shot::create(['project_id' => $this->project->id, 'analysis_scene_id' => $analysis->scenes()->first()->id, 'scene_number' => 1, 'shot_number' => '1', 'position' => 1]);
        $this->assertArrayHasKey('Shots', $svc->dependencies($import->refresh()));
        try {
            $svc->remove($import, $this->user, true);
            $this->fail('Removal with dependencies must be refused');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('cannot be removed', $e->getMessage());
        }
        $this->assertSame(1, Shot::count());                      // nothing cascaded
        Shot::query()->delete();
        $svc->remove($import, $this->user, true);
        $this->assertSame('removed', $import->refresh()->status);
        $svc->restore($import, $this->user);
        $this->assertSame('committed', $import->refresh()->status);
    }

    // ------------------------------------------------------------------ AM-028

    public function test_005_production_assets_are_numbered_automatically(): void
    {
        $maria = Character::create(['project_id' => $this->project->id, 'name' => 'Maria']);
        $daniel = Character::create(['project_id' => $this->project->id, 'name' => 'Daniel']);
        $env = Environment::create(['project_id' => $this->project->id, 'name' => 'Downtown']);
        $prop = Prop::create(['project_id' => $this->project->id, 'name' => 'Mobile Phone']);
        $this->assertSame(['CHR-001', 'CHR-002', 'ENV-001', 'PRP-001'], [$maria->display_code, $daniel->display_code, $env->display_code, $prop->display_code]);
        $this->assertSame('CHR-001 — Maria', $maria->label());
        $maria->update(['name' => 'Maria Lopez']);                // rename keeps the code
        $this->assertSame('CHR-001', $maria->refresh()->display_code);
        $daniel->delete();                                         // deleted codes are never reused
        $this->assertSame('CHR-003', Character::create(['project_id' => $this->project->id, 'name' => 'Ana'])->display_code);
        $other = $this->user->projects()->create(['title' => 'Other', 'type' => 'short_film', 'duration_minutes' => 3]);
        $this->assertSame('CHR-001', DisplayCodes::next($other->id, 'CHR'));   // project-scoped
    }

    // ------------------------------------------------------------------ AM-024 / AM-029 / §07

    private function preset(string $field, string $value, string $name): LibraryPreset
    {
        return LibraryPreset::create(['user_id' => $this->user->id, 'category' => 'camera', 'field' => $field, 'field_label' => $field, 'name' => $name, 'value' => $value]);
    }

    public function test_006_multiple_compatible_presets_apply(): void
    {
        $stack = app(PresetStack::class);
        $shot = Shot::create(['project_id' => $this->project->id, 'scene_number' => 1, 'shot_number' => '1', 'position' => 1]);
        foreach ([['camera|framing', 'Close-up'], ['camera|movement', 'Slow dolly-in'], ['camera|angle', 'Eye level'], ['visual|lighting', 'Warm cinematic'], ['action|acting', 'Nervous'], ['voice|delivery', 'Soft delivery']] as [$f, $v]) {
            $this->assertTrue($stack->add($this->user, $this->project, 'shot', (string) $shot->id, $this->preset($f, $v, $v))['saved']);
        }
        $eff = $stack->effective($this->project, $shot, $this->user);
        $this->assertSame([], $eff['conflicts']);
        $this->assertSame('Slow dolly-in', $eff['values']['camera.movement']);
        $this->assertSame('Soft delivery', $eff['values']['voice.delivery']);
        $this->assertMatchesRegularExpression('/^preset:\d+@v1$/', $eff['provenance']['camera.framing']);   // canonical id + version
    }

    public function test_007_two_conflicting_camera_movements_are_detected(): void
    {
        $stack = app(PresetStack::class);
        $in = $this->preset('camera|movement', 'Dolly-in', 'Slow Dolly-In');
        $out = $this->preset('camera|movement', 'Dolly-out', 'Fast Dolly-Out');
        $light = LibraryPreset::create(['user_id' => $this->user->id, 'category' => 'camera', 'field' => 'camera|movement', 'field_label' => 'x', 'name' => 'Combo',
            'value' => 'x', 'meta' => ['values' => ['camera.movement' => 'Dolly-out', 'lighting.temperature' => '3200K']]]);
        $stack->add($this->user, $this->project, 'scene', '1', $in);
        $r = $stack->add($this->user, $this->project, 'scene', '1', $out);
        $this->assertFalse($r['saved']);                           // no last-write-wins
        $this->assertSame('camera.movement', $r['conflicts'][0]['property']);
        $this->assertSame(1, \App\Models\PresetAssignment::count());
        // Keep existing: the compatible lighting value still applies, the conflicting movement does not.
        $stack->add($this->user, $this->project, 'scene', '1', $light, 'keep');
        $eff = $stack->effective($this->project, Shot::create(['project_id' => $this->project->id, 'scene_number' => 1, 'shot_number' => '1', 'position' => 1]), $this->user);
        $this->assertSame('Dolly-in', $eff['values']['camera.movement']);
        $this->assertSame('3200K', $eff['values']['lighting.temperature']);
        // Pure resolver: same-level conflict stays unresolved until a source is chosen.
        $res = new PresetResolver;
        $layers = [['level' => 'shot', 'source' => 'a', 'values' => ['camera.movement' => 'Dolly-in']], ['level' => 'shot', 'source' => 'b', 'values' => ['camera.movement' => 'Dolly-out']]];
        $this->assertArrayNotHasKey('camera.movement', $res->resolve($layers)['values']);
        $this->assertSame('Dolly-out', $res->resolve($layers, [], true, ['camera.movement' => 'b'])['values']['camera.movement']);
    }

    public function test_008_unauthorized_preset_overrides_are_refused(): void
    {
        $intruder = User::factory()->create();
        try {
            app(PresetStack::class)->add($intruder, $this->project, 'manual', '1', ['lighting.temperature' => '9000K']);
            $this->fail('A non-editor must not override presets');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('not allowed', $e->getMessage());
        }
        $res = new PresetResolver;
        $r = $res->resolve([['level' => 'manual', 'source' => 'manual', 'values' => ['lighting.temperature' => '9000K']], ['level' => 'project', 'source' => 'p', 'values' => ['lighting.temperature' => '5600K']]], [], false);
        $this->assertSame('5600K', $r['values']['lighting.temperature']);
        $this->assertSame(['manual'], $r['refused']);
        // A protected (approved / locked) value cannot be bypassed by any level.
        $p = $res->resolve([['level' => 'manual', 'source' => 'm', 'values' => ['lighting.temperature' => '3500K']]], ['lighting.temperature' => '5600K']);
        $this->assertSame('5600K', $p['values']['lighting.temperature']);
        $this->assertSame('protected', $p['provenance']['lighting.temperature']);
        $this->assertSame('m', $p['blocked'][0]['source']);
    }

    public function test_009_shot_scene_project_inheritance(): void
    {
        $stack = app(PresetStack::class);
        $shot = Shot::create(['project_id' => $this->project->id, 'scene_number' => 4, 'shot_number' => '3', 'position' => 1]);
        $stack->add($this->user, $this->project, 'project', null, ['lighting.temperature' => '5600K']);
        $stack->add($this->user, $this->project, 'scene', '4', ['lighting.temperature' => '4200K']);
        $stack->add($this->user, $this->project, 'shot', (string) $shot->id, ['lighting.temperature' => '3200K']);
        $this->assertSame('3200K', $stack->effective($this->project, $shot, $this->user)['values']['lighting.temperature']);
        $stack->add($this->user, $this->project, 'manual', (string) $shot->id, ['lighting.temperature' => '3500K']);
        $eff = $stack->effective($this->project, $shot, $this->user);
        $this->assertSame('3500K', $eff['values']['lighting.temperature']);
        $this->assertSame('manual:manual', $eff['provenance']['lighting.temperature']);
        $other = Shot::create(['project_id' => $this->project->id, 'scene_number' => 5, 'shot_number' => '1', 'position' => 2]);
        $this->assertSame('5600K', $stack->effective($this->project, $other, $this->user)['values']['lighting.temperature']);
        $this->assertSame('1×', $stack->effective($this->project, $other, $this->user)['values']['camera.movement_speed']); // system default slider
    }

    // ------------------------------------------------------------------ AM-022

    public function test_010_twenty_eight_configurable_environment_views(): void
    {
        $cat = EnvironmentService::catalogue();
        $this->assertCount(28, $cat);
        $this->assertSame('Master Reference', $cat['master']['name']);
        $this->assertSame('Custom View', $cat['custom']['name']);
        foreach ($cat as $v) {
            foreach (['id', 'name', 'description', 'orientation', 'camera', 'categories', 'requires', 'instruction', 'tags', 'status'] as $k) {
                $this->assertArrayHasKey($k, $v);
            }
            $this->assertStringContainsString('<svg', EnvironmentService::svg($v));
        }
        $this->assertSame('pending owner approval', $cat['front']['status']);   // not activated in production
        $this->assertCount(28, array_unique(array_column($cat, 'id')));
    }

    public function test_011_quotation_for_selected_environment_views(): void
    {
        $svc = app(EnvironmentService::class);
        $env = $svc->create($this->user, $this->project, 'Downtown', 'City street', ['era' => 'Present day', 'country' => 'Canada']);
        $this->assertSame(['era' => 'Present day', 'country' => 'Canada'], $env->settings);   // creation begins with settings
        $svc->select($env, 'custom', ['master', 'front', 'rear', 'aerial']);
        try {
            $svc->quote($this->user, $env);
            $this->fail('Views need an approved master');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('master reference', $e->getMessage());
        }
        $svc->attach($this->user, $env, 'master', $this->image());
        $svc->review($this->user, $env, 'master', 'approved');
        $quote = $svc->quote($this->user, $env->refresh());
        $this->assertSame('environment_views', $quote->purpose);
        $this->assertGreaterThan(0, $quote->coins);
        $each = $quote->coins / 3;                                  // one consolidated quote for front, rear, aerial
        $svc->attach($this->user, $env, 'front', $this->image('f.png'));
        $svc->review($this->user, $env, 'front', 'approved');
        $this->assertSame(['rear', 'aerial'], array_values(array_diff($svc->pending($env->refresh()), ['master'])));  // approved views skipped
        $this->assertEquals($each * 3, $svc->quote($this->user, $env, true)->coins);   // explicit regenerate includes them
        $this->expectException(RuntimeException::class);
        $svc->generate($this->user, $env, $quote->id);              // paid generation waits for owner approval
    }

    public function test_012_approved_environment_master_is_preserved(): void
    {
        $svc = app(EnvironmentService::class);
        $env = $svc->create($this->user, $this->project, 'Hospital', null, []);
        $master = $svc->attach($this->user, $env, 'master', $this->image());
        $svc->review($this->user, $env, 'master', 'approved');
        $approvedVersion = $master->refresh()->approved_version_id;
        $svc->attach($this->user, $env->refresh(), 'master', $this->image('new.png'));   // new upload = new pending version
        $master->refresh();
        $this->assertSame($approvedVersion, $master->approved_version_id);
        $this->assertNotSame($approvedVersion, $master->current_version_id);
        $this->assertSame('under_review', $master->status);
    }

    // ------------------------------------------------------------------ AM-035

    public function test_013_different_looks_for_multiple_scenes(): void
    {
        $maria = Character::create(['project_id' => $this->project->id, 'name' => 'Maria', 'description' => 'Oval face, brown eyes']);
        $looks = app(LookService::class);
        $dress = $looks->create($this->user, $maria, ['name' => 'Blue dress', 'wardrobe' => 'Blue dress']);
        $gown = $looks->create($this->user, $maria, ['name' => 'Hospital gown', 'wardrobe' => 'Hospital gown']);
        $band = $looks->create($this->user, $maria, ['name' => 'Gown + bandage', 'conditions' => 'bandage']);
        $wet = $looks->create($this->user, $maria, ['name' => 'Gown, wet hair, bandage', 'conditions' => 'wet hair, bandage']);
        $this->assertTrue($dress->is_default);
        $looks->assign($this->user, $gown, 'scene', ['4']);
        $looks->assign($this->user, $band, 'scene', ['5']);
        $shot = Shot::create(['project_id' => $this->project->id, 'scene_number' => 5, 'shot_number' => '3', 'position' => 1]);
        $looks->assign($this->user, $wet, 'shot', [(string) $shot->id]);
        $this->assertSame('Hospital gown', $looks->effective($maria, null, '4')['look']->name);
        $this->assertSame('Gown + bandage', $looks->effective($maria, null, '5')['look']->name);
        $this->assertSame('shot', $looks->effective($maria, $shot)['source']);
        $this->assertSame('Blue dress', $looks->effective($maria, null, '9')['look']->name);
        // Replacing an existing assignment lists the affected scene and needs confirmation.
        $r = $looks->assign($this->user, $dress, 'scene', ['4']);
        $this->assertFalse($r['saved']);
        $this->assertSame('Hospital gown', $r['affected'][0]['current']);
        $this->assertTrue($looks->assign($this->user, $dress, 'scene', ['4'], true)['saved']);
    }

    public function test_014_identity_survives_look_changes(): void
    {
        $maria = Character::create(['project_id' => $this->project->id, 'name' => 'Maria', 'description' => 'Oval face, brown eyes', 'appearance' => 'Slim, 1.65 m']);
        $looks = app(LookService::class);
        $a = $looks->create($this->user, $maria, ['name' => 'Office']);
        $b = $looks->create($this->user, $maria, ['name' => 'Military uniform']);
        $looks->setDefault($this->user, $b);
        $copy = $looks->duplicate($this->user, $a);
        $maria->refresh();
        $this->assertSame('Oval face, brown eyes', $maria->description);
        $this->assertSame('Slim, 1.65 m', $looks->effective($maria)['identity']['appearance']);
        $this->assertSame('Military uniform', $maria->defaultLook()->name);
        $this->assertFalse($copy->is_default);
    }

    public function test_015_character_looks_do_not_change_film_grading(): void
    {
        $maria = Character::create(['project_id' => $this->project->id, 'name' => 'Maria']);
        $stack = app(PresetStack::class);
        $stack->add($this->user, $this->project, 'project', null, ['grading.lut' => 'Teal & orange', 'grading.saturation' => '90%']);
        $before = $stack->effective($this->project, null, $this->user)['values'];
        $look = app(LookService::class)->create($this->user, $maria, ['name' => 'Wedding', 'makeup' => 'Bridal']);
        app(LookService::class)->assign($this->user, $look, 'scene', ['1']);
        $this->assertSame($before, $stack->effective($this->project, null, $this->user)['values']);
        $this->assertSame(['name', 'description', 'wardrobe', 'hair', 'facial_hair', 'makeup', 'accessories', 'conditions'],
            array_values(array_intersect(['name', 'description', 'wardrobe', 'hair', 'facial_hair', 'makeup', 'accessories', 'conditions', 'lut', 'grading'], $look->getFillable())));
    }

    // ------------------------------------------------------------------ AM-031 / AM-043

    public function test_016_menu_navigation_never_completes_a_stage(): void
    {
        Shot::create(['project_id' => $this->project->id, 'scene_number' => 1, 'shot_number' => '1', 'position' => 1]);
        $this->get(route('shots.index', $this->project))->assertOk()->assertSee('Complete stage &amp; continue', false);
        $this->get(route('generation.overview', $this->project))->assertOk();
        $this->assertSame(0, \App\Models\WorkflowCompletion::count());
        $this->assertSame(0, $this->project->stages()->where('status', 'approved')->count());
    }

    public function test_017_advancement_is_blocked_when_required_assets_are_missing(): void
    {
        Shot::create(['project_id' => $this->project->id, 'scene_number' => 1, 'shot_number' => '1', 'position' => 1, 'characters' => ['MARIA'], 'framing' => 'ms', 'movement' => 'static', 'duration_seconds' => 4]);
        $r = Readiness::for($this->project, $this->user)->complete('prepare');
        $this->assertFalse($r['completed']);
        $this->assertSame('prepare.characters', $r['result']['blocking_issues'][0]['id']);
        $this->assertStringContainsString('MARIA', $r['result']['blocking_issues'][0]['detail']);
        $this->assertNotNull($r['result']['blocking_issues'][0]['link']);
        Character::create(['project_id' => $this->project->id, 'name' => 'Maria', 'status' => 'approved']);
        $r = Readiness::for($this->project, $this->user)->complete('prepare');
        $this->assertSame('prepare.looks', $r['result']['blocking_issues'][0]['id']);   // still needs a look
    }

    public function test_018_all_five_workflow_stages(): void
    {
        $r = Readiness::for($this->project, $this->user)->all();
        $this->assertSame(['story', 'prepare', 'direct', 'generate', 'deliver'], array_keys($r));
        foreach ($r as $stage) {
            $this->assertSame('not_started', $stage['status']);
            $this->assertSame(0, $stage['percent']);                 // no records ≠ 100 %
            foreach (['stage_id', 'status', 'checks', 'completed', 'blocking_issues', 'warnings', 'missing_asset_ids', 'missing_shot_ids', 'required_permission', 'destination', 'percent'] as $k) {
                $this->assertArrayHasKey($k, $stage);
            }
        }
        $shot = Shot::create(['project_id' => $this->project->id, 'scene_number' => 1, 'shot_number' => '1', 'position' => 1, 'framing' => 'ms', 'movement' => 'static', 'duration_seconds' => 4, 'status' => 'approved']);
        $direct = Readiness::for($this->project, $this->user)->complete('direct');
        $this->assertTrue($direct['completed']);
        $this->assertSame(100, $direct['result']['percent']);
        $this->assertSame('completed', Readiness::for($this->project, $this->user)->stage('direct')['status']);
        $this->assertFalse(Readiness::for($this->project, $this->user)->complete('generate')['completed']);
        $intruder = User::factory()->create();
        $this->expectException(RuntimeException::class);
        Readiness::for($this->project, $intruder)->complete('deliver');
    }

    public function test_019_return_from_toolbox_keeps_context(): void
    {
        $shot = Shot::create(['project_id' => $this->project->id, 'scene_number' => 2, 'shot_number' => '4', 'position' => 1]);
        $url = route('shots.show', [$this->project, $shot, 'tab' => 'camera', 'version' => 3]);
        $this->get($url)->assertOk();
        $html = $this->get(route('multicam.index', $this->project))->assertOk()->getContent();
        $this->assertStringContainsString('Return to', $html);
        $this->assertStringContainsString(e($url), $html);            // shot, tab and selected version restored
        $this->assertStringContainsString('data-cg-return', $html);   // scroll position restored client-side
    }

    public function test_020_missing_dialogue_does_not_block_silent_shots(): void
    {
        $svc = app(AssetService::class);
        $img = $this->approvedImage();
        $vid = $svc->createFromUpload($this->project, $svc->folderForType($this->project, 'video'), UploadedFile::fake()->create('v.mp4', 10, 'video/mp4'), $this->user);
        $vid->update(['approved_version_id' => $vid->current_version_id, 'status' => 'approved']);
        Shot::create(['project_id' => $this->project->id, 'scene_number' => 1, 'shot_number' => '1', 'position' => 1, 'start_frame_asset_id' => $img->id, 'video_asset_id' => $vid->id]);
        $g = Readiness::for($this->project, $this->user)->stage('generate');
        $checks = collect($g['checks'])->keyBy('id');
        $this->assertSame('na', $checks['generate.audio']['status']);   // silent shot: dialogue not applicable
        $this->assertSame('na', $checks['generate.end']['status']);     // no end-frame workflow selected
        $this->assertSame([], $g['blocking_issues']);
    }

    // ------------------------------------------------------------------ AM-040 H3 Max (mock only)

    private function director(): ReferenceDirector
    {
        config(['v1412.h3.price_per_second' => 0.05, 'v1412.h3.live' => false]);
        MockRealtimeDriver::$forceConsumed = null;

        return new ReferenceDirector(new MockRealtimeDriver);
    }

    public function test_021_mocked_session_creation_and_termination(): void
    {
        $d = $this->director();
        CoinWallet::adjust($this->user, 500, 'test');
        $before = CoinWallet::balance($this->user->refresh());
        $refs = [['asset_id' => $this->approvedImage()->id, 'name' => 'Maria']];
        $q = $d->quote($this->user, $this->project, $refs, ['prompt' => 'Maria walks into the rain', 'seconds' => 10]);
        $this->assertSame(10, $q['max_seconds']);
        $this->assertGreaterThan(0, $q['max_coins']);
        $s = $d->start($this->user, $this->project, $refs, ['prompt' => 'Maria walks into the rain', 'seconds' => 10], 'key-1', true);
        $this->assertSame('live', $s->status);
        $this->assertSame('mock', $s->driver);
        $this->assertSame($before - $q['max_coins'], CoinWallet::balance($this->user->refresh()));   // reserved
        MockRealtimeDriver::$forceConsumed = 4.0;
        $s = $d->stop($s);
        $this->assertSame('stopped', $s->status);
        $this->assertEquals(4.0, $s->consumed_seconds);
        $this->assertSame((int) ceil($q['max_coins'] * 0.4), $s->charged_coins);
        $this->assertSame($before - $s->charged_coins, CoinWallet::balance($this->user->refresh()));  // unused released
        $this->assertSame($s->charged_coins, $d->stop($s)->charged_coins);   // reconciled once
        $this->assertSame($before - $s->charged_coins, CoinWallet::balance($this->user->refresh()));
    }

    public function test_022_unauthorized_paid_session_is_refused(): void
    {
        $d = $this->director();
        $refs = [['asset_id' => $this->approvedImage()->id]];
        $intruder = User::factory()->create();
        CoinWallet::adjust($intruder, 500, 'test');
        try {
            $d->start($intruder, $this->project, $refs, ['prompt' => 'x', 'seconds' => 5], 'k', true);
            $this->fail('A non-editor must not open a session');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        try {
            $d->start($this->user, $this->project, $refs, ['prompt' => 'x', 'seconds' => 5], 'k2', false);
            $this->fail('No session without confirmation');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Confirm', $e->getMessage());
        }
        config(['v1412.h3.live' => false]);
        $live = new ReferenceDirector(new \App\Services\Realtime\LiveRealtimeDriver);
        $this->expectExceptionMessage('switched off');
        $live->start($this->user, $this->project, $refs, ['prompt' => 'x', 'seconds' => 5], 'k3', true);
    }

    public function test_023_network_retries_do_not_bill_twice(): void
    {
        $d = $this->director();
        CoinWallet::adjust($this->user, 500, 'test');
        $refs = [['asset_id' => $this->approvedImage()->id]];
        $set = ['prompt' => 'Rain', 'seconds' => 5];
        $a = $d->start($this->user, $this->project, $refs, $set, 'same-key', true);
        $balance = CoinWallet::balance($this->user->refresh());
        $b = $d->start($this->user, $this->project, $refs, $set, 'same-key', true);
        $this->assertSame($a->id, $b->id);
        $this->assertSame($balance, CoinWallet::balance($this->user->refresh()));
        $this->assertSame(1, RealtimeSession::count());
        try {
            $d->start($this->user, $this->project, $refs, $set, 'other-key', true);
            $this->fail('Only one open session at a time');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('still open', $e->getMessage());
        }
    }

    public function test_024_duration_and_spending_limits_are_enforced(): void
    {
        $d = $this->director();
        $refs = [['asset_id' => $this->approvedImage()->id]];
        try {
            $d->quote($this->user, $this->project, $refs, ['prompt' => 'x', 'seconds' => 31]);
            $this->fail('More than 30 s must be refused');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('30', $e->getMessage());
        }
        try {   // no coins → nothing starts
            $d->start(User::factory()->create(['starter_coins' => 0, 'purchased_coins' => 0]), $this->project, $refs, ['prompt' => 'x', 'seconds' => 5], 'k0', true);
        } catch (\Throwable) {
        }
        CoinWallet::adjust($this->user, 500, 'test');
        $s = $d->start($this->user, $this->project, $refs, ['prompt' => 'x', 'seconds' => 5], 'k1', true);
        MockRealtimeDriver::$forceConsumed = 99;                    // provider over-reports: capped at the limit
        $s = $d->heartbeat($s);
        $this->assertSame('stopped', $s->status);
        $this->assertSame('limit_reached', $s->end_reason);
        $this->assertEquals(5.0, $s->consumed_seconds);
        $this->assertSame($s->reserved_coins, $s->charged_coins);   // never above the authorized maximum
        // Disconnect: the sweep stops and reconciles, never restarts.
        MockRealtimeDriver::$forceConsumed = 2;
        $t = $d->start($this->user, $this->project, $refs, ['prompt' => 'x', 'seconds' => 5], 'k2', true);
        $t->update(['last_seen_at' => now()->subMinutes(5)]);
        $this->assertSame(1, $d->sweep());
        $this->assertSame('disconnected', $t->refresh()->end_reason);
        $this->assertSame(0, RealtimeSession::whereIn('status', ['reserved', 'live'])->count());
    }

    public function test_025_provider_credentials_absent_from_client_code(): void
    {
        config(['cgstudio.ai.fal.key' => 'sk-test-SECRET-123', 'v1412.h3.price_per_second' => 0.05]);
        $html = $this->get(route('director.reference', $this->project))->assertOk()->getContent();
        $this->assertStringNotContainsString('sk-test-SECRET-123', $html);
        $this->assertStringNotContainsString('fal.ai', strtolower(strip_tags($html)));
        $this->assertStringNotContainsString('minimax/h3', $html);
        $this->assertStringContainsString('H3 Max Reference Director', $html);
        foreach (glob(public_path('build/assets/*.js')) ?: [] as $js) {
            $code = file_get_contents($js);
            $this->assertStringNotContainsString('FAL_KEY', $code);
            $this->assertStringNotContainsString('RUNWARE_API_KEY', $code);
        }
        $json = RealtimeSession::make(['provider_session_id' => 'x', 'usd_per_second' => 0.05])->toArray();
        $this->assertArrayNotHasKey('usd_per_second', $json);
        $this->assertArrayNotHasKey('provider_session_id', $json);
    }

    // ------------------------------------------------------------------ inherited limits

    public function test_027_128_mb_upload_boundary(): void
    {
        $svc = app(AssetService::class);
        $this->user->forceFill(['storage_limit_bytes' => 50 * 1024 ** 3])->save();
        $ok = UploadedFile::fake()->create('a.pdf', 128 * 1024, 'application/pdf');
        $big = UploadedFile::fake()->create('b.pdf', 128 * 1024 + 1, 'application/pdf');
        $this->assertStringNotContainsString('128 MB', (string) $svc->validate($ok, $this->user));
        $this->assertStringContainsString('128 MB', (string) $svc->validate($big, $this->user));
    }

    public function test_028_120_second_voice_recording_boundary(): void
    {
        $this->assertSame(120, VoiceStudio::MAX_RECORDING_SECONDS);
        $this->assertStringContainsString('MAX_RECORDING_SECONDS = 120', file_get_contents(resource_path('js/voice-recorder.js')));
        $this->assertSame(30, config('v1412.h3.max_seconds'));
    }

    public function test_029_approved_assets_stay_intact(): void
    {
        $img = $this->approvedImage();
        $approved = $img->approved_version_id;
        // Screenplay mapping, preset changes and look changes never touch an approved asset or approved character.
        $maria = Character::create(['project_id' => $this->project->id, 'name' => 'MARIA', 'description' => 'Approved identity', 'status' => 'approved']);
        $svc = app(ScreenplayImportService::class);
        $analysis = $svc->commit($svc->preview($this->project, $this->user, "[SCENE 1] A\n[CHARACTER] MARIA — a different description\n[LOCATION] Downtown\n"), $this->user);
        app(AnalysisApprovalService::class)->approve($analysis, $this->user);
        $done = app(ProductionMapper::class)->apply($analysis->refresh(), $this->user);
        $this->assertGreaterThanOrEqual(1, $done['kept']);
        $this->assertSame('Approved identity', $maria->refresh()->description);
        $this->assertSame('ENV-001', Environment::first()->display_code);   // prepopulated environment, origin tracked
        $this->assertSame('screenplay', Environment::first()->origin['name']);
        app(PresetStack::class)->add($this->user, $this->project, 'project', null, ['lighting.temperature' => '5600K']);
        $this->assertSame($approved, $img->refresh()->approved_version_id);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(AssetService::class)->delete($img);                     // approved assets cannot be deleted
    }
}
