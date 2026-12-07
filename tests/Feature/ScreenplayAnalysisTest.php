<?php

namespace Tests\Feature;

use App\Livewire\Screenplay\Index;
use App\Livewire\Screenplay\Workspace;
use App\Models\Asset;
use App\Models\Project;
use App\Models\ScreenplayAnalysis;
use App\Models\User;
use App\Services\AssetService;
use App\Services\Screenplay\ScreenplayParser;
use Database\Seeders\DemoMedia;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;
use ZipArchive;

class ScreenplayAnalysisTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Project $project;

    private const FOUNTAIN = "Title: Harbour Lights\nAuthor: Test\n\nEXT. HARBOUR - DUSK\n\nGulls wheel. MAYA (30s), in a blue wool coat, holds a folded LETTER.\n\nMAYA\nNothing here has changed.\n\nELI (30s) looks up from the rope.\n\nELI\n(quietly)\nExcept us.\n\nCUT TO:\n\nINT. HARBOUR CAFE - NIGHT\n\nEli places the LETTER on the table. Maya waits.\n\nMAYA (V.O.)\nWhy now?\n\nINT. HARBOUR CAFE - CONTINUOUS\n\nThe tea goes cold.\n";

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
        $this->project = $this->user->projects()->create(['title' => 'Harbour', 'type' => 'short_film', 'duration_minutes' => 8]);
    }

    private function screenplay(string $name, string $content): Asset
    {
        $path = tempnam(sys_get_temp_dir(), 'sp');
        file_put_contents($path, $content);
        $folder = $this->project->folders()->where('code', 'SCR')->first();

        return app(AssetService::class)->createFromUpload($this->project, $folder, new UploadedFile($path, $name, null, null, true), $this->user);
    }

    private function analyse(Asset $asset): ScreenplayAnalysis
    {
        Livewire::test(Index::class, ['project' => $this->project])->call('configure', $asset->id)->call('startAnalysis')->assertHasNoErrors();

        return ScreenplayAnalysis::latest('id')->first();
    }

    public function test_parser_extracts_scenes_characters_props_and_continuity(): void
    {
        $r = (new ScreenplayParser)->parse(self::FOUNTAIN);

        $this->assertSame('Harbour Lights', $r['title']);
        $this->assertCount(3, $r['scenes']);
        $this->assertSame(['EXT', 'HARBOUR', 'DUSK'], [$r['scenes'][0]['setting'], $r['scenes'][0]['location'], $r['scenes'][0]['time_of_day']]);
        $this->assertSame(['MAYA', 'ELI'], $r['scenes'][0]['characters']);
        $this->assertContains('Letter', $r['scenes'][0]['props']);
        $this->assertContains('MAYA', $r['scenes'][1]['characters']); // V.O. extension stripped
        $this->assertSame(['MAYA', 'ELI'], array_keys($r['characters']));
        $this->assertStringContainsString('blue wool coat', $r['characters']['MAYA']['description']);
        $cats = array_column($r['notes'], 'category');
        $this->assertContains('wardrobe', $cats);
        $this->assertContains('prop', $cats);
        $this->assertContains('time', $cats); // CONTINUOUS scene
        $this->assertSame(2, $r['stats']['locations']);
    }

    public function test_sequential_numbering_and_script_numbers(): void
    {
        $text = "12 INT. HOUSE - DAY 12\n\nA room.\n\n12A EXT. GARDEN - NIGHT 12A\n\nTrees.\n";
        $this->assertSame(['12', '12A'], array_column((new ScreenplayParser)->parse($text)['scenes'], 'number'));
        $this->assertSame(['1', '2'], array_column((new ScreenplayParser(['numbering' => 'sequential']))->parse($text)['scenes'], 'number'));
    }

    public function test_pdf_fdx_and_docx_screenplays_are_read(): void
    {
        // PDF with standard screenplay indentation
        $media = new DemoMedia(storage_path('framework/testing/sp-media'));
        $pdf = $media->pdf('t.pdf', [[['scene', 'EXT. HARBOUR - DUSK'], ['action', 'MAYA (30s) holds a LETTER.'], ['gap', ''],
            ['char', 'MAYA'], ['dlg', 'Nothing here has changed.'], ['gap', ''], ['scene', 'INT. CAFE - NIGHT'], ['action', 'Quiet.']]]);
        $fdx = '<?xml version="1.0"?><FinalDraft><Content>'
            .'<Paragraph Type="Scene Heading"><Text>INT. CAFE - NIGHT</Text></Paragraph><Paragraph Type="Action"><Text>ELI waits.</Text></Paragraph>'
            .'<Paragraph Type="Character"><Text>ELI</Text></Paragraph><Paragraph Type="Dialogue"><Text>Sit down.</Text></Paragraph></Content></FinalDraft>';
        $docxPath = tempnam(sys_get_temp_dir(), 'dx');
        $zip = new ZipArchive;
        $zip->open($docxPath, ZipArchive::OVERWRITE);
        $p = fn ($t) => '<w:p><w:r><w:t>'.$t.'</w:t></w:r></w:p>';
        $zip->addFromString('word/document.xml', '<?xml version="1.0"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'
            .$p('EXT. PIER - DAWN').$p('').$p('MAYA runs.').$p('').$p('MAYA').$p('Wait!').'</w:body></w:document>');
        $zip->close();

        foreach ([['s.pdf', file_get_contents($pdf), 2, 'MAYA'], ['s.fdx', $fdx, 1, 'ELI'], ['s.docx', file_get_contents($docxPath), 1, 'MAYA']] as [$name, $content, $scenes, $char]) {
            $a = $this->analyse($this->screenplay($name, $content));
            $this->assertSame('ready', $a->status, "{$name}: {$a->error}");
            $this->assertSame($scenes, $a->scenes()->count(), $name);
            $this->assertTrue($a->characters()->where('name', $char)->exists(), $name);
            $this->assertGreaterThan(0, $a->scenes()->sum('dialogue_lines'), $name);
        }
    }

    public function test_unsupported_and_empty_files_fail_with_clear_message(): void
    {
        $rtf = $this->screenplay('old.rtf', '{\rtf1 hello}');
        Livewire::test(Index::class, ['project' => $this->project])->call('configure', $rtf->id)->call('startAnalysis')->assertHasErrors('analysis');

        $a = $this->analyse($this->screenplay('notes.txt', "Just some notes without any scene headings at all.\nMore text here."));
        $this->assertSame('failed', $a->status);
        $this->assertStringContainsString('No scene headings', $a->error);
    }

    public function test_review_corrections_and_approval_create_folders_and_breakdown_assets(): void
    {
        $sp = $this->screenplay('Harbour Lights.fountain', self::FOUNTAIN);
        $a = $this->analyse($sp);
        $this->assertSame('ready', $a->status);
        $this->assertSame($sp->current_version_id, $a->asset_version_id); // traceable to exact version

        $lw = Livewire::test(Workspace::class, ['project' => $this->project, 'analysis' => $a]);
        foreach (['script', 'scenes', 'characters', 'locations', 'continuity', 'approve'] as $tab) {
            $lw->set('tab', $tab)->assertOk();
        }

        // Correct a scene, add/merge characters, rename a prop, add a note
        $scene = $a->scenes()->first();
        $lw->call('startSceneEdit', $scene->id)->set('scene.location', 'Old Harbour')->set('scene.characters', 'MAYA, ELI, YOUNG MAYA')->call('saveScene')->assertHasNoErrors();
        $this->assertSame('OLD HARBOUR', $scene->fresh()->location);
        $young = $a->characters()->where('name', 'YOUNG MAYA')->first();
        $maya = $a->characters()->where('name', 'MAYA')->first();
        $lw->set("mergeInto.{$young->id}", $maya->id)->call('mergeCharacter', $young->id);
        $this->assertFalse($a->characters()->where('name', 'YOUNG MAYA')->exists());
        $this->assertNotContains('YOUNG MAYA', $scene->fresh()->characters);
        $letter = $a->props()->where('name', 'Letter')->first();
        $lw->call('startPropEdit', $letter->id)->set('propName', "father's letter")->call('saveProp');
        $this->assertContains("Father's Letter", $scene->fresh()->props);
        $lw->call('startNoteEdit')->set('note.text', 'Maya keeps the coat buttoned in SC02.')->set('note.category', 'wardrobe')->call('saveNote')->assertHasNoErrors();
        $lw->call('toggleCharacter', $a->characters()->where('name', 'ELI')->first()->id);

        // Approve
        $lw->call('approve')->assertHasNoErrors();
        $a->refresh();
        $this->assertSame('approved', $a->status);
        $this->assertTrue($this->project->folders()->where('name', 'Maya')->exists());
        $this->assertFalse($this->project->folders()->where('name', 'Eli')->exists()); // excluded
        $this->assertTrue($this->project->folders()->where('name', 'Scene 01 · Old Harbour (EXT. DUSK)')->exists());
        $this->assertTrue($this->project->folders()->where('name', 'Scene 02 · Harbour Cafe (INT. NIGHT)')->exists());
        $this->assertSame('approved', $a->reportAsset->status);
        $this->assertSame('approved', $a->breakdownAsset->status);
        $this->assertStringContainsString('OLD HARBOUR', Storage::disk('local')->get($a->breakdownAsset->currentVersion->path));
        $this->assertSame($sp->id, $a->breakdownAsset->outgoingLinks()->first()->linked_asset_id);
        $this->assertSame('approved', $this->project->stages()->where('stage', 'breakdown')->value('status'));
        $this->assertSame($a->id, $this->project->approvedAnalysis->id);

        // Locked after approval
        $lw->call('startSceneEdit', $scene->id)->call('saveScene')->assertStatus(422);

        // Reopen, re-approve: no duplicate folders; breakdown files get a new version
        $folders = $this->project->folders()->count();
        $lw2 = Livewire::test(Workspace::class, ['project' => $this->project, 'analysis' => $a->fresh()]);
        $lw2->call('reopen')->call('approve')->assertHasNoErrors();
        $this->assertSame($folders, $this->project->folders()->count());
        $this->assertSame(2, $a->fresh()->breakdownAsset->versions()->count());

        // A new analysis approval supersedes the old one
        $b = $this->analyse($sp);
        Livewire::test(Workspace::class, ['project' => $this->project, 'analysis' => $b])->call('approve');
        $this->assertSame('superseded', $a->fresh()->status);
        $this->assertSame($b->id, $this->project->fresh()->approvedAnalysis->id);
    }

    public function test_screens_render_and_other_users_are_blocked(): void
    {
        $a = $this->analyse($this->screenplay('Harbour Lights.fountain', self::FOUNTAIN));
        $this->get(route('screenplay.index', $this->project))->assertOk()->assertSee('Harbour Lights');
        $this->get(route('screenplay.analysis', [$this->project, $a]).'?tab=script')->assertOk()->assertSee('EXT. HARBOUR - DUSK');

        $this->actingAs(User::factory()->create());
        $this->get(route('screenplay.index', $this->project))->assertForbidden();
        $this->get(route('screenplay.analysis', [$this->project, $a]))->assertForbidden();
    }
}
