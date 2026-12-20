<?php

namespace App\Livewire\Screenplay;

use App\Models\Asset;
use App\Models\Project;
use App\Services\Screenplay\ScreenplayAnalysisService;
use App\Services\Screenplay\ScreenplayTextExtractor;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;
use RuntimeException;

#[Layout('layouts.app')]
#[Title('Script')]
class Index extends Component
{
    public Project $project;

    public ?int $configuring = null;   // asset id whose analysis settings are open

    public string $numbering = 'script';

    public bool $caps_props = true;

    public bool $keyword_props = true;

    public bool $continuity = true;

    public string $notice = '';

    public function mount(Project $project): void
    {
        $this->authorize('view', $project);
    }

    #[On('assets-changed')]
    public function refreshList(): void {}

    public function configure(int $assetId): void
    {
        $this->configuring = $this->configuring === $assetId ? null : $assetId;
    }

    public function startAnalysis(ScreenplayAnalysisService $service): void
    {
        $this->authorize('update', $this->project);
        $asset = $this->project->assets()->findOrFail($this->configuring);
        $this->validate(['numbering' => 'in:script,sequential']);
        try {
            $analysis = $service->start($asset, auth()->user(), $this->only('numbering', 'caps_props', 'keyword_props', 'continuity'));
        } catch (RuntimeException $e) {
            $this->addError('analysis', \App\Support\ProviderText::neutral($e->getMessage()));

            return;
        }
        $this->configuring = null;
        $this->notice = "Analysis #{$analysis->id} started for {$asset->title}.";
    }

    /** Fallback when no queue worker is running: run the (fast, rule-based) analysis in this request. */
    public function runNow(int $analysisId, ScreenplayAnalysisService $service): void
    {
        $this->authorize('update', $this->project);
        $analysis = $this->project->analyses()->whereIn('status', ['queued', 'failed'])->findOrFail($analysisId);
        $service->run($analysis);
    }

    public function render()
    {
        $scr = $this->project->folders()->whereNull('parent_id')->where('code', 'SCR')->firstOrFail();
        // Script Analysis holds generated outputs (reports, CSVs), not screenplays.
        $outputIds = ($out = $scr->children()->where('name', 'Script Analysis')->first()) ? $out->descendantIds() : [];
        $scrIds = array_diff($scr->descendantIds(), $outputIds);
        $screenplays = $this->project->assets()->where('type', 'document')->whereIn('folder_id', $scrIds)
            ->where(fn ($q) => $q->whereNull('tags')->orWhere('tags', 'not like', '%script-analysis%'))
            ->with(['currentVersion', 'folder'])->latest('updated_at')->get();
        $analyses = $this->project->analyses()->with(['version', 'user'])->get()->groupBy('asset_id');
        $running = $this->project->analyses()->whereIn('status', ['queued', 'processing'])->exists();

        return view('livewire.screenplay.index', [
            'screenplays' => $screenplays,
            'analyses' => $analyses,
            'approved' => $this->project->approvedAnalysis()->with(['asset', 'version'])->first(),
            'running' => $running,
            'supported' => ScreenplayTextExtractor::SUPPORTED,
            'scrFolder' => $this->project->folders()->whereNull('parent_id')->where('code', 'SCR')->first(),
        ]);
    }
}
