<?php

namespace Tests\Feature;

use App\Livewire\Writing\Preparation;
use App\Models\Activity;
use App\Models\AiGeneration;
use App\Models\AnalysisScene;
use App\Models\Character;
use App\Models\CharacterLook;
use App\Models\CoinTransaction;
use App\Models\GenerationQuote;
use App\Models\LibraryPreset;
use App\Models\PreparedImport;
use App\Models\PreparedItem;
use App\Models\PresetAssignment;
use App\Models\ProductionCue;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\ScreenplayAnalysis;
use App\Models\Shot;
use App\Models\User;
use App\Models\WorkflowCompletion;
use App\Services\Characters\CharacterService;
use App\Services\Presets\PresetStack;
use App\Services\Screenplay\ScreenplayRecognizer;
use App\Services\Writing\ImportContract;
use App\Services\Writing\PreparationReview;
use App\Services\Writing\ProductionPreparer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * V1.43 owner decisions of 22 December 2026 ("Approve all three"):
 *  1 accepted drafts are saved in their production modules (scene records, sound / music cues, blocking);
 *  2 characters and looks can be approved from Preparation through the Characters module's own service;
 *  3 a unique compatible preset is preselected as an editable draft for empty eligible fields.
 * Plus the client's original demo fixture (demo/example.txt) through the real recogniser.
 * No provider is reached: Http::preventStrayRequests(), no key, live mode off.
 */
class V143OwnerDecisionsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Project $project;

    private const SCRIPT = "Title: Harbour Test\nINT. RADIO ROOM - NIGHT\nA radio crackles.\nCamera: Extreme close-up, low angle\nMAYA (30s) waits by the radio.\n"
        ."SOUND of static bursts.\nMUSIC: a soft piano rises.\nMaya walks to the window.\n\nMAYA\n(quietly)\nCan you hear me?\n\n"
        ."EXT. PIER - NIGHT\nCamera: Close-up\nELI\nI am here.\n";

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Http::preventStrayRequests();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
        $this->project = $this->user->projects()->create(['title' => 'Harbour', 'type' => 'short_film', 'duration_minutes' => 5, 'primary_language' => 'en']);
    }

    private function preview(string $text = self::SCRIPT, array $extraLooks = []): PreparedImport
    {
        $r = (new ScreenplayRecognizer)->recognize($text);
        $doc = ImportContract::fromRecognized($r, $text);
        foreach ($extraLooks as $l) {
            $doc['looks'][] = $l;
        }

        return app(ProductionPreparer::class)->preview($this->project, $this->user, $doc, 'screenplay', $text, [],
            ['uncertain_cues' => $r['uncertain_cues'], 'similar_characters' => $r['similar_characters']]);
    }

    private function applied(string $text = self::SCRIPT, array $choices = [], array $extraLooks = []): PreparedImport
    {
        $imp = $this->preview($text, $extraLooks);
        app(ProductionPreparer::class)->apply($imp, $this->user, $choices, $imp->revision);

        return $imp->fresh();
    }

    private function presets(): array
    {
        $mk = fn (string $field, string $label, string $name) => LibraryPreset::create(['category' => str_starts_with($field, 'camera') ? 'camera' : 'environment',
            'field' => $field, 'field_label' => $label, 'name' => $name, 'value' => $name]);

        return [
            'ecu' => $mk('camera|size', 'Shot size', 'Extreme close-up'), 'cu' => $mk('camera|size', 'Shot size', 'Close-up'),
            'bcu' => $mk('camera|size', 'Shot size', 'Big close-up'), 'low' => $mk('camera|angle', 'Camera angle', 'Low angle'),
            'worm' => $mk('camera|angle', 'Camera angle', 'Worm’s-eye'), 'night' => $mk('asset|environment|time', 'Time of day', 'Night'),
            'day' => $mk('asset|environment|time', 'Time of day', 'Day'),
        ];
    }

    // ------------------------------------------------------------------ client fixture (demo/example.txt)

    public function test_client_demo_fixture_gives_the_expected_breakdown(): void
    {
        $text = file_get_contents(base_path('tests/Fixtures/v143/demo-example.txt'));
        $r = (new ScreenplayRecognizer)->recognize($text);
        $v = ImportContract::validate(ImportContract::fromRecognized($r, $text), $text);
        $this->assertTrue($v['ok'], implode(' | ', $v['errors']));
        $d = $v['document'];
        // 3 scenes, 2 characters, 2 locations, 1 prop, 4 speeches, 2 missing camera choices (directive §10 group 09)
        $this->assertSame([3, 2, 2, 1, 4, 2], [count($d['scenes']), count($d['characters']), count($d['environments']), count($d['props']),
            count($d['dialogue']), count(array_filter($d['missing'], fn ($m) => $m['field'] === 'camera'))]);
        $this->assertSame(['MAYA', 'JONAS'], array_column($d['characters'], 'name'));
        $this->assertSame('Radio', $d['props'][0]['name']);
        $this->assertSame(['s1', 's3'], $d['props'][0]['scenes'], 'The prop recurs in scenes 1 and 3.');
        $this->assertSame('The Last Ferry', $d['project']['title']);
        $this->assertSame('A captain waits for a message before sailing.', $d['synopsis']);
        $this->assertSame('Èske w tande m?', $d['dialogue'][0]['text'], 'Accents (Kreyòl) are kept exactly.');
        $this->assertSame('quietly', $d['dialogue'][0]['parenthetical']);
        $this->assertSame('voice_over', $d['dialogue'][1]['mode'], 'JONAS (V.O.) directly after dialogue, no blank line.');
        $this->assertSame([], $d['suggestions']);
        $this->assertSame('cu', $d['shots'][0]['framing'], 'Scene 1 states its camera, so only scenes 2 and 3 are missing one.');
    }

    public function test_partial_demo_door_slams_and_mary_jane_checks(): void
    {
        $run = fn ($x) => (new ScreenplayRecognizer)->recognize("INT. ROOM - DAY\n{$x}\nA chair falls.");
        $this->assertSame([], array_keys($run('DOOR SLAMS')['characters']), 'DOOR SLAMS directly after a heading creates no character.');
        $this->assertCount(1, $run('DOOR SLAMS')['uncertain_cues']);
        $this->assertSame(['MARY JANE'], array_keys($run('MARY JANE')['characters']));
    }

    // ------------------------------------------------------------------ decision 1: production modules

    public function test_decision1_scenes_sound_music_and_blocking_are_saved_in_their_modules(): void
    {
        $imp = $this->preview();
        $this->assertSame(0, AnalysisScene::count() + ProductionCue::count(), 'The preview stays temporary.');
        app(ProductionPreparer::class)->apply($imp, $this->user, [], $imp->revision);

        $analysis = ScreenplayAnalysis::where('project_id', $this->project->id)->latest('id')->first();
        $this->assertNotNull($analysis, 'The screenplay revision is stored for review.');
        $scenes = $analysis->scenes()->orderBy('position')->get();
        $this->assertSame(['1', '2'], $scenes->pluck('number')->all());
        $sceneItems = PreparedItem::where('prepared_import_id', $imp->id)->where('department', 'scene')->get();
        $this->assertCount(2, $sceneItems);
        $this->assertSame($scenes->pluck('id')->sort()->values()->all(), $sceneItems->pluck('entity_id')->sort()->values()->all(), 'Preparation shows the same records by stable id.');
        $this->assertTrue($sceneItems->every(fn ($i) => $i->entity_type === AnalysisScene::class));

        $shot = Shot::where('project_id', $this->project->id)->where('scene_number', '1')->first();
        $this->assertSame($scenes[0]->id, $shot->analysis_scene_id, 'Shots are linked to their scene record.');

        $sound = ProductionCue::where('department', 'sound')->first();
        $music = ProductionCue::where('department', 'music')->first();
        $blocking = ProductionCue::where('department', 'blocking')->first();
        foreach ([$sound, $music, $blocking] as $c) {
            $this->assertNotNull($c);
            $this->assertSame($this->project->id, $c->project_id);
            $this->assertSame('1', $c->scene_number);
            $this->assertSame($scenes[0]->id, $c->analysis_scene_id);
            $this->assertSame($analysis->asset_version_id, $c->source_version_id, 'Linked to the source revision.');
            $this->assertSame('draft', $c->status);
            $this->assertSame($c->id, PreparedItem::where('entity_type', ProductionCue::class)->where('entity_id', $c->id)->value('entity_id'));
        }
        $this->assertSame($shot->id, $sound->shot_id, 'The only shot of the scene is linked.');
        $this->assertStringContainsString('static bursts', $sound->text);
        $this->assertStringContainsString('piano', $music->text);
        $this->assertSame(Character::where('name', 'Maya')->value('id'), $blocking->character_id);

        // Both views after reopening: the module pages and the Preparation page.
        $this->get(route('generation.shot', [$this->project, $shot, 'tab' => 'audio']))->assertOk()->assertSee('static bursts')->assertSee('piano');
        $this->get(route('world.index', [$this->project, 'shot' => $shot->id]))->assertOk()->assertSee('Maya walks to the window');
        $this->get(route('screenplay.analysis', [$this->project, $analysis]))->assertOk()->assertSee('RADIO ROOM')->assertSee('PIER');
        $blockItem = PreparedItem::where('entity_type', ProductionCue::class)->where('entity_id', $blocking->id)->first();
        Livewire::test(Preparation::class, ['project' => $this->project, 'prepared' => $imp->fresh()])->call('open', $blockItem->id)
            ->assertSee('Blocking record #'.$blocking->id)->assertSee('Maya walks to the window');
    }

    public function test_decision1_repeat_imports_create_no_duplicates_and_keep_manual_and_approved_values(): void
    {
        $imp = $this->applied();
        $rev = app(PreparationReview::class);
        $soundItem = PreparedItem::where('prepared_import_id', $imp->id)->where('department', 'sound')->first();
        $rev->update($soundItem, $this->user, ['text' => 'My own static cue'], $soundItem->revision);
        $musicCue = ProductionCue::where('department', 'music')->first();
        $musicCue->update(['status' => 'approved']);
        $counts = [AnalysisScene::count(), ProductionCue::count(), ScreenplayAnalysis::count(), PreparedItem::count()];

        $again = $this->preview();
        app(ProductionPreparer::class)->apply($again, $this->user, [], $again->revision);
        $this->assertSame($counts, [AnalysisScene::count(), ProductionCue::count(), ScreenplayAnalysis::count(), PreparedItem::count()], 'Identical reimport: no duplicates.');
        $this->assertSame('My own static cue', ProductionCue::where('department', 'sound')->first()->text, 'Manual override kept.');

        // A changed script: the approved cue and the manual edit are protected, the new scene record is filled.
        $changed = str_replace(['SOUND of static bursts.', 'MUSIC: a soft piano rises.'], ['SOUND of static bursts and wind.', 'MUSIC: a cello replaces the piano.'], self::SCRIPT);
        $third = $this->preview($changed);
        $plan = collect(app(ProductionPreparer::class)->plan($third))->keyBy('key');
        $this->assertSame('kept_manual', $plan['sound:1#1']['fields']['text']['action']);
        $this->assertSame('kept_approved', $plan['music:1#1']['fields']['text']['action']);
        app(ProductionPreparer::class)->apply($third, $this->user, [], $third->revision);
        $this->assertSame('My own static cue', ProductionCue::where('department', 'sound')->first()->text);
        $this->assertStringContainsString('piano', ProductionCue::where('department', 'music')->first()->text);
        $this->assertSame(1, ProductionCue::where('department', 'music')->count());
    }

    public function test_decision1_rollback_removes_untouched_records_and_keeps_edited_ones(): void
    {
        $imp = $this->applied();
        $edited = ProductionCue::where('department', 'blocking')->first();
        $edited->update(['text' => 'Edited later in the 3D World']);
        app(ProductionPreparer::class)->rollback($imp->fresh(), $this->user);
        $this->assertSame(0, ProductionCue::whereIn('department', ['sound', 'music'])->count());
        $this->assertSame('Edited later in the 3D World', ProductionCue::where('department', 'blocking')->first()?->text, 'Later independent edits survive.');
    }

    public function test_decision1_quick_creation_keeps_scenes_as_drafts(): void
    {
        $quick = Project::quickFor($this->user);
        $r = (new ScreenplayRecognizer)->recognize(self::SCRIPT);
        $imp = app(ProductionPreparer::class)->preview($quick, $this->user, ImportContract::fromRecognized($r, self::SCRIPT), 'screenplay', self::SCRIPT);
        app(ProductionPreparer::class)->apply($imp, $this->user, [], $imp->revision);
        $this->assertSame(0, ScreenplayAnalysis::where('project_id', $quick->id)->count(), 'No screenplay is forced into Quick Creation.');
        $this->assertSame(2, PreparedItem::where('prepared_import_id', $imp->id)->where('department', 'scene')->whereNull('entity_type')->count());
        $this->assertSame(0, ProductionCue::where('project_id', $this->project->id)->count(), 'Independent storage.');
    }

    // ------------------------------------------------------------------ decision 2: approval from Preparation

    private function lookDoc(): array
    {
        return [['ref' => 'l1', 'origin' => 'extracted', 'evidence' => [['scene' => 's1', 'quote' => 'waits by the radio']], 'character' => 'c1',
            'name' => 'Night shift', 'wardrobe' => null, 'hair' => null, 'makeup' => null, 'conditions' => null, 'scenes' => ['s1']]];
    }

    private function giveReference(CharacterLook $look): void
    {
        app(CharacterService::class)->upload($look->character, UploadedFile::fake()->image('maya.png', 300, 400), 'portrait_front', $look, false, $this->user);
    }

    public function test_decision2_look_and_character_are_approved_independently_through_the_module_service(): void
    {
        $imp = $this->applied(extraLooks: $this->lookDoc());
        $rev = app(PreparationReview::class);
        $lookItem = PreparedItem::where('prepared_import_id', $imp->id)->where('department', 'look')->first();
        $charItem = PreparedItem::where('prepared_import_id', $imp->id)->where('department', 'character')->where('label', 'Maya')->first();
        $look = $lookItem->entity();

        // Same validations as the Characters module.
        $this->assertStringContainsString('reference image', $rev->ineligible($lookItem));
        $this->assertStringContainsString('default look', $rev->ineligible($charItem));

        $this->giveReference($look);
        $this->assertNull($rev->ineligible($lookItem->fresh()));
        $ctx = $rev->approvalContext($lookItem->fresh());
        $this->assertStringContainsString('version 1', $ctx['version'], 'The selected version is shown.');
        $this->assertSame(['Scene 1'], $ctx['assignments'], 'The affected assignments are shown.');

        $rev->approve($lookItem->fresh(), $this->user, null, $rev->approvalVersion($lookItem->fresh()));
        $this->assertSame('approved', $look->fresh()->status);
        $this->assertSame('approved', $look->fresh()->primaryReference()->asset->status, 'As in Characters: the look’s key image is reviewed with it.');
        $this->assertSame('draft', Character::where('name', 'Maya')->first()->status, 'The identity is approved separately.');
        $this->assertTrue(Activity::where('action', 'character.look_approved')->exists(), 'Module audit trail.');
        $this->assertTrue(Activity::where('action', 'preparation.approved')->exists());

        // Character identity: needs its own default look and a role, exactly like the module.
        $maya = Character::where('name', 'Maya')->first();
        $look->update(['is_default' => true]);
        $maya->update(['role' => 'Lead']);
        $this->assertNull($rev->ineligible($charItem->fresh()));
        $rev->approve($charItem->fresh(), $this->user, null, $rev->approvalVersion($charItem->fresh()));
        $this->assertSame('approved', $maya->fresh()->status);
        $this->assertSame($this->user->id, $maya->fresh()->approved_by);
        $this->assertTrue(Activity::where('action', 'character.status')->exists());

        $this->assertSame(['draft'], Shot::pluck('status')->unique()->values()->all(), 'No shot is released.');
        $this->assertSame(0, AiGeneration::count() + WorkflowCompletion::count() + GenerationQuote::count(), 'Nothing generated, completed or quoted.');
    }

    public function test_decision2_denied_roles_are_refused_on_the_server(): void
    {
        $imp = $this->applied(extraLooks: $this->lookDoc());
        $lookItem = PreparedItem::where('prepared_import_id', $imp->id)->where('department', 'look')->first();
        $this->giveReference($lookItem->entity());

        $stranger = User::factory()->create();
        $member = User::factory()->create();
        ProjectMember::create(['project_id' => $this->project->id, 'email' => $member->email, 'status' => 'Accepted', 'grants' => [], 'expires_at' => now()->addDays(7)]);
        foreach ([$stranger, $member] as $u) {
            try {
                app(PreparationReview::class)->approve($lookItem->fresh(), $u);
                $this->fail('Approval must be refused.');
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
            $this->actingAs($u)->get(route('preparation.show', [$this->project, $imp]))->assertForbidden();
        }
        $this->assertSame('draft', $lookItem->entity()->status);
    }

    public function test_decision2_stale_version_is_refused(): void
    {
        $imp = $this->applied(extraLooks: $this->lookDoc());
        $rev = app(PreparationReview::class);
        $lookItem = PreparedItem::where('prepared_import_id', $imp->id)->where('department', 'look')->first();
        $look = $lookItem->entity();
        $this->giveReference($look);
        $seen = $rev->approvalVersion($lookItem->fresh());

        // Another window replaces the key image after the director opened the item.
        $look->load('references.asset');
        app(\App\Services\AssetService::class)->addVersion($look->primaryReference()->asset, UploadedFile::fake()->image('maya2.png', 300, 400), $this->user);
        try {
            $rev->approve($lookItem->fresh(), $this->user, null, $seen);
            $this->fail('A stale version must be refused.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('changed in the meantime', $e->getMessage());
        }
        $this->assertSame('draft', $look->fresh()->status);

        // The same through the Preparation page (Approve & Next keeps focus on the item).
        $lw = Livewire::test(Preparation::class, ['project' => $this->project, 'prepared' => $imp])->call('open', $lookItem->id);
        $look->update(['wardrobe' => 'Changed elsewhere']);
        $lw->call('approveNext')->assertSet('current', $lookItem->id);
        $this->assertSame('draft', $look->fresh()->status);
    }

    public function test_decision2_look_with_unresolved_identity_is_not_approved(): void
    {
        // MARIA and MARIA SANCHEZ: similar names leave the identity unresolved (conflict).
        $text = "INT. ROOM - DAY\n\nMARIA\nHello.\n\nMARIA SANCHEZ\nHi.\n";
        $look = [['ref' => 'l1', 'origin' => 'extracted', 'evidence' => [], 'character' => 'c1', 'name' => 'Office', 'wardrobe' => null, 'hair' => null,
            'makeup' => null, 'conditions' => null, 'scenes' => []]];
        $imp = $this->applied($text, ['include_suggestions' => true], $look);
        $lookItem = PreparedItem::where('prepared_import_id', $imp->id)->where('department', 'look')->first();
        $this->assertNotNull($lookItem);
        $this->giveReference($lookItem->entity());
        $why = app(PreparationReview::class)->ineligible($lookItem->fresh());
        $this->assertStringContainsString('identity', (string) $why);
        $r = app(PreparationReview::class)->approveAllEligible($imp->fresh(), $this->user);
        $this->assertNotContains($lookItem->label, $r['approved']);
        $this->assertSame('draft', $lookItem->entity()->status);
    }

    // ------------------------------------------------------------------ decision 3: preset preselection

    public function test_decision3_unique_matches_are_preselected_and_others_left_unresolved(): void
    {
        $p = $this->presets();
        $imp = $this->preview();
        $rows = app(ProductionPreparer::class)->presetPlan($imp);
        $this->assertSame('preselected', $rows['shot:1-1|camera.size']['state']);
        $this->assertSame($p['ecu']->id, $rows['shot:1-1|camera.size']['selected'], 'Extreme close-up has exactly one compatible preset.');
        $this->assertStringContainsString('only compatible preset', $rows['shot:1-1|camera.size']['origin']);
        $this->assertSame('choose', $rows['shot:1-1|camera.angle']['state'], 'Low angle and Worm’s-eye both match "low": unresolved.');
        $this->assertNull($rows['shot:1-1|camera.angle']['selected']);
        $this->assertEqualsCanonicalizing([$p['low']->id, $p['worm']->id], $rows['shot:1-1|camera.angle']['candidates']);
        $this->assertSame('choose', $rows['shot:2-1|camera.size']['state'], 'Close-up and Big close-up both match "cu".');
        $this->assertSame($p['night']->id, $rows['scene:1|asset.environment.time']['selected']);
        $this->assertSame(0, PresetAssignment::count(), 'Preview writes nothing.');
    }

    public function test_decision3_swap_clear_and_quick_fill_persist_draft_assignments(): void
    {
        $p = $this->presets();
        $imp = $this->preview();
        $lw = Livewire::test(Preparation::class, ['project' => $this->project, 'prepared' => $imp])
            ->assertSee('Presets')->assertSee('preset:'.$p['ecu']->id.'@v1')
            ->call('pickPreset', 'shot:1-1|camera.angle', (string) $p['low']->id)     // resolve the ambiguous one
            ->call('pickPreset', 'scene:2|asset.environment.time', 'none');           // clear a preselection
        $lw->call('quickFill', $imp->revision)->assertHasNoErrors();

        $a = PresetAssignment::where('project_id', $this->project->id)->get();
        $shot = Shot::where('scene_number', '1')->first();
        $this->assertSame(['scene:1:'.$p['night']->id, 'shot:'.$shot->id.':'.$p['ecu']->id, 'shot:'.$shot->id.':'.$p['low']->id],
            $a->map(fn ($x) => $x->level.':'.$x->scope_key.':'.$x->library_preset_id)->sort()->values()->all());
        $this->assertTrue($a->every(fn ($x) => $x->preset_version === 1 && ! $x->locked), 'Canonical id + version, editable.');
        $items = PreparedItem::where('prepared_import_id', $imp->id)->where('department', 'preset')->get();
        $this->assertCount(3, $items);
        $this->assertTrue($items->every(fn ($i) => $i->status === 'draft'), 'Nothing is approved.');
        $this->assertSame(0, GenerationQuote::count() + AiGeneration::count() + CoinTransaction::where('user_id', $this->user->id)->where('amount', '<', 0)->count());

        // Rollback removes the draft assignments.
        app(ProductionPreparer::class)->rollback($imp->fresh(), $this->user);
        $this->assertSame(0, PresetAssignment::count());
    }

    public function test_decision3_existing_manual_inherited_locked_and_conflicting_assignments_are_kept(): void
    {
        $p = $this->presets();
        $stack = app(PresetStack::class);
        $stack->add($this->user, $this->project, 'project', null, $p['bcu']);                     // inherited from the project
        $stack->add($this->user, $this->project, 'scene', '1', ['asset.environment.time' => 'Dawn']); // existing scene value (manual values)
        $imp = $this->preview();
        $rows = app(ProductionPreparer::class)->presetPlan($imp);
        $this->assertSame('kept', $rows['shot:1-1|camera.size']['state']);
        $this->assertStringContainsString('project preset', $rows['shot:1-1|camera.size']['origin']);
        $this->assertSame('kept', $rows['scene:1|asset.environment.time']['state']);
        $before = PresetAssignment::count();
        app(ProductionPreparer::class)->apply($imp, $this->user, [], $imp->revision);
        $this->assertSame(['Dawn'], PresetAssignment::where('level', 'scene')->where('scope_key', '1')->get()->map(fn ($x) => $x->values['asset.environment.time'] ?? null)->all());
        $this->assertSame(1, PresetAssignment::where('level', 'project')->count());
        $this->assertSame($before + 1, PresetAssignment::count(), 'Only scene 2 (Night) is added; locked, inherited and existing values untouched.');

        // An approved shot keeps its presets.
        $shot = Shot::where('scene_number', '1')->first();
        $shot->update(['status' => 'approved']);
        $rows = app(ProductionPreparer::class)->presetPlan($this->preview(str_replace('Maya walks', 'Maya slowly walks', self::SCRIPT)));
        $this->assertSame('kept', $rows['shot:1-1|camera.angle']['state']);
        $this->assertStringContainsString('approved', $rows['shot:1-1|camera.angle']['origin']);
    }

    // ------------------------------------------------------------------ paid test authorization (cap only; no live call)

    public function test_paid_smoke_cap_is_a_hard_bound_and_the_call_is_skipped_without_every_gate(): void
    {
        $text = file_get_contents(base_path('tests/Fixtures/v143/demo-example.txt'));
        $ins = config('v143.template_seeds.analyse');
        $input = "<<<SOURCE\n{$text}\nSOURCE>>>";
        config(['cgstudio.ai.text_models.openai/responses.prices' => ['input' => 8.0, 'output' => 40.0]]);
        $cap = \App\Services\Writing\WritingAssistant::hardCap($ins, $input, 1.40);
        $this->assertTrue($cap['ok']);
        $this->assertGreaterThanOrEqual(strlen($ins.$input), $cap['input_bound'], 'Input bound ≥ byte length (tokens never exceed bytes).');
        $this->assertLessThanOrEqual(1.40, $cap['input_bound'] * 8.0 / 1e6 + $cap['max_output_tokens'] * 40.0 / 1e6, 'Worst case within US$1.40.');
        config(['cgstudio.ai.text_models.openai/responses.prices' => ['input' => 8.0, 'output' => 4000.0]]);
        $this->assertFalse(\App\Services\Writing\WritingAssistant::hardCap($ins, $input, 1.40)['ok'], 'A price that leaves too little output refuses to run.');

        $this->artisan('cgstudio:writing-smoke', ['--max-usd' => '1.40', '--authorize' => 'OWNER-AUTH 2026-12-22 gpt-6.3-astra 200', '--user' => $this->user->id])
            ->expectsOutputToContain('SKIPPED')->assertExitCode(0);
        $this->artisan('cgstudio:writing-smoke', ['--max-usd' => '2.00'])->expectsOutputToContain('✗ enforceable cap')->assertExitCode(0);
        $this->assertSame(0, \App\Models\AiTextOperation::count() + GenerationQuote::count(), 'No request, no quote while a gate is closed.');
    }
}
