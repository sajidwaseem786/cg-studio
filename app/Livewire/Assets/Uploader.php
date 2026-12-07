<?php

namespace App\Livewire\Assets;

use App\Models\Project;
use App\Models\ProjectFolder;
use App\Services\AssetService;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Throwable;

/**
 * Upload queue: the browser uploads files one at a time with per-file progress,
 * then calls store() for each. Failed items can be retried individually.
 */
class Uploader extends Component
{
    use WithFileUploads;

    #[Locked]
    public int $projectId;

    public $file;

    public string $target = 'auto';

    public function mount(Project $project, ?ProjectFolder $folder = null): void
    {
        $this->authorize('update', $project);
        $this->projectId = $project->id;
        $this->target = $folder && $folder->project_id === $project->id ? (string) $folder->id : 'auto';
    }

    public function store(): array
    {
        $project = Project::findOrFail($this->projectId);
        $this->authorize('update', $project);
        $service = app(AssetService::class);

        try {
            if (! $this->file instanceof TemporaryUploadedFile) {
                return ['ok' => false, 'error' => 'Upload was not received. Please retry.'];
            }
            if ($error = $service->validate($this->file, auth()->user())) {
                return ['ok' => false, 'error' => $error, 'fatal' => true];
            }

            $folder = $this->target === 'auto'
                ? $service->folderForType($project, AssetService::detectType($this->file))
                : $project->folders()->findOrFail((int) $this->target);

            $asset = $service->createFromUpload($project, $folder, $this->file, auth()->user());
            $this->dispatch('assets-changed');

            return [
                'ok' => true,
                'name' => $asset->currentVersion->generatedFilename(),
                'folder' => $folder->name,
                'url' => route('assets.show', [$project, $asset]),
            ];
        } catch (Throwable $e) {
            report($e);

            return ['ok' => false, 'error' => 'The server could not save this file. Please retry.'];
        } finally {
            $this->file?->delete();
            $this->reset('file');
        }
    }

    public function render()
    {
        $project = Project::with('folders')->findOrFail($this->projectId);

        return view('livewire.assets.uploader', [
            'folderOptions' => $project->folderOptions(),
            'extensions' => collect(config('cgstudio.asset_types'))->flatMap(fn ($t) => $t['extensions'])->values(),
            'maxMb' => config('cgstudio.max_upload_mb'),
        ]);
    }
}
