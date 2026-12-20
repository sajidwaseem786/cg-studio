<?php

namespace App\Livewire\Generation;

use App\Models\AiGeneration;
use App\Models\Asset;
use App\Models\PerformanceCapture;
use App\Models\Project;
use App\Models\Shot;
use App\Services\Ai\FalClient;
use App\Services\Ai\PerformanceGenerator;
use App\Services\Ai\ShotFrameGenerator;
use App\Services\Ai\ShotVideoGenerator;
use App\Services\Ai\VoiceGenerator;
use App\Services\Generation\GenerationService;
use App\Support\MediaDuration;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use RuntimeException;

/** Generation workspace for one shot: video, per-character audio, performance capture, takes. */
#[Layout('layouts.app')]
#[Title('Generate shot')]
class Workspace extends Component
{
    use WithFileUploads;

    public const TABS = ['video' => 'Video', 'audio' => 'Audio & voices', 'performance' => 'Performance capture', 'takes' => 'Takes & versions'];

    public Project $project;

    public Shot $shot;

    #[Url]
    public string $tab = 'video';

    public array $video = ['model' => '', 'duration' => '', 'notes' => '', 'negative' => ''];

    public $takeUpload;

    public array $tracks = [];

    public array $trackFiles = [];

    public string $newTrack = '';

    public $perfUpload;

    public array $perf = ['identity' => 'start_frame', 'consent' => false, 'notes' => '', 'client_duration' => '', 'model' => '', 'resolution' => '480p'];

    public string $notice = '';

    public function mount(Project $project, Shot $shot): void
    {
        $this->authorize('view', $project);
        abort_unless($shot->project_id === $project->id, 404);
        if (! array_key_exists($this->tab, self::TABS)) {
            $this->tab = 'video';
        }
        $vm = GenerationService::models('video_models');
        $this->video['model'] = \App\Models\AiModelPreset::pick('final', $vm); // AI Generation Presets choice, else the first model
        $this->video['duration'] = (string) ($vm[$this->video['model']]['durations'][0] ?? 5);
        // Default length: the shortest the model offers that covers the planned shot.
        $d = $vm[$this->video['model']]['durations'] ?? [5];
        $this->video['duration'] = (string) (collect($d)->first(fn ($x) => $x >= (float) $shot->duration_seconds) ?? max($d));
        $this->perf['model'] = \App\Models\AiModelPreset::pick('performance', GenerationService::models('performance_models'));
        $this->updatedPerfModel();
        $this->fillTracks();
    }

    private function fillTracks(): void
    {
        $this->tracks = [];
        foreach ($this->shot->audioTracks()->with('character')->get() as $t) {
            $voice = $t->voice ?? $t->character?->voice ?? ['model' => \App\Models\AiModelPreset::pick('dialogue', GenerationService::models('voice_models')), 'voice_id' => '', 'speed' => 1, 'pitch' => 0, 'emotion' => ''];
            $this->tracks[$t->id] = ['text' => (string) $t->text, 'offset_seconds' => (string) $t->offset_seconds, 'volume' => (string) $t->volume,
                'override' => (bool) $t->voice, 'voice' => $voice + ['speed' => 1, 'pitch' => 0, 'emotion' => '']];
        }
    }

    private function guard(): void
    {
        $this->authorize('update', $this->project);
        $this->resetErrorBag();
        $this->notice = '';
    }

    private function attempt(string $errorKey, callable $fn): bool
    {
        try {
            $fn();

            return true;
        } catch (RuntimeException $e) {
            $this->addError($errorKey, \App\Support\ProviderText::neutral($e->getMessage()));

            return false;
        }
    }

    /* ---------------------------------------------------------------- video */

    public function updatedVideoModel(): void
    {
        $d = GenerationService::model('video_models', $this->video['model'])['durations'] ?? [5];
        if (! in_array((int) $this->video['duration'], $d, true)) {
            $this->video['duration'] = (string) $d[0];
        }
    }

    public function updatedPerfModel(): void
    {
        $r = GenerationService::model('performance_models', $this->perf['model'])['resolutions'] ?? [''];
        if (! in_array($this->perf['resolution'], $r, true)) {
            $this->perf['resolution'] = (string) $r[0];
        }
    }

    public function generateVideo(ShotVideoGenerator $g): void
    {
        $this->guard();
        $this->validate(['video.notes' => 'nullable|string|max:1000', 'video.negative' => 'nullable|string|max:500']);
        if ($this->attempt('video', fn () => $g->start($this->shot, auth()->user(), $this->video))) {
            $this->notice = 'Video job queued. Progress shows below and in the Job queue; the result becomes a new take (Draft).';
        }
    }

    public function generateFrame(string $which, ShotFrameGenerator $g): void
    {
        $this->guard();
        if ($this->attempt('frames', fn () => $g->start($this->shot, $which === 'end' ? 'end' : 'start', auth()->user(), ['model' => 'fal-ai/flux-2-pro/edit', 'notes' => '']))) {
            $this->notice = 'Frame job queued. Approve the new frame in Scenes & Shots when it arrives.';
        }
    }

    public function uploadTake(GenerationService $s): void
    {
        $this->guard();
        $this->validate(['takeUpload' => 'required|file'], [], ['takeUpload' => 'video']);
        if ($this->attempt('takeUpload', fn () => $s->storeShotVideo($this->shot, $this->takeUpload, auth()->user(), 'Uploaded take', null, array_filter([$this->shot->start_frame_asset_id, $this->shot->end_frame_asset_id])))) {
            $this->reset('takeUpload');
            $this->shot->refresh();
            $this->notice = 'Take uploaded as a new version (Draft). Review it in Takes & versions.';
        }
    }

    /* ---------------------------------------------------------------- audio */

    public function syncTracks(GenerationService $s): void
    {
        $this->guard();
        $n = $s->syncTracks($this->shot);
        $this->fillTracks();
        $this->notice = $n ? "{$n} character track(s) added. Each character has its own independent track." : 'Every character in the shot already has a track.';
    }

    public function addTrack(GenerationService $s): void
    {
        $this->guard();
        if ($this->attempt('newTrack', fn () => $s->addTrack($this->shot, $this->newTrack))) {
            $this->newTrack = '';
            $this->fillTracks();
        }
    }

    public function saveTrack(int $id, GenerationService $s): void
    {
        $this->guard();
        $track = $this->shot->audioTracks()->findOrFail($id);
        if ($this->attempt("track_{$id}", fn () => $s->updateTrack($track, $this->tracks[$id] ?? []))) {
            $this->notice = "{$track->character_name} track saved.";
        }
    }

    public function removeTrack(int $id): void
    {
        $this->guard();
        $track = $this->shot->audioTracks()->findOrFail($id);
        $track->delete();
        unset($this->tracks[$id]);
        $this->notice = "{$track->character_name} track removed. Its audio stays in the Asset Library.";
    }

    public function uploadTrack(int $id, GenerationService $s): void
    {
        $this->guard();
        $track = $this->shot->audioTracks()->findOrFail($id);
        $this->validate(["trackFiles.{$id}" => 'required|file'], [], ["trackFiles.{$id}" => 'audio file']);
        if ($this->attempt("trackFiles.{$id}", fn () => $s->storeTrackAudio($track, $this->trackFiles[$id], auth()->user(), 'Uploaded recording'))) {
            unset($this->trackFiles[$id]);
            $this->notice = "Audio added to {$track->character_name}’s track (Draft).";
        }
    }

    public function generateVoice(int $id, VoiceGenerator $g, GenerationService $s): void
    {
        $this->guard();
        $track = $this->shot->audioTracks()->findOrFail($id);
        if (! $this->attempt("track_{$id}", fn () => $s->updateTrack($track, $this->tracks[$id] ?? []))) {
            return;
        }
        if ($this->attempt("track_{$id}", fn () => $g->start($track->refresh(), auth()->user()))) {
            $this->notice = "Voice job queued for {$track->character_name}.";
        }
    }

    /** I12: per-line performance preset on the character's approved voice (identity unchanged, no retraining, free). */
    public function setTrackPerformance(int $id, ?string $presetId, \App\Services\Voice\VoiceStudio $vs, GenerationService $s): void
    {
        $this->guard();
        $track = $this->shot->audioTracks()->with('character')->findOrFail($id);
        $perf = null;
        if ($this->attempt("track_{$id}", function () use ($vs, $track, $presetId, &$perf) { $perf = $vs->setTrackPerformance($track, $presetId ? (int) $presetId : null, auth()->user()); })) {
            $this->notice = $perf ? "{$track->character_name}: “{$perf->name}” delivery for this line." : "{$track->character_name} uses the character default delivery.";
        }
        $this->fillTracks();
    }

    public function reviewTrack(int $id, string $status, GenerationService $s): void
    {
        $this->guard();
        $track = $this->shot->audioTracks()->findOrFail($id);
        abort_unless($track->asset, 404);
        $s->review($track->asset, $status);
        $this->notice = "{$track->character_name} audio is now ".(Asset::STATUSES[$track->asset->fresh()->status] ?? $status).'.';
    }

    /* ---------------------------------------------------------------- performance capture */

    public function uploadPerformance(GenerationService $s): void
    {
        $this->guard();
        $this->validate(['perfUpload' => 'required|file', 'perf.notes' => 'nullable|string|max:1000'], [], ['perfUpload' => 'recording']);
        if ($this->attempt('perfUpload', fn () => $s->createCapture($this->shot, $this->perfUpload, auth()->user(), $this->perf))) {
            $this->reset('perfUpload');
            $this->perf['consent'] = false;
            $this->perf['client_duration'] = '';
            $this->notice = 'Performance saved with the shot’s calibration. Generate the AI video when ready.';
        }
    }

    public function generatePerformance(int $id, PerformanceGenerator $g): void
    {
        $this->guard();
        $capture = $this->shot->performances()->findOrFail($id);
        if ($this->attempt("perf_{$id}", fn () => $g->start($capture, auth()->user(), $this->perf))) {
            $this->notice = 'Performance capture job queued. The result becomes a new take of this shot.';
        }
    }

    /* ---------------------------------------------------------------- takes & jobs */

    public function useTake(int $versionId, GenerationService $s): void
    {
        $this->guard();
        abort_unless($this->shot->videoAsset, 404);
        $s->useVersion($this->shot->videoAsset, $versionId);
        $this->notice = 'That take is now the current version.';
    }

    public function reviewTake(string $status, GenerationService $s): void
    {
        $this->guard();
        abort_unless($this->shot->videoAsset, 404);
        $s->review($this->shot->videoAsset, $status);
        $this->notice = 'Current take is now '.(Asset::STATUSES[$this->shot->videoAsset->fresh()->status] ?? $status).'.';
    }

    public function retry(int $id, GenerationService $s): void
    {
        $this->guard();
        $gen = AiGeneration::where('project_id', $this->project->id)->findOrFail($id);
        if ($this->attempt('jobs', fn () => $s->retry($gen, auth()->user()))) {
            $this->notice = "Job #{$id} retried.";
        }
    }

    public function cancel(int $id, GenerationService $s, FalClient $fal): void
    {
        $this->guard();
        $s->cancel(AiGeneration::where('project_id', $this->project->id)->findOrFail($id), $fal);
        $this->notice = "Job #{$id} cancelled.";
    }

    public function render()
    {
        $shot = $this->shot->load(['startFrame.currentVersion', 'endFrame.currentVersion', 'panel.asset.currentVersion', 'videoAsset.currentVersion',
            'videoAsset.versions.generation', 'storyboard', 'scene']);
        $trackModels = $this->tab === 'audio' ? $shot->audioTracks()->with(['character', 'asset.currentVersion', 'generations'])->get() : collect();
        $captures = $this->tab === 'performance' ? $shot->performances()->with(['source.currentVersion', 'identity.currentVersion', 'generation'])->get() : collect();
        $jobs = AiGeneration::where('project_id', $this->project->id)->where(function ($q) use ($shot, $trackModels) {
            $q->where(fn ($q) => $q->where('subject_type', Shot::class)->where('subject_id', $shot->id))
                ->orWhere(fn ($q) => $q->where('subject_type', \App\Models\ShotAudioTrack::class)->whereIn('subject_id', $shot->audioTracks()->pluck('id')))
                ->orWhere(fn ($q) => $q->where('subject_type', PerformanceCapture::class)->whereIn('subject_id', $shot->performances()->pluck('id')));
        })->latest('id')->limit(15)->get();
        $vcfg = GenerationService::model('video_models', $this->video['model']);
        $list = $this->project->shots()->get(['id', 'position'])->values();
        $i = $list->search(fn ($x) => $x->id === $shot->id);

        return view('livewire.generation.workspace', [
            'aiReady' => FalClient::configured(),
            'videoModels' => GenerationService::models('video_models'),
            'voiceModels' => GenerationService::models('voice_models'),
            'perfPresets' => \App\Services\Voice\VoiceStudio::enabled() ? \App\Models\LibraryPreset::visibleTo(auth()->id())->where('category', \App\Services\Voice\VoiceStudio::PRESET_CATEGORY)->where('field', 'voice|performance')->orderByRaw('user_id is not null')->orderBy('id')->get() : collect(),
            'perfModels' => GenerationService::models('performance_models'),
            'videoEstimate' => GenerationService::estimate($vcfg, (float) $this->video['duration']),
            'prompt' => $this->tab === 'video' ? app(ShotVideoGenerator::class)->buildPrompt($shot, $this->video['notes']) : '',
            'pathText' => app(ShotVideoGenerator::class)->describePath($shot),
            'trackModels' => $trackModels,
            'trackDurations' => $trackModels->mapWithKeys(fn ($t) => [$t->id => $t->asset?->currentVersion
                ? MediaDuration::seconds(Storage::disk($t->asset->currentVersion->disk)->path($t->asset->currentVersion->path)) : null]),
            'captures' => $captures,
            'characters' => $this->project->characters()->orderBy('position')->get(),
            'jobs' => $jobs,
            'running' => $jobs->contains(fn ($j) => $j->isRunning()),
            'prev' => $i > 0 ? $list[$i - 1] : null,
            'next' => $i !== false && $i < $list->count() - 1 ? $list[$i + 1] : null,
        ]);
    }
}
