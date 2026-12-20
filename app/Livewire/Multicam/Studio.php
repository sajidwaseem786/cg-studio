<?php

namespace App\Livewire\Multicam;

use App\Models\Activity;
use App\Models\AssetVersion;
use App\Models\MulticamSetup;
use App\Models\Project;
use App\Models\Shot;
use App\Services\AssetService;
use App\Services\Generation\GenerationService;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Multi-Camera Studio (V1.40 route multicam): one approved master performance and 2–5 independent camera sources.
 * Locking the master pins its version; unlocking creates a new master revision and marks older camera takes stale.
 * Camera takes can be imported (free). Generating new angles needs a verified reference-video model — none is
 * configured, so the quote shows the estimate but execution stays blocked. Cut list exports a manifest/CSV for relinking
 * in DaVinci Resolve (not a rendered multicam clip).
 */
#[Layout('layouts.app')]
#[Title('Multi-Camera Studio')]
class Studio extends Component
{
    use WithFileUploads;

    public const SIZES = ['Extreme wide', 'Wide', 'Medium wide', 'Medium', 'Medium close-up', 'Close-up', 'Extreme close-up'];

    public const MOVES = ['Static', 'Pan', 'Tilt', 'Dolly in', 'Dolly out', 'Tracking', 'Handheld', 'Crane', 'Zoom'];

    public Project $project;

    #[Url]
    public string $shot = '';

    public ?int $masterVersion = null;

    public float $duration = 5;

    public int $fps = 24;

    public string $sharedNotes = '';

    public bool $permission = false;

    public array $cameras = [];

    public int $active = 0;

    public $masterUpload = null;

    public $cameraUpload = null;

    public string $quoteModel = '';

    public string $quoteWhich = '';

    public ?string $quote = null;

    public string $notice = '';

    public function mount(Project $project): void
    {
        $this->authorize('view', $project);
        $this->project = $project;
        if (! $project->shots()->whereKey((int) $this->shot)->exists()) {
            $this->shot = (string) ($project->shots()->orderBy('position')->value('id') ?? '');
        }
        $this->quoteModel = (string) array_key_first(GenerationService::models('reference_video_models'));
        $this->load();
    }

    private function shotModel(): ?Shot
    {
        return $this->project->shots()->whereKey((int) $this->shot)->first();
    }

    private function setup(): ?MulticamSetup
    {
        return $this->shot !== '' ? MulticamSetup::firstWhere('shot_id', (int) $this->shot) : null;
    }

    private static function camera(int $i, array $over = []): array
    {
        return array_merge(['id' => (string) Str::uuid(), 'name' => $i === 0 ? 'Master wide' : 'Camera '.chr(65 + $i), 'angle' => $i === 0 ? 0 : 35 * (($i % 2) ? 1 : -1) * (int) ceil($i / 2),
            'lens' => $i === 0 ? 24 : 50, 'height' => 1.6, 'distance' => $i === 0 ? 5 : 3, 'tilt' => 0, 'roll' => 0, 'size' => $i === 0 ? 'Wide' : 'Medium close-up',
            'movement' => 'Static', 'notes' => '', 'take_asset_id' => null, 'master_revision' => null], $over);
    }

    private function load(): void
    {
        $s = $this->setup();
        $h = $this->shotModel();
        $this->masterVersion = $s?->master_version_id ?? $h?->videoAsset?->currentVersion?->id;
        $this->duration = (float) ($s?->duration ?? min(30, max(1, (float) ($h?->duration_seconds ?: 5))));
        $this->fps = (int) ($s?->fps ?? 24);
        $this->sharedNotes = (string) $s?->shared_notes;
        $this->cameras = $s?->cameras ?: [self::camera(0), self::camera(1)];
        $this->active = 0;
        $this->quote = null;
    }

    public function updatedShot(): void
    {
        $this->load();
    }

    private function save(array $extra = []): MulticamSetup
    {
        $this->authorize('update', $this->project);
        $this->validate([
            'duration' => 'required|numeric|min:1|max:30', 'fps' => 'required|in:24,25,30',
            'sharedNotes' => 'nullable|string|max:3000', 'cameras' => 'array|min:2|max:5',
            'cameras.*.name' => 'required|string|max:60', 'cameras.*.angle' => 'numeric|min:-180|max:180', 'cameras.*.lens' => 'numeric|min:8|max:300',
            'cameras.*.height' => 'numeric|min:0|max:50', 'cameras.*.distance' => 'numeric|min:0.3|max:200', 'cameras.*.tilt' => 'numeric|min:-90|max:90',
            'cameras.*.roll' => 'numeric|min:-45|max:45', 'cameras.*.size' => 'in:'.implode(',', self::SIZES), 'cameras.*.movement' => 'in:'.implode(',', self::MOVES),
            'cameras.*.notes' => 'nullable|string|max:2000',
        ]);

        return MulticamSetup::updateOrCreate(['shot_id' => (int) $this->shot], array_merge([
            'project_id' => $this->project->id, 'master_version_id' => $this->masterVersion, 'duration' => $this->duration, 'fps' => $this->fps,
            'shared_notes' => $this->sharedNotes, 'cameras' => array_values($this->cameras),
        ], $extra));
    }

    public function updated($name): void
    {
        if (str_starts_with($name, 'cameras.') || in_array($name, ['duration', 'fps', 'sharedNotes'], true)) {
            if ($this->setup()?->master_locked && in_array($name, ['duration', 'fps'], true)) {
                $this->notice = 'Unlock the master to change duration or frame rate.';
                $this->load();

                return;
            }
            $this->save();
            $this->quote = null;
        }
    }

    public function setCount(int $n): void
    {
        $n = max(2, min(5, $n));
        $c = array_slice($this->cameras, 0, $n);
        for ($i = count($c); $i < $n; $i++) {
            $c[] = self::camera($i);
        }
        $this->cameras = $c;
        $this->active = min($this->active, $n - 1);
        $this->save();
    }

    public function chooseMaster(?int $v): void
    {
        if ($this->setup()?->master_locked) {
            $this->notice = 'Unlock the master first.';

            return;
        }
        $this->masterVersion = $v ?: null;
        $this->save();
    }

    public function uploadMaster(AssetService $assets): void
    {
        $this->authorize('update', $this->project);
        $this->validate(['masterUpload' => 'required|file|mimetypes:video/mp4,video/quicktime,video/webm|max:131072']);
        $asset = $assets->createFromUpload($this->project, $assets->folderForType($this->project, 'video'), $this->masterUpload, auth()->user());
        $asset->update(['title' => 'Master performance — shot '.$this->shotModel()->code()]);
        $this->masterUpload = null;
        $this->chooseMaster($asset->current_version_id);
        $this->notice = 'Master uploaded as a new asset.';
    }

    public function lockMaster(): void
    {
        if (! $this->masterVersion || ! $this->permission) {
            $this->notice = 'Choose a master take and confirm you have permission to use it.';

            return;
        }
        $s = $this->save(['master_locked' => true]);
        $s->update(['master_revision' => $s->master_revision + 1]);
        Activity::log($this->project, 'multicam.master', 'Master performance locked for '.$this->shotModel()->code().' (revision '.$s->master_revision.')');
        $this->notice = 'Master approved and locked (revision '.$s->fresh()->master_revision.').';
    }

    public function unlockMaster(): void
    {
        $this->save(['master_locked' => false]);
        $this->notice = 'Master unlocked. Camera takes made against the previous revision are now stale.';
    }

    public function importCamera(AssetService $assets): void
    {
        $this->authorize('update', $this->project);
        $this->validate(['cameraUpload' => 'required|file|mimetypes:video/mp4,video/quicktime,video/webm|max:131072']);
        $s = $this->setup();
        $cam = $this->cameras[$this->active] ?? null;
        if (! $cam || $this->active === 0) {
            $this->notice = 'Camera A is the master; import takes for the other cameras.';

            return;
        }
        $asset = $assets->createFromUpload($this->project, $assets->folderForType($this->project, 'video'), $this->cameraUpload, auth()->user());
        $asset->update(['title' => $cam['name'].' — shot '.$this->shotModel()->code()]);
        $this->cameras[$this->active]['take_asset_id'] = $asset->id;
        $this->cameras[$this->active]['master_revision'] = $s?->master_revision;
        $this->cameraUpload = null;
        $this->save();
        $this->notice = 'Camera take imported as Pending review. Approve it in the Asset Library.';
    }

    /** Cameras B–E that a quote/generation targets. */
    private function targets(string $which)
    {
        return collect($this->cameras)->slice(1)->filter(fn ($c, $i) => $which === 'missing' ? ! $c['take_asset_id'] : $i === $this->active);
    }

    public function quoteCameras(string $which): void
    {
        $s = $this->setup();
        if (! $s?->master_locked) {
            $this->notice = 'Approve & lock the master first.';

            return;
        }
        $targets = $this->targets($which);
        $cfg = GenerationService::models('reference_video_models')[$this->quoteModel] ?? null;
        $secs = $cfg ? max(min($cfg['durations']), min(max($cfg['durations']), (int) ceil($this->duration))) : 0;
        $each = GenerationService::estimate($cfg, $secs);
        $this->quoteWhich = $targets->isEmpty() ? '' : $which;
        $this->quote = $targets->isEmpty() ? 'No cameras to quote.'
            : $targets->count().' camera(s) × '.($each !== null ? \App\Support\Coins::label($each) : 'unknown').' ('.$secs.' s) ≈ '.($each !== null ? \App\Support\Coins::label($each * $targets->count()) : 'unknown')
              .' (fal.ai list price). Camera A is not charged again. Each angle arrives as a new pending take; matching timing is not guaranteed.';
    }

    /** Paid: only from a confirmed quote. One request per camera, submitted once (no automatic retry). */
    public function confirmCameras(\App\Services\Ai\V140Generator $g): void
    {
        $this->authorize('update', $this->project);
        $s = $this->save();
        if ($this->quoteWhich === '' || ! $s->master_locked) {
            $this->notice = 'Quote the cameras first.';

            return;
        }
        $n = 0;
        try {
            foreach ($this->targets($this->quoteWhich)->keys() as $i) {
                $g->startAngle($s->refresh(), $i, auth()->user(), $this->quoteModel, (int) ceil($this->duration));
                $n++;
            }
        } catch (\RuntimeException $e) {
            $this->notice = ($n ? "{$n} camera request(s) sent, then stopped: " : '').\App\Support\ProviderText::neutral($e->getMessage());
            $this->quoteWhich = '';

            return;
        }
        $this->quote = '';
        $this->quoteWhich = '';
        $this->notice = "{$n} camera request(s) sent to fal.ai. Results arrive as pending takes — review each angle before cutting.";
    }

    public function addCut(float $t, int $camera): void
    {
        $s = $this->save();
        $t = round(max(0, min($this->duration, $t)), 2);
        $cuts = collect($s->cuts ?? [])->reject(fn ($c) => abs($c['t'] - $t) < 0.04)->push(['t' => $t, 'camera' => max(0, min(count($this->cameras) - 1, $camera))])->sortBy('t')->values()->all();
        $s->update(['cuts' => $cuts, 'cuts_reviewed' => false]);
    }

    public function removeCut(int $i): void
    {
        $s = $this->setup();
        $cuts = $s->cuts ?? [];
        array_splice($cuts, $i, 1);
        $s->update(['cuts' => $cuts, 'cuts_reviewed' => false]);
    }

    public function toggleReviewed(): void
    {
        $s = $this->setup();
        $s?->update(['cuts_reviewed' => ! $s->cuts_reviewed]);
    }

    public function render()
    {
        $h = $this->shotModel();
        $s = $this->setup();
        $takes = AssetVersion::whereIn('asset_id', collect($this->cameras)->pluck('take_asset_id')->filter())->get()->groupBy('asset_id');
        $sources = collect($this->cameras)->map(function ($c, $i) use ($takes, $s) {
            if ($i === 0) {
                return $this->masterVersion ? AssetVersion::with('asset')->find($this->masterVersion) : null;
            }

            return $c['take_asset_id'] ? $takes[$c['take_asset_id']]?->sortByDesc('version')->first()?->load('asset') : null;
        });

        return view('livewire.multicam.studio', [
            'shots' => $this->project->shots()->orderBy('position')->get(), 'h' => $h, 's' => $s,
            'masters' => $h?->video_asset_id ? AssetVersion::with('asset')->where('asset_id', $h->video_asset_id)->orderByDesc('version')->get() : collect(),
            'sources' => $sources, 'models' => GenerationService::models('reference_video_models'),
        ]);
    }
}
