<?php

namespace App\Livewire\Screenplay;

use App\Models\Project;
use App\Models\ScreenplayImport;
use App\Services\Screenplay\ScreenplayImportService;
use App\Services\Screenplay\ScreenplayRecognizer;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * V1.41.2 AM-025 / AM-027: paste or upload a screenplay in any of the four formats, check the editable preview,
 * then import. Deterministic and free. Duplicates offer view / import as new version / cancel; a duplicate can be
 * removed only when nothing depends on it (dependency summary + confirmation), and restored later.
 */
class Import extends Component
{
    use WithFileUploads;

    #[Locked]
    public Project $project;

    public string $format = 'auto';

    public string $text = '';

    public $file = null;

    public ?int $previewId = null;

    public array $exclude = ['characters' => [], 'locations' => [], 'props' => []];

    public ?int $confirmRemove = null;

    public string $notice = '';

    public string $error = '';

    public bool $open = false;

    public function mount(Project $project): void
    {
        $this->project = $project;
    }

    public function updatedFile(): void
    {
        $this->validate(['file' => 'file|max:2048|mimes:txt,md,fountain,text']);
        $this->text = (string) file_get_contents($this->file->getRealPath());
        $this->open = true;
    }

    public function preview(ScreenplayImportService $svc): void
    {
        $this->authorize('update', $this->project);
        $this->error = $this->notice = '';
        $this->validate(['text' => 'required|string|max:2000000', 'format' => 'in:'.implode(',', array_keys(ScreenplayRecognizer::FORMATS))]);
        try {
            $this->previewId = $svc->preview($this->project, auth()->user(), $this->text, $this->format, $this->file?->getClientOriginalName())->id;
            $this->exclude = ['characters' => [], 'locations' => [], 'props' => []];
        } catch (\RuntimeException $e) {
            $this->error = $e->getMessage();
        }
    }

    private function current(): ?ScreenplayImport
    {
        return $this->previewId ? ScreenplayImport::where('project_id', $this->project->id)->find($this->previewId) : null;
    }

    public function commit(ScreenplayImportService $svc, bool $asNewVersion = false)
    {
        $this->error = '';
        try {
            $analysis = $svc->commit($this->current(), auth()->user(), $this->exclude, $asNewVersion);
        } catch (\RuntimeException $e) {
            $this->error = $e->getMessage();

            return null;
        }

        return $this->redirect(route('screenplay.analysis', [$this->project, $analysis]), navigate: true);
    }

    public function cancel(ScreenplayImportService $svc): void
    {
        if ($i = $this->current()) {
            $svc->cancel($i);
        }
        $this->previewId = null;
    }

    public function remove(int $id, ScreenplayImportService $svc): void
    {
        $this->error = $this->notice = '';
        $import = ScreenplayImport::where('project_id', $this->project->id)->findOrFail($id);
        try {
            $svc->remove($import, auth()->user(), $this->confirmRemove === $id);
            $this->notice = 'Import removed. You can restore it from this list.';
            $this->confirmRemove = null;
        } catch (\RuntimeException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function restore(int $id, ScreenplayImportService $svc): void
    {
        $svc->restore(ScreenplayImport::where('project_id', $this->project->id)->findOrFail($id), auth()->user());
        $this->notice = 'Import restored.';
    }

    public function render(ScreenplayImportService $svc)
    {
        $current = $this->current();
        $imports = ScreenplayImport::where('project_id', $this->project->id)->whereIn('status', ['committed', 'removed'])->latest('id')->limit(10)->get();

        return view('livewire.screenplay.import', [
            'current' => $current, 'p' => $current?->parsed, 'imports' => $imports,
            'deps' => $imports->mapWithKeys(fn ($i) => [$i->id => $svc->dependencies($i)]),
            'duplicate' => $current && $svc->isDuplicate($current),
        ]);
    }
}
