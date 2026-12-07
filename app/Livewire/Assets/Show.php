<?php

namespace App\Livewire\Assets;

use App\Models\Activity;
use App\Models\Asset;
use App\Models\AssetLink;
use App\Models\Project;
use App\Services\AssetService;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;
use Throwable;

#[Layout('layouts.app')]
#[Title('Asset Detail')]
class Show extends Component
{
    use WithFileUploads;

    public Project $project;

    public Asset $asset;

    // Metadata form
    public string $title = '';

    public string $description = '';

    public string $tagsInput = '';

    public string $context = 'reference';

    public string $script_ref = '';

    public string $character_ref = '';

    public string $scene_ref = '';

    public string $shot_ref = '';

    public $folder_id;

    // New version
    public $newVersion;

    public string $versionNote = '';

    // Asset links
    public $linkAssetId = '';

    public string $linkRelation = 'references';

    public string $notice = '';

    public function mount(Project $project, Asset $asset): void
    {
        $this->authorize('view', $project);
        abort_unless($asset->project_id === $project->id, 404);
        $this->fillForm();
    }

    private function fillForm(): void
    {
        $a = $this->asset;
        $this->title = $a->title;
        $this->description = (string) $a->description;
        $this->tagsInput = implode(', ', $a->tags ?? []);
        $this->context = $a->context;
        foreach (['script_ref', 'character_ref', 'scene_ref', 'shot_ref'] as $f) {
            $this->{$f} = (string) $a->{$f};
        }
        $this->folder_id = $a->folder_id;
    }

    public function saveMetadata(): void
    {
        $this->authorize('update', $this->project);
        $data = $this->validate([
            'title' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:5000'],
            'tagsInput' => ['nullable', 'string', 'max:500'],
            'context' => ['required', Rule::in(array_keys(Asset::CONTEXTS))],
            'script_ref' => ['nullable', 'string', 'max:60'],
            'character_ref' => ['nullable', 'string', 'max:100'],
            'scene_ref' => ['nullable', 'string', 'max:30'],
            'shot_ref' => ['nullable', 'string', 'max:30'],
            'folder_id' => ['required', 'integer', Rule::exists('project_folders', 'id')->where('project_id', $this->project->id)],
        ]);

        $tags = collect(explode(',', $data['tagsInput'] ?? ''))->map(fn ($t) => trim($t))->filter()->unique()->take(30)->values()->all();
        $moved = (int) $data['folder_id'] !== $this->asset->folder_id;

        $this->asset->update([
            'title' => $data['title'],
            'description' => $data['description'] ?: null,
            'tags' => $tags ?: null,
            'context' => $data['context'],
            'script_ref' => $data['script_ref'] ?: null,
            'character_ref' => $data['character_ref'] ?: null,
            'scene_ref' => $data['scene_ref'] ?: null,
            'shot_ref' => $data['shot_ref'] ?: null,
            'folder_id' => (int) $data['folder_id'],
        ]);
        Activity::log($this->project, 'asset.updated', 'Updated details of '.$this->asset->title.($moved ? ' and moved it to '.$this->asset->fresh('folder')->folder->name : ''), $this->asset);
        $this->notice = 'Details saved.';
    }

    /** Re-applies automatic naming using the current scene/shot references. */
    public function regenerateName(AssetService $service): void
    {
        $this->authorize('update', $this->project);
        $base = $service->generateBaseName($this->project, $this->asset->type, $this->asset->original_filename,
            $this->asset->only('scene_ref', 'shot_ref'), $this->asset->id);
        if ($base !== $this->asset->base_name) {
            Activity::log($this->project, 'asset.renamed', "Renamed {$this->asset->base_name} to {$base}", $this->asset);
            $this->asset->update(['base_name' => $base]);
        }
        $this->notice = 'Generated name updated. Stored files are unchanged; downloads use the new name.';
    }

    public function setStatus(string $status, AssetService $service): void
    {
        $this->authorize('update', $this->project);
        $service->changeStatus($this->asset, $status);
        $this->notice = 'Status changed to '.$this->asset->statusLabel().'.';
    }

    public function uploadVersion(AssetService $service): void
    {
        $this->authorize('update', $this->project);
        $this->validate(['newVersion' => ['required', 'file'], 'versionNote' => ['nullable', 'string', 'max:255']]);

        if ($error = $service->validate($this->newVersion, auth()->user(), $this->asset->type)) {
            $this->addError('newVersion', $error);

            return;
        }

        try {
            $v = $service->addVersion($this->asset, $this->newVersion, auth()->user(), $this->versionNote ?: null);
        } catch (Throwable $e) {
            report($e);
            $this->addError('newVersion', 'The file could not be saved. Please retry.');

            return;
        }
        $this->reset('newVersion', 'versionNote');
        $this->asset->refresh();
        $this->notice = "Version {$v->version} uploaded. Status reset to Draft for review.";
    }

    /** Non-destructive revert: an earlier version becomes current; history is kept. */
    public function makeCurrent(int $versionId): void
    {
        $this->authorize('update', $this->project);
        $v = $this->asset->versions()->findOrFail($versionId);
        if ($v->id === $this->asset->current_version_id) {
            return;
        }
        $status = $v->id === $this->asset->approved_version_id ? 'approved' : 'draft';
        $this->asset->update(['current_version_id' => $v->id, 'status' => $status, 'status_changed_at' => now()]);
        Activity::log($this->project, 'asset.reverted', "{$this->asset->title}: version {$v->version} is now current", $this->asset);
        $this->notice = "Version {$v->version} is now current (".$this->asset->statusLabel().').';
    }

    public function addLink(): void
    {
        $this->authorize('update', $this->project);
        $this->validate([
            'linkAssetId' => ['required', 'integer', Rule::notIn([$this->asset->id]),
                Rule::exists('assets', 'id')->where('project_id', $this->project->id)],
            'linkRelation' => ['required', Rule::in(array_keys(Asset::RELATIONS))],
        ], [], ['linkAssetId' => 'linked asset']);

        $link = $this->asset->outgoingLinks()->firstOrCreate(['linked_asset_id' => (int) $this->linkAssetId, 'relation' => $this->linkRelation]);
        Activity::log($this->project, 'asset.linked', $this->asset->title.' '.strtolower(Asset::RELATIONS[$this->linkRelation]).' '.$link->linkedAsset->title, $this->asset);
        $this->reset('linkAssetId');
    }

    public function removeLink(int $linkId): void
    {
        $this->authorize('update', $this->project);
        AssetLink::where('id', $linkId)
            ->where(fn ($q) => $q->where('asset_id', $this->asset->id)->orWhere('linked_asset_id', $this->asset->id))
            ->firstOrFail()->delete();
    }

    public function deleteAsset(AssetService $service)
    {
        $this->authorize('update', $this->project);
        if ($this->asset->status === 'approved') {
            $this->notice = 'Approved assets cannot be deleted. Move it back to review first.';

            return null;
        }
        $service->delete($this->asset);

        return $this->redirectRoute('assets.index', $this->project, navigate: true);
    }

    public function render()
    {
        $this->asset->load(['currentVersion', 'approvedVersion', 'folder', 'user', 'versions.user',
            'outgoingLinks.linkedAsset.currentVersion', 'incomingLinks.asset.currentVersion']);

        return view('livewire.assets.show', [
            'folderOptions' => $this->project->load('folders')->folderOptions(),
            'linkable' => $this->project->assets()->whereKeyNot($this->asset->id)->orderBy('title')->get(['id', 'title', 'type', 'context']),
            'activity' => $this->asset->project->activities()->where('asset_id', $this->asset->id)->with('user')->limit(10)->get(),
            'maxMb' => config('cgstudio.max_upload_mb'),
        ]);
    }
}
