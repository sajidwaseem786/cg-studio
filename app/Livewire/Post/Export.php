<?php

namespace App\Livewire\Post;

use App\Models\Project;
use App\Models\ResolveExport;
use App\Services\Post\ResolveExporter;
use App\Services\Post\Timeline;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Export / DaVinci Resolve Handoff: preview of the cut, then a ZIP built in the background. No transitions. */
#[Layout('layouts.app')]
#[Title('Export for DaVinci Resolve')]
class Export extends Component
{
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
        return ['media' => $this->media, 'include_titles' => $this->includeTitles, 'include_audio' => $this->includeAudio, 'size' => $this->size];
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
        }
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
        ]);
    }
}
