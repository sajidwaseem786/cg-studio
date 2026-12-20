<?php

namespace App\Livewire\Post;

use App\Models\Asset;
use App\Models\Project;
use App\Models\ResolveExport;
use App\Services\AssetService;
use App\Services\Post\ResolveExporter;
use App\Services\Post\Timeline;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Export / DaVinci Resolve Handoff: preview of the cut, then a ZIP built in the background. No transitions.
 * V1.41 AM-008: target DaVinci Resolve or InVideo AI (package only — neither has a direct API here), editing
 * objectives, and reimport of an edited file as a new Pending version of an explicitly chosen asset.
 */
#[Layout('layouts.app')]
#[Title('Export for DaVinci Resolve')]
class Export extends Component
{
    use WithFileUploads;

    public string $target = 'resolve';

    public string $objectives = '';

    public $reimportFile = null;

    public string $reimportAsset = '';

    public Project $project;

    public string $scope = 'movie';

    public string $sequence = '';

    public string $scene = '';

    public string $media = 'master';

    public bool $includeTitles = true;

    public bool $includeAudio = true;

    public string $size = '1080';

    public string $notice = '';

    public function mount(Project $project, Timeline $t): void
    {
        $this->authorize('view', $project);
        $o = $t->options($project);
        $this->sequence = (string) ($o['sequences']->first()?->id ?? '');
        $this->scene = (string) ($o['scenes']->first() ?? '');
        $this->objectives = (string) (((array) \App\Support\Admin\Platform::get('integrations'))['invideo_objectives'] ?? '');
    }

    private function ref(): array
    {
        return match ($this->scope) {
            'sequence' => ['storyboard_id' => (int) $this->sequence],
            'scene' => ['scene' => $this->scene],
            default => [],
        };
    }

    private function settings(): array
    {
        return ['media' => $this->media, 'include_titles' => $this->includeTitles, 'include_audio' => $this->includeAudio, 'size' => $this->size,
            'target' => $this->target === 'invideo' ? 'invideo' : 'resolve', 'objectives' => $this->target === 'invideo' ? $this->objectives : ''];
    }

    public function build(ResolveExporter $x): void
    {
        $this->authorize('update', $this->project);
        $this->resetErrorBag();
        try {
            $e = $x->request($this->project, auth()->user(), $this->scope, $this->ref(), $this->settings());
            $this->notice = "Export #{$e->id} is being built. It appears below when it is ready.";
        } catch (ValidationException $e) {
            $this->addError('export', collect($e->errors())->flatten()->first());
        } catch (\RuntimeException $e) {
            $this->addError('export', \App\Support\ProviderText::neutral($e->getMessage()));
        }
    }

    /** AM-008: an edited file comes back as a new Pending version of the chosen asset; the approved version stays pinned. */
    public function reimport(AssetService $assets): void
    {
        $this->authorize('update', $this->project);
        $this->resetErrorBag();
        $this->validate(['reimportFile' => 'required|file|max:'.((int) config('cgstudio.max_upload_mb', 128) * 1024), 'reimportAsset' => 'required'],
            ['reimportAsset.required' => 'Choose the asset this edit is a new version of.']);
        $asset = Asset::where('project_id', $this->project->id)->findOrFail((int) $this->reimportAsset);
        if ($why = $assets->validate($this->reimportFile, auth()->user(), $asset->type)) {
            $this->addError('reimportFile', $why);

            return;
        }
        $v = $assets->addVersion($asset, $this->reimportFile, auth()->user(), 'Reimported from '.($this->target === 'invideo' ? 'InVideo AI' : 'DaVinci Resolve'));
        $this->reset('reimportFile', 'reimportAsset');
        $this->notice = "Reimported as version {$v->version} of “{$asset->title}” — it waits for review. The approved version is unchanged.";
    }

    public function render(ResolveExporter $x, Timeline $t)
    {
        $preview = null;
        $error = null;
        if (! in_array($this->scope, ['movie', 'sequence', 'scene'], true)) {
            $this->scope = 'movie';
        }
        try {
            $ref = $t->validate($this->project, $this->scope, $this->ref());
            $draft = new ResolveExport(['scope' => $this->scope, 'scope_ref' => $ref, 'settings' => $this->settings() + ['size' => $this->size]]);
            $draft->setRelation('project', $this->project);
            $draft->project_id = $this->project->id;
            $preview = $x->events($draft);
        } catch (ValidationException $e) {
            $error = collect($e->errors())->flatten()->first();
        }
        $exports = $this->project->resolveExports()->with('user')->limit(15)->get();

        return view('livewire.post.export', [
            'options' => $t->options($this->project),
            'preview' => $preview,
            'previewError' => $error,
            'exports' => $exports,
            'building' => $exports->contains(fn ($e) => in_array($e->status, ['queued', 'building'], true)),
            'dims' => ResolveExporter::resolution($this->project, $this->size),
            'integrations' => (array) \App\Support\Admin\Platform::get('integrations'),
            'destinations' => Asset::where('project_id', $this->project->id)->whereIn('type', ['video', 'image', 'audio'])->whereNotNull('current_version_id')->orderBy('title')->limit(500)->get(['id', 'title', 'type']),
        ]);
    }
}
