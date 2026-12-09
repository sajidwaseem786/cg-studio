<?php

namespace App\Livewire\World;

use App\Models\Activity;
use App\Models\Asset;
use App\Models\PrevizMotion;
use App\Models\PrevizWorld;
use App\Models\Project;
use App\Models\Shot;
use App\Services\AssetService;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * 3D World & Action Previz (prototype V1.23 "w29/b30"): a free, local geometric rehearsal of a shot.
 * The canvas runs in the browser (resources/js/world.js); this component stores the blocking per shot,
 * the recorded / imported motion reference versions (as versions of the shot's previz video asset)
 * and links an approved version to the shot. Nothing here calls fal.ai.
 */
#[Layout('layouts.app')]
#[Title('3D World & Action Previz')]
class Previz extends Component
{
    use WithFileUploads;

    public const WORLDS = ['Harbour', 'City street', 'Warehouse', 'Forest', 'Studio'];

    public const ACTIONS = ['Stand', 'Walk', 'Run', 'Dodge', 'Jump', 'Turn'];

    public const MOVES = ['Static', 'Tracking', 'Dolly in', 'Orbit', 'Crane', 'Custom path'];

    public const ELEMENT_TYPES = ['Wall', 'Door / passage', 'Barrier', 'Crate', 'Table', 'Vehicle', 'Supporting actor', 'Prop / object', 'Stairs', 'Window',
        'Chair', 'Tree', 'Building', 'Animal', 'Crowd', 'Truck', 'Motorcycle', 'Bicycle', 'Bus', 'Boat'];

    public const MAX_SECONDS = 30;

    public Project $project;

    #[Url]
    public ?int $shot = null;

    public $clip = null;

    public function mount(Project $project): void
    {
        $this->authorize('view', $project);
        $this->project = $project;
        if (! $this->shot || ! $project->shots()->whereKey($this->shot)->exists()) {
            $this->shot = $project->shots()->orderBy('position')->value('id');
        }
    }

    private function currentShot(): ?Shot
    {
        return $this->shot ? $this->project->shots()->find($this->shot) : null;
    }

    private function guard(): Shot
    {
        $this->authorize('update', $this->project);
        $shot = $this->currentShot();
        abort_unless($shot, 404);

        return $shot;
    }

    /** Defaults for a shot without saved blocking (prototype values). */
    private function defaults(Shot $shot): array
    {
        return ['world' => 'Harbour', 'action' => 'Walk', 'move' => 'Tracking', 'duration' => (float) min(self::MAX_SECONDS, max(1, round((float) $shot->duration_seconds) ?: 5)),
            't' => 0, 'yaw' => 20, 'dist' => 9, 'height' => 2.2, 'fov' => 52, 'travel' => 5, 'keys' => [], 'elements' => [], 'target' => ''];
    }

    /** Cleans the browser state: only known keys, numbers clamped, element list bounded. */
    private function clean(array $s, Shot $shot): array
    {
        $d = $this->defaults($shot);
        $num = fn ($k, $min, $max) => (float) (is_numeric($s[$k] ?? null) ? max($min, min($max, (float) $s[$k])) : $d[$k]);
        $out = [
            'world' => in_array($s['world'] ?? '', self::WORLDS, true) ? $s['world'] : $d['world'],
            'action' => in_array($s['action'] ?? '', self::ACTIONS, true) ? $s['action'] : $d['action'],
            'move' => in_array($s['move'] ?? '', self::MOVES, true) ? $s['move'] : $d['move'],
            'duration' => $num('duration', 1, self::MAX_SECONDS), 'yaw' => $num('yaw', -180, 180), 'dist' => $num('dist', 3, 20),
            'height' => $num('height', .3, 7), 'fov' => $num('fov', 25, 85), 'travel' => $num('travel', 0, 10),
            'target' => mb_substr((string) ($s['target'] ?? ''), 0, 60), 't' => 0,
        ];
        $out['keys'] = collect($s['keys'] ?? [])->take(50)->filter(fn ($k) => is_array($k))->map(fn ($k) => [
            't' => max(0, min(1, (float) ($k['t'] ?? 0))), 'yaw' => max(-180, min(180, (float) ($k['yaw'] ?? 0))), 'dist' => max(3, min(20, (float) ($k['dist'] ?? 9))),
            'height' => max(.3, min(7, (float) ($k['height'] ?? 2))), 'fov' => max(25, min(85, (float) ($k['fov'] ?? 52))),
        ])->values()->all();
        $out['elements'] = collect($s['elements'] ?? [])->take(80)->filter(fn ($e) => is_array($e) && in_array($e['type'] ?? '', self::ELEMENT_TYPES, true))->map(fn ($e) => [
            'id' => mb_substr((string) ($e['id'] ?? ''), 0, 30), 'type' => $e['type'], 'name' => mb_substr((string) ($e['name'] ?? $e['type']), 0, 60),
            'x' => max(-14, min(14, (float) ($e['x'] ?? 0))), 'z' => max(-14, min(14, (float) ($e['z'] ?? 0))),
            'endX' => max(-14, min(14, (float) ($e['endX'] ?? 0))), 'endZ' => max(-14, min(14, (float) ($e['endZ'] ?? 0))),
            'y' => max(0, min(6, (float) ($e['y'] ?? 0))), 'w' => max(.1, min(10, (float) ($e['w'] ?? 1))), 'h' => max(.1, min(8, (float) ($e['h'] ?? 1))),
            'l' => max(.1, min(10, (float) ($e['l'] ?? 1))), 'rotation' => max(-180, min(180, (float) ($e['rotation'] ?? 0))),
            'moving' => (bool) ($e['moving'] ?? false), 'color' => preg_match('/^#[0-9a-f]{6}$/i', (string) ($e['color'] ?? '')) ? $e['color'] : '#849ba5',
        ])->values()->all();

        return $out;
    }

    /** Autosave from the browser. $changed = the blocking changed (older motion versions become outdated). */
    public function saveState(array $state, bool $changed = true): int
    {
        $shot = $this->guard();
        $world = PrevizWorld::firstOrNew(['shot_id' => $shot->id], ['project_id' => $this->project->id, 'block_rev' => 0]);
        $world->state = $this->clean($state, $shot);
        if ($changed && $world->exists) {
            $world->block_rev++;
        }
        $world->save();

        return $world->block_rev;
    }

    /** Stores the uploaded clip ($this->clip) as a new motion version of this shot. */
    public function storeMotion(array $meta, AssetService $assets): array
    {
        $shot = $this->guard();
        $this->validate(['clip' => ['required', 'file', 'mimetypes:video/webm,video/mp4,video/quicktime,video/x-matroska,application/octet-stream', 'max:'.(config('cgstudio.max_upload_mb') * 1024)]], [], ['clip' => 'motion clip']);
        $duration = (float) ($meta['duration'] ?? 0);
        if ($duration <= 0 || $duration > self::MAX_SECONDS + .05) {
            $this->reset('clip');

            return $this->payload('Use a clip of 30 seconds or less. Trim it before import.');
        }
        if ($error = $assets->validate($this->clip, auth()->user(), 'video')) {
            $this->reset('clip');

            return $this->payload($error);
        }

        $world = PrevizWorld::where('shot_id', $shot->id)->first();
        $source = in_array($meta['source'] ?? '', ['Local geometric proxy', 'Imported reference', 'Screen capture'], true) ? $meta['source'] : 'Imported reference';
        $motion = DB::transaction(function () use ($shot, $assets, $world, $source, $duration, $meta) {
            $asset = $this->motionAsset($shot);
            if ($asset) {
                $version = $assets->addVersion($asset, $this->clip, auth()->user(), 'Previz motion · '.$source);
            } else {
                $asset = $assets->createFromUpload($this->project, $assets->folderForType($this->project, 'video'), $this->clip, auth()->user());
                $asset->update(['title' => 'Previz motion — shot '.$shot->code(), 'context' => 'shot', 'scene_ref' => $shot->sceneCode(), 'shot_ref' => $shot->shotCode(),
                    'description' => '3D World & Action Previz motion reference (geometric proxy, not final footage).']);
                $version = $asset->currentVersion;
            }

            return PrevizMotion::create([
                'project_id' => $this->project->id, 'shot_id' => $shot->id, 'asset_version_id' => $version->id,
                'version' => (int) PrevizMotion::where('shot_id', $shot->id)->max('version') + 1,
                'name' => mb_substr((string) ($meta['name'] ?? 'World action rehearsal'), 0, 150), 'source' => $source,
                'duration' => round($duration, 2), 'status' => 'pending', 'block_rev' => $world?->block_rev ?? 0,
                'snapshot' => ['state' => $world?->state],
            ]);
        });
        $this->reset('clip');
        Activity::log($this->project, 'previz.recorded', "Shot {$shot->code()}: previz motion V{$motion->version} added ({$source})");

        return $this->payload('Motion version recorded. Review and approve or reject.', $motion->id);
    }

    private function motionAsset(Shot $shot): ?Asset
    {
        $id = PrevizMotion::where('shot_id', $shot->id)->latest('id')->first()?->assetVersion?->asset_id;

        return $id ? Asset::find($id) : null;
    }

    /** Approves a current pending version and links it to the shot. */
    public function approveMotion(int $id): array
    {
        $shot = $this->guard();
        $m = PrevizMotion::where('shot_id', $shot->id)->findOrFail($id);
        $rev = (int) PrevizWorld::where('shot_id', $shot->id)->value('block_rev');
        if ($m->status !== 'pending' || $m->block_rev !== $rev) {
            return $this->payload('Record or import a current pending motion version first.', $m->id);
        }
        $m->update(['status' => 'approved']);
        $asset = $m->assetVersion->asset;
        $asset->update(['status' => 'approved', 'approved_version_id' => $m->asset_version_id, 'status_changed_at' => now()]);
        $shot->update(['previz_motion_id' => $m->id]);
        Activity::log($this->project, 'previz.approved', "Shot {$shot->code()}: previz motion V{$m->version} approved and linked");

        return $this->payload('Approved motion reference automatically linked to shot '.$shot->code().'. Production frames unchanged.', $m->id);
    }

    public function rejectMotion(int $id): array
    {
        $shot = $this->guard();
        $m = PrevizMotion::where('shot_id', $shot->id)->findOrFail($id);
        if ($m->status === 'rejected') {
            return $this->payload('', $m->id);
        }
        $m->update(['status' => 'rejected']);
        if ($shot->previz_motion_id === $m->id) {
            $shot->update(['previz_motion_id' => null]);
            $asset = $m->assetVersion->asset;
            if ($asset->approved_version_id === $m->asset_version_id) {
                $asset->update(['status' => 'rejected', 'status_changed_at' => now()]);
            }
        }
        Activity::log($this->project, 'previz.rejected', "Shot {$shot->code()}: previz motion V{$m->version} rejected");

        return $this->payload('Motion version rejected. Previous generated assets remain unchanged.', $m->id);
    }

    /** Re-links an earlier approved version (still matching the current blocking). */
    public function activateMotion(int $id): array
    {
        $shot = $this->guard();
        $m = PrevizMotion::where('shot_id', $shot->id)->where('status', 'approved')->findOrFail($id);
        $shot->update(['previz_motion_id' => $m->id]);
        $m->assetVersion->asset->update(['approved_version_id' => $m->asset_version_id, 'status' => 'approved']);

        return $this->payload('Approved motion reference linked to shot '.$shot->code().'.', $m->id);
    }

    /** Versions + link state for the browser. */
    private function payload(string $notice = '', ?int $selected = null): array
    {
        $shot = $this->currentShot();

        return ['notice' => $notice, 'selected' => $selected, 'linked' => $shot?->fresh()->previz_motion_id, 'versions' => $this->versions($shot)];
    }

    private function versions(?Shot $shot): array
    {
        return $shot ? PrevizMotion::where('shot_id', $shot->id)->orderBy('version')->with('assetVersion')->get()->map(fn ($m) => [
            'id' => $m->id, 'version' => $m->version, 'name' => $m->name, 'source' => $m->source, 'duration' => $m->duration,
            'status' => ucfirst($m->status), 'blockRev' => $m->block_rev,
            'url' => route('assets.file', $m->asset_version_id), 'download' => route('assets.file', [$m->asset_version_id, 'download' => 1]),
        ])->all() : [];
    }

    public function render()
    {
        $shot = $this->currentShot();
        $shots = $this->project->shots()->with('scene')->orderBy('position')->get();
        $world = $shot ? PrevizWorld::where('shot_id', $shot->id)->first() : null;
        $refs = [];
        if ($shot) {
            foreach (['Start frame' => $shot->frame('start'), 'End frame' => $shot->frame('end'), 'Storyboard panel' => $shot->panel?->asset] as $role => $a) {
                $v = $a?->approvedVersion ?? $a?->currentVersion;
                if ($a && $v) {
                    $refs[] = ['role' => $role, 'name' => $a->title, 'id' => $a->base_name, 'url' => $a->type === 'image' ? route('assets.file', $v) : null];
                }
            }
        }
        $first = $shots->first();

        return view('livewire.world.previz', [
            'currentShot' => $shot,
            'payload' => $shot ? [
                'shot' => $shot->id,
                'shots' => $shots->map(fn ($s) => ['id' => $s->id, 'label' => trim(($s->scene?->folderName() ?? 'Scene '.$s->sceneCode()).' / '.$s->code().' — '.mb_strimwidth((string) ($s->subject ?: $s->action), 0, 60, '…'))])->all(),
                'action' => (string) ($shot->action ?: $shot->subject),
                'planned' => (float) $shot->duration_seconds,
                'cast' => array_values($shot->characters ?? []),
                'fps' => (int) ($this->project->frame_rate ?: 24),
                'state' => array_merge($this->defaults($shot), $world?->state ?? []),
                'blockRev' => (int) ($world?->block_rev ?? 0),
                'versions' => $this->versions($shot),
                'linked' => $shot->previz_motion_id,
                'refs' => $refs,
                'canEdit' => auth()->user()->can('update', $this->project),
                'urls' => [
                    'shot' => route('world.index', $this->project).'?shot=',
                    'director' => route('shots.show', [$this->project, $shot, 'tab' => 'camera']),
                    'assets' => route('characters.index', $this->project),
                    'final' => route('generation.shot', [$this->project, $shot]),
                    'ai' => route('presets.ai', ['group' => 'video', 'task' => 'final']),
                    'presets' => route('presets.index', ['category' => 'camera', 'control' => 'camera|movement']),
                ],
            ] : null,
            'shotsUrl' => route('shots.index', $this->project),
        ]);
    }
}
