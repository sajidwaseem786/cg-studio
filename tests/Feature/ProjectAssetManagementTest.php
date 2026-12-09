<?php

namespace Tests\Feature;

use App\Livewire\Assets\FolderExplorer;
use App\Livewire\Assets\Library;
use App\Livewire\Assets\Show;
use App\Livewire\Assets\Uploader;
use App\Livewire\Projects\Edit;
use App\Models\Asset;
use App\Models\Project;
use App\Models\User;
use App\Services\AssetService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ProjectAssetManagementTest extends TestCase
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
        $this->project = $this->user->projects()->create(['title' => 'The Last Harbour', 'type' => 'short_film', 'duration_minutes' => 8]);
    }

    private function upload(string $name = 'Harbour Arrival.png', ?int $folderId = null): Asset
    {
        $file = str_ends_with($name, '.png') ? UploadedFile::fake()->image($name, 40, 30) : UploadedFile::fake()->create($name, 20, 'application/pdf');
        $folder = $folderId ? $this->project->folders()->find($folderId) : app(AssetService::class)->folderForType($this->project, AssetService::detectType($file));

        return app(AssetService::class)->createFromUpload($this->project, $folder, $file, $this->user);
    }

    public function test_new_project_gets_six_default_folders_and_activity(): void
    {
        $this->assertSame(
            ['01 Screenplay', '02 Characters', '03 Storyboards', '04 Scenes & Shots', '05 Audio & Voice', '06 Final Production'],
            $this->project->rootFolders()->pluck('name')->all()
        );
        $this->assertTrue($this->project->activities()->where('action', 'project.created')->exists());
    }

    public function test_module_one_screens_render(): void
    {
        $asset = $this->upload();
        foreach ([route('projects.index'), route('projects.show', $this->project), route('projects.edit', $this->project),
            route('folders.show', $this->project), route('folders.show', [$this->project, $asset->folder_id]),
            route('assets.index', $this->project), route('assets.show', [$this->project, $asset]), route('storage.index')] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_upload_is_auto_named_versioned_and_keeps_original_filename(): void
    {
        $asset = $this->upload('Harbour Arrival.png');

        $this->assertSame('image', $asset->type);
        $this->assertSame('04 Scenes & Shots', $asset->folder->name); // auto by file type
        $this->assertSame('P'.str_pad($this->project->id, 3, '0', STR_PAD_LEFT).'_IMG_harbour-arrival', $asset->base_name);
        $this->assertSame('Harbour Arrival.png', $asset->original_filename);
        $this->assertSame('draft', $asset->status);
        $v = $asset->currentVersion;
        $this->assertSame(1, $v->version);
        $this->assertStringEndsWith('_v001.png', $v->generatedFilename());
        Storage::disk('local')->assertExists($v->path);

        // Same original name → no collision
        $this->assertStringEndsWith('-2', $this->upload('Harbour Arrival.png')->base_name);
        // Searchable by original filename
        $this->assertSame(2, $this->project->assets()->search('Harbour Arrival')->count());
    }

    public function test_uploader_component_stores_file_into_chosen_folder(): void
    {
        $folder = $this->project->folders()->where('code', 'CHR')->first();
        $result = Livewire::test(Uploader::class, ['project' => $this->project])
            ->set('target', (string) $folder->id)
            ->set('file', UploadedFile::fake()->image('maya.jpg'))
            ->call('store')
            ->assertDispatched('assets-changed')
            ->effects['returns'][0];

        $this->assertTrue($result['ok']);
        $this->assertSame($folder->id, $this->project->assets()->first()->folder_id);
    }

    public function test_uploader_rejects_unsupported_and_disguised_files(): void
    {
        $r = Livewire::test(Uploader::class, ['project' => $this->project])
            ->set('file', UploadedFile::fake()->create('virus.exe', 5))->call('store')->effects['returns'][0];
        $this->assertFalse($r['ok']);

        $r = Livewire::test(Uploader::class, ['project' => $this->project])
            ->set('file', UploadedFile::fake()->createWithContent('fake.png', 'not really an image'))->call('store')->effects['returns'][0];
        $this->assertFalse($r['ok']);
        $this->assertSame(0, $this->project->assets()->count());
    }

    public function test_storage_limit_blocks_uploads(): void
    {
        $this->user->forceFill(['storage_limit_bytes' => 1024])->save();
        $r = Livewire::test(Uploader::class, ['project' => $this->project])
            ->set('file', UploadedFile::fake()->create('script.pdf', 50, 'application/pdf'))->call('store')->effects['returns'][0];
        $this->assertFalse($r['ok']);
        $this->assertStringContainsString('storage', $r['error']);
    }

    public function test_review_workflow_versions_and_revert(): void
    {
        $asset = $this->upload();
        Livewire::test(Show::class, ['project' => $this->project, 'asset' => $asset])
            ->call('setStatus', 'approved')->assertStatus(422); // must go through review

        $lw = Livewire::test(Show::class, ['project' => $this->project, 'asset' => $asset]);
        $lw->call('setStatus', 'under_review')->call('setStatus', 'approved');
        $asset->refresh();
        $this->assertSame('approved', $asset->status);
        $this->assertSame($asset->current_version_id, $asset->approved_version_id);

        // New version: approved v1 stays pinned, status back to draft
        $lw->set('newVersion', UploadedFile::fake()->image('harbour-v2.png'))->call('uploadVersion')->assertHasNoErrors();
        $asset->refresh();
        $this->assertSame(2, $asset->currentVersion->version);
        $this->assertSame('draft', $asset->status);
        $this->assertSame(1, $asset->approvedVersion->version);

        // Wrong type for a new version is refused
        $lw->set('newVersion', UploadedFile::fake()->create('x.pdf', 5, 'application/pdf'))->call('uploadVersion')->assertHasErrors('newVersion');

        // Revert to approved v1 restores approved status
        $lw->call('makeCurrent', $asset->approved_version_id);
        $asset->refresh();
        $this->assertSame(1, $asset->currentVersion->version);
        $this->assertSame('approved', $asset->status);
        $this->assertSame(2, $asset->versions()->count());
    }

    public function test_metadata_links_rename_and_approved_delete_protection(): void
    {
        $board = $this->upload('storyboard panel.png');
        $frame = $this->upload('start frame.png');

        Livewire::test(Show::class, ['project' => $this->project, 'asset' => $frame])
            ->set('scene_ref', '01')->set('shot_ref', 'SH03')->set('character_ref', 'Maya')->set('tagsInput', 'dusk, harbour')
            ->set('context', 'start_frame')
            ->call('saveMetadata')->assertHasNoErrors()
            ->call('regenerateName');
        $frame->refresh();
        $this->assertStringContainsString('_IMG_SC01_SH03_start-frame', $frame->base_name);
        $this->assertSame(['dusk', 'harbour'], $frame->tags);
        $this->assertSame(1, $this->project->assets()->search('dusk')->count());

        Livewire::test(Show::class, ['project' => $this->project, 'asset' => $board])
            ->set('linkRelation', 'storyboard_for')->set('linkAssetId', $frame->id)->call('addLink')->assertHasNoErrors();
        $this->assertSame($frame->id, $board->outgoingLinks()->first()->linked_asset_id);
        $this->assertSame(1, $frame->incomingLinks()->count());

        $board->update(['status' => 'approved']);
        Livewire::test(Show::class, ['project' => $this->project, 'asset' => $board])->call('deleteAsset');
        $this->assertModelExists($board);

        $path = $frame->currentVersion->path;
        Livewire::test(Show::class, ['project' => $this->project, 'asset' => $frame])->call('deleteAsset')->assertRedirect();
        $this->assertModelMissing($frame);
        Storage::disk('local')->assertMissing($path);
    }

    public function test_subfolders_can_be_created_renamed_and_deleted_but_defaults_are_fixed(): void
    {
        $root = $this->project->folders()->where('code', 'SHT')->first();
        $lw = Livewire::test(FolderExplorer::class, ['project' => $this->project, 'folder' => $root])
            ->set('newFolder', 'Scene 01')->call('createFolder')->assertHasNoErrors()
            ->set('newFolder', 'Scene 01')->call('createFolder')->assertHasErrors('newFolder');
        $sub = $root->children()->first();

        $asset = $this->upload('shot.png', $sub->id);
        $lw->call('deleteFolder', $sub->id)->assertHasErrors('folders');
        $lw->call('startRename', $sub->id)->set('renameTo', 'Scene 01 · Harbour')->call('renameFolder');
        $this->assertSame('Scene 01 · Harbour', $sub->fresh()->name);

        $this->assertSame(1, Livewire::test(Library::class, ['project' => $this->project])->set('folder', (string) $root->id)->viewData('assets')->total());

        $this->expectException(ModelNotFoundException::class); // default folders are fixed
        $lw->call('deleteFolder', $root->id);
    }

    public function test_project_can_be_edited_and_soft_deleted(): void
    {
        Livewire::test(Edit::class, ['project' => $this->project])
            ->set('title', 'Harbour (Final)')->set('status', 'active')->call('save')->assertHasNoErrors();
        $this->assertSame('Harbour (Final)', $this->project->fresh()->title);

        Livewire::test(Edit::class, ['project' => $this->project])->call('deleteProject')->assertRedirect(route('projects.index'));
        $this->assertSoftDeleted($this->project);
    }

    public function test_other_users_cannot_access_project_or_files(): void
    {
        $asset = $this->upload();
        $this->actingAs(User::factory()->create());

        $this->get(route('projects.show', $this->project))->assertForbidden();
        $this->get(route('assets.index', $this->project))->assertForbidden();
        $this->get(route('assets.show', [$this->project, $asset]))->assertForbidden();
        $this->get(route('assets.file', $asset->current_version_id))->assertNotFound();
        $this->get(route('projects.edit', $this->project))->assertForbidden();
    }

    public function test_file_route_previews_and_downloads_with_generated_name(): void
    {
        $asset = $this->upload();
        $v = $asset->currentVersion;
        $this->get(route('assets.file', $v))->assertOk();
        $this->get(route('assets.file', ['version' => $v, 'download' => 1]))
            ->assertOk()->assertDownload($v->generatedFilename());
    }

    public function test_file_route_answers_range_requests_so_players_can_seek(): void
    {
        $v = $this->upload()->currentVersion;
        $this->get(route('assets.file', $v), ['Range' => 'bytes=0-9'])
            ->assertStatus(206)->assertHeader('Accept-Ranges', 'bytes')->assertHeader('Content-Length', '10');
    }

    public function test_project_cover_uses_only_approved_images_and_falls_back_to_the_artwork(): void
    {
        $draft = $this->upload('Draft Look.png');
        $this->assertNull($this->project->coverVersion());
        $this->get(route('projects.index'))->assertOk()->assertSee('viewBox="0 0 240 140"', false)->assertDontSee(route('assets.file', $draft->current_version_id));

        // A draft image cannot be chosen.
        Livewire::test(Edit::class, ['project' => $this->project])->set('cover_asset_id', $draft->id)->call('save')->assertHasErrors('cover_asset_id');

        $draft->update(['status' => 'approved']);
        Livewire::test(Edit::class, ['project' => $this->project])->set('cover_asset_id', $draft->id)->call('save')->assertHasNoErrors();
        $this->assertSame($draft->current_version_id, $this->project->fresh()->coverVersion()->id);
        $this->get(route('projects.index'))->assertSee(route('assets.file', $draft->current_version_id), false);

        // If the chosen cover is no longer approved, the tile goes back to automatic / artwork.
        $draft->update(['status' => 'rejected']);
        $this->assertNull($this->project->fresh()->coverVersion());

        // Automatic: the first approved start frame wins over nothing chosen.
        Livewire::test(Edit::class, ['project' => $this->project])->set('cover_asset_id', '')->call('save')->assertHasNoErrors();
        $frame = $this->upload('Start Frame.png');
        $frame->update(['status' => 'approved']);
        $this->project->shots()->create(['scene_number' => '1', 'shot_number' => '1', 'position' => 1, 'start_frame_asset_id' => $frame->id]);
        $this->assertSame($frame->current_version_id, $this->project->fresh()->coverVersion()->id);
    }
}
