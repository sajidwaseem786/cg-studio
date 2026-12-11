<?php

namespace App\Services\Shots;

use App\Models\Activity;
use App\Models\Asset;
use App\Models\BridgeShot;
use App\Models\Project;
use App\Models\ProjectFolder;
use App\Models\Shot;
use App\Models\StoryboardPanel;
use App\Models\User;
use App\Services\AssetService;
use App\Services\Characters\CharacterService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use RuntimeException;

/**
 * Module 5 — Cinematic Production Studio. Shot list, cinematography, start/end
 * frames, camera path, lighting, exposure, calibration and optional bridge shots.
 */
class ShotService
{
    public function __construct(private AssetService $assets) {}

    /* ------------------------------------------------------------------ shot list */

    /**
     * Creates shots from storyboard panels that do not have a shot yet. By default only
     * approved storyboards are used; their panel stays linked as the visual reference.
     */
    public function importFromStoryboards(Project $project, bool $approvedOnly = true): int
    {
        $boards = $project->storyboards()->when($approvedOnly, fn ($q) => $q->where('status', 'approved'))->get();
        if ($boards->isEmpty()) {
            throw new RuntimeException($approvedOnly
                ? 'No approved storyboard yet. Approve a storyboard first, or include storyboards that are still in progress.'
                : 'This project has no storyboards yet. Create one in Storyboards, or add shots by hand.');
        }
        $done = $project->shots()->whereNotNull('storyboard_panel_id')->pluck('storyboard_panel_id')->all();
        $pos = (int) $project->shots()->max('position');
        $count = 0;
        DB::transaction(function () use ($project, $boards, $done, &$pos, &$count) {
            foreach ($boards as $board) {
                foreach ($board->panels()->with('scene')->get() as $panel) {
                    if (in_array($panel->id, $done, true)) {
                        continue;
                    }
                    $this->createFromPanel($project, $panel, ++$pos);
                    $count++;
                }
            }
            if ($count) {
                $this->syncStage($project);
                Activity::log($project, 'shots.imported', "{$count} shots created from storyboards");
            }
        });

        return $count;
    }

    public function createFromPanel(Project $project, StoryboardPanel $panel, int $position): Shot
    {
        $scene = $panel->scene;
        $distance = ShotDefaults::distanceFor($panel->framing);

        return $project->shots()->create([
            'storyboard_id' => $panel->storyboard_id, 'storyboard_panel_id' => $panel->id, 'analysis_scene_id' => $panel->analysis_scene_id,
            'scene_number' => $panel->scene_number, 'shot_number' => $panel->shot_number, 'position' => $position,
            'purpose' => $this->purposeFor($panel->framing), 'subject' => $this->subjectFor($panel->characters ?? [], $panel->framing),
            'framing' => $panel->framing, 'angle' => $panel->angle, 'movement' => $panel->movement, 'lens_mm' => ShotDefaults::lensFor($panel->framing),
            'duration_seconds' => $panel->duration_seconds, 'action' => $panel->action, 'dialogue' => $panel->dialogue,
            'characters' => $panel->characters ?? [], 'location' => $panel->location, 'time_of_day' => $panel->time_of_day,
            'director_notes' => $panel->notes,
            'camera_path' => ShotDefaults::cameraPath($panel->movement, $distance, (float) $panel->duration_seconds, $this->heightFor($panel->angle)),
            'lighting' => ShotDefaults::lightingFor($panel->time_of_day, $scene?->setting),
            'exposure' => ShotDefaults::exposure(),
            'calibration' => ShotDefaults::calibration($panel->framing),
        ]);
    }

    /** A shot added by hand (no storyboard panel). */
    public function create(Project $project, string $sceneNumber, ?int $storyboardId = null, ?Shot $after = null): Shot
    {
        $scene = $project->approvedAnalysis?->scenes()->where('number', $sceneNumber)->first();
        if ($storyboardId && ! $project->storyboards()->whereKey($storyboardId)->exists()) {
            throw new RuntimeException('Choose a sequence from this project.');
        }
        $next = (string) ($project->shots()->where('scene_number', $sceneNumber)->get(['shot_number'])->map(fn ($s) => (int) $s->shot_number)->max() + 1);

        return DB::transaction(function () use ($project, $sceneNumber, $storyboardId, $after, $scene, $next) {
            $position = $after ? $after->position + 1 : $this->positionForScene($project, $sceneNumber, $storyboardId);
            $project->shots()->where('position', '>=', $position)->increment('position');
            $shot = $project->shots()->create([
                'storyboard_id' => $storyboardId, 'analysis_scene_id' => $scene?->id, 'scene_number' => $sceneNumber, 'shot_number' => $next,
                'position' => $position, 'purpose' => 'Show the action', 'subject' => $this->subjectFor($scene?->characters ?? [], 'ms'),
                'framing' => 'ms', 'angle' => 'eye', 'movement' => 'static', 'lens_mm' => ShotDefaults::lensFor('ms'), 'duration_seconds' => 3,
                'characters' => [], 'location' => $scene?->location, 'time_of_day' => $scene?->time_of_day,
                'camera_path' => ShotDefaults::cameraPath('static', ShotDefaults::distanceFor('ms'), 3),
                'lighting' => ShotDefaults::lightingFor($scene?->time_of_day, $scene?->setting),
                'exposure' => ShotDefaults::exposure(), 'calibration' => ShotDefaults::calibration('ms'),
            ]);
            $this->syncStage($project);
            Activity::log($project, 'shot.created', "Shot {$shot->code()} added");

            return $shot;
        });
    }

    /** New shots go after the last shot of the same scene (and sequence), or at the end. */
    private function positionForScene(Project $project, string $sceneNumber, ?int $storyboardId): int
    {
        $last = $project->shots()->where('scene_number', $sceneNumber)->when($storyboardId, fn ($q) => $q->where('storyboard_id', $storyboardId))->max('position');

        return $last ? $last + 1 : (int) $project->shots()->max('position') + 1;
    }

    public function update(Shot $shot, array $data): void
    {
        $shot->fill($data);
        if (! $shot->isDirty()) {
            return;
        }
        $shot->save();
        $this->reopen($shot, 'details changed');
    }

    public function duplicate(Shot $shot): Shot
    {
        return DB::transaction(function () use ($shot) {
            $shot->project->shots()->where('position', '>', $shot->position)->increment('position');
            $copy = $shot->replicate(['start_frame_asset_id', 'end_frame_asset_id', 'status', 'approved_at']);
            $copy->fill(['shot_number' => $shot->shot_number.'A', 'position' => $shot->position + 1, 'status' => 'draft'])->save();
            $this->syncStage($shot->project);
            Activity::log($shot->project, 'shot.created', "Shot {$copy->code()} duplicated from {$shot->code()}");

            return $copy;
        });
    }

    public function delete(Shot $shot): void
    {
        $project = $shot->project;
        $code = $shot->code();
        $shot->delete();
        $this->syncStage($project);
        Activity::log($project, 'shot.deleted', "Shot {$code} deleted. Its frames stay in the Asset Library.");
    }

    public function move(Shot $shot, int $dir): void
    {
        $list = $shot->project->shots()->get(['id', 'position'])->values();
        $i = $list->search(fn ($s) => $s->id === $shot->id);
        $j = $i + ($dir > 0 ? 1 : -1);
        if ($i === false || $j < 0 || $j >= $list->count()) {
            return;
        }
        DB::transaction(function () use ($list, $i, $j) {
            $list->each(fn ($s, $k) => $s->position = $k + 1);
            [$list[$i]->position, $list[$j]->position] = [$list[$j]->position, $list[$i]->position];
            $list->each(fn ($s) => Shot::whereKey($s->id)->update(['position' => $s->position]));
        });
    }

    public function renumber(Project $project, string $sceneNumber): void
    {
        $project->shots()->where('scene_number', $sceneNumber)->get()->each(fn ($s, $k) => $s->update(['shot_number' => (string) ($k + 1)]));
    }

    /* ------------------------------------------------------------------ frames */

    /** Frames are stored in 04 Scenes & Shots → the scene's folder. */
    public function folder(Shot $shot): ProjectFolder
    {
        $root = $shot->project->folders()->whereNull('parent_id')->where('code', 'SHT')->firstOrFail();
        $name = $shot->scene ? $shot->scene->folderName() : 'Scene '.StoryboardPanel::pad((string) $shot->scene_number);

        return $shot->project->folders()->firstOrCreate(['parent_id' => $root->id, 'name' => $name],
            ['position' => (int) $root->children()->max('position') + 1]);
    }

    public function setFrame(Shot $shot, string $which, UploadedFile $file, User $user, string $note): Asset
    {
        $this->assertWhich($which);
        if (AssetService::detectType($file) !== 'image') {
            throw new RuntimeException('Start and end frames must be images (JPG, PNG, WebP…).');
        }
        if ($error = $this->assets->validate($file, $user)) {
            throw new RuntimeException($error);
        }

        return DB::transaction(function () use ($shot, $which, $file, $user, $note) {
            $current = $shot->frame($which);
            // Keep versions on the shot's own frame; a linked library image is never overwritten.
            if ($current && $current->context === "{$which}_frame" && $current->shot_ref === $shot->shotCode() && $current->scene_ref === $shot->sceneCode()) {
                $this->assets->addVersion($current, $file, $user, $note);
                $asset = $current->refresh();
            } else {
                $asset = $this->assets->createFromUpload($shot->project, $this->folder($shot), $file, $user);
                $asset->update([
                    'title' => Str::limit("{$shot->code()} — ".Shot::FRAMES[$which], 150, ''),
                    'context' => "{$which}_frame", 'scene_ref' => $shot->sceneCode(), 'shot_ref' => $shot->shotCode(),
                    'tags' => ['shot', "{$which}-frame"],
                ]);
                $asset->update(['base_name' => $this->assets->generateBaseName($shot->project, 'image', $asset->title, $asset->only('scene_ref', 'shot_ref'), $asset->id)]);
                $shot->update(["{$which}_frame_asset_id" => $asset->id]);
            }
            $this->linkFrame($shot, $asset);
            $this->reopen($shot->refresh(), Shot::FRAMES[$which].' changed');
            Activity::log($shot->project, 'shot.frame', "Shot {$shot->code()}: ".Shot::FRAMES[$which]." — {$note}", $asset);

            return $asset;
        });
    }

    public function useLibraryFrame(Shot $shot, string $which, Asset $asset): void
    {
        $this->assertWhich($which);
        if ($asset->project_id !== $shot->project_id || $asset->type !== 'image') {
            throw new RuntimeException('Choose an image from this project.');
        }
        $shot->update(["{$which}_frame_asset_id" => $asset->id]);
        if (! $asset->shot_ref) {
            $asset->update(['scene_ref' => $shot->sceneCode(), 'shot_ref' => $shot->shotCode(), 'context' => "{$which}_frame"]);
        }
        $this->linkFrame($shot, $asset);
        $this->reopen($shot->refresh(), Shot::FRAMES[$which].' changed');
        Activity::log($shot->project, 'shot.frame', "Shot {$shot->code()}: ".Shot::FRAMES[$which]." linked to {$asset->title}", $asset);
    }

    public function clearFrame(Shot $shot, string $which): void
    {
        $this->assertWhich($which);
        $shot->update(["{$which}_frame_asset_id" => null]);
        $this->reopen($shot->refresh(), Shot::FRAMES[$which].' removed');
    }

    /** Approve / reject / review a frame: changes the image's status in the Asset Library. */
    public function setFrameStatus(Shot $shot, string $which, string $status): void
    {
        $this->assertWhich($which);
        $asset = $shot->frame($which);
        if (! $asset) {
            throw new RuntimeException('Add the '.mb_strtolower(Shot::FRAMES[$which]).' first.');
        }
        if (! in_array($status, ['under_review', 'approved', 'rejected'], true) || $asset->status === $status) {
            return;
        }
        // I10: an active Square X (removal mark) on the current version prevents approving it.
        if ($status === 'approved' && \App\Models\FrameAnnotation::where('asset_version_id', $asset->current_version_id)->where('status', 'draft')->get()->contains(fn ($a) => $a->hasErase())) {
            throw new RuntimeException('An active Square X removal mark prevents approval. Remove it in the Review Center, or Reject & Correct.');
        }
        if ($status !== 'under_review' && $asset->status !== 'under_review') {
            $this->assets->changeStatus($asset, 'under_review', true);
        }
        $this->assets->changeStatus($asset->refresh(), $status, true);
        if ($status !== 'approved') {
            $this->reopen($shot->refresh(), Shot::FRAMES[$which].' not approved');
        }
    }

    /** Storyboard image (the panel's reference) → frame asset links, plus character references. */
    private function linkFrame(Shot $shot, Asset $frame): void
    {
        if ($board = $shot->panel?->asset) {
            if ($board->id !== $frame->id) {
                $board->outgoingLinks()->firstOrCreate(['linked_asset_id' => $frame->id, 'relation' => 'storyboard_for']);
            }
        }
        $names = array_map(fn ($n) => CharacterService::displayName($n), $shot->characters ?? []);
        foreach ($shot->project->characters()->whereIn('name', $names)->get() as $character) {
            $ref = $character->approvedReferences()->firstWhere('is_primary', true);
            if ($ref && $ref->asset_id !== $frame->id) {
                $frame->outgoingLinks()->firstOrCreate(['linked_asset_id' => $ref->asset_id, 'relation' => 'references']);
            }
        }
    }

    private function assertWhich(string $which): void
    {
        if (! array_key_exists($which, Shot::FRAMES)) {
            throw new RuntimeException('Unknown frame.');
        }
    }

    /* ------------------------------------------------------------------ review */

    public function setStatus(Shot $shot, string $status): void
    {
        if (! array_key_exists($status, Shot::STATUSES)) {
            throw new RuntimeException('Unknown status.');
        }
        if ($status === 'approved') {
            $missing = collect(Shot::FRAMES)->filter(fn ($label, $w) => $shot->frame($w)?->status !== 'approved')->values();
            if ($missing->isNotEmpty()) {
                throw new RuntimeException('Approve the '.mb_strtolower($missing->implode(' and ')).' first.');
            }
        }
        $shot->update(['status' => $status, 'approved_at' => $status === 'approved' ? now() : null]);
        $this->syncStage($shot->project);
        Activity::log($shot->project, 'shot.status', "Shot {$shot->code()}: ".Shot::STATUSES[$status]);
    }

    /** Any change to an approved shot sends it back to Draft. */
    private function reopen(Shot $shot, string $why): void
    {
        if ($shot->status === 'approved') {
            $shot->update(['status' => 'draft', 'approved_at' => null]);
            $this->syncStage($shot->project);
            Activity::log($shot->project, 'shot.reopened', "Shot {$shot->code()} needs approval again ({$why})");
        }
    }

    /** Shot Planning stage: approved when there is at least one shot and every shot is approved. */
    public function syncStage(Project $project): void
    {
        $statuses = $project->shots()->pluck('status');
        $approved = $statuses->isNotEmpty() && $statuses->every(fn ($s) => $s === 'approved');
        $project->stages()->where('stage', 'shot_planning')->update(['status' => $approved ? 'approved' : 'pending', 'approved_at' => $approved ? now() : null]);
    }

    /* ------------------------------------------------------------------ cinematography */

    public function saveCameraPath(Shot $shot, array $path): array
    {
        $L = ShotDefaults::LIMIT_XY;
        $v = Validator::make($path, [
            'preset' => ['nullable', Rule::in(array_keys(ShotDefaults::PATH_PRESETS) + ['custom' => 'custom'])],
            'subject.x' => ['required', 'numeric', "between:-{$L},{$L}"], 'subject.y' => ['required', 'numeric', "between:-{$L},{$L}"],
            'subject.h' => ['nullable', 'numeric', 'between:0,5'],
            'points' => ['required', 'array', 'min:1', 'max:'.ShotDefaults::MAX_POINTS],
            'points.*.x' => ['required', 'numeric', "between:-{$L},{$L}"], 'points.*.y' => ['required', 'numeric', "between:-{$L},{$L}"],
            'points.*.h' => ['required', 'numeric', 'between:0,50'], 'points.*.t' => ['required', 'numeric', 'min:0', 'max:600'],
            'points.*.ease' => ['required', Rule::in(array_keys(ShotDefaults::EASES))], 'points.*.aim' => ['required', Rule::in(array_keys(ShotDefaults::AIMS))],
            'points.*.heading' => ['nullable', 'numeric', 'between:-180,180'], 'points.*.tilt' => ['nullable', 'numeric', 'between:-90,90'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], ['points.required' => 'Add at least one camera position.', 'points.max' => 'Use at most '.ShotDefaults::MAX_POINTS.' camera positions.']);
        $v->validate();
        $points = collect($path['points'])->map(fn ($p) => ShotDefaults::point((float) $p['x'], (float) $p['y'], (float) $p['t'], (float) $p['h'], $p['ease'], $p['aim'], (float) ($p['heading'] ?? 0), (float) ($p['tilt'] ?? 0)))
            ->sortBy('t')->values();
        if ($points->pluck('t')->unique()->count() !== $points->count()) {
            throw new RuntimeException('Two camera positions have the same time. Give each position its own time.');
        }
        $clean = [
            'preset' => $path['preset'] ?? 'custom',
            'subject' => ['x' => round((float) $path['subject']['x'], 2), 'y' => round((float) $path['subject']['y'], 2), 'h' => round((float) ($path['subject']['h'] ?? 1.7), 2)],
            'points' => $points->all(),
            'notes' => trim((string) ($path['notes'] ?? '')),
        ];
        $shot->update(['camera_path' => $clean]);
        if ($points->last()['t'] > $shot->duration_seconds + 0.01) {
            $shot->update(['duration_seconds' => $points->last()['t']]);
        }
        $this->reopen($shot, 'camera path changed');
        Activity::log($shot->project, 'shot.camera_path', "Shot {$shot->code()}: camera path saved ({$points->count()} positions)");

        return $clean;
    }

    public function saveLighting(Shot $shot, array $l): void
    {
        Validator::make($l, [
            'preset' => ['nullable', 'string', 'max:30'],
            'foreground.key_intensity' => ['required', 'integer', 'between:0,100'], 'foreground.key_kelvin' => ['required', 'integer', 'between:1800,12000'],
            'foreground.key_direction' => ['required', Rule::in(array_keys(ShotDefaults::KEY_DIRECTIONS))],
            'foreground.softness' => ['required', Rule::in(array_keys(ShotDefaults::SOFTNESS))],
            'foreground.fill_ratio' => ['required', Rule::in(array_keys(ShotDefaults::FILL_RATIOS))],
            'foreground.rim' => ['boolean'], 'foreground.rim_intensity' => ['required', 'integer', 'between:0,100'], 'foreground.rim_kelvin' => ['required', 'integer', 'between:1800,12000'],
            'background.intensity' => ['required', 'integer', 'between:0,100'], 'background.kelvin' => ['required', 'integer', 'between:1800,12000'],
            'background.practicals' => ['array'], 'background.practicals.*' => [Rule::in(array_keys(ShotDefaults::PRACTICALS))],
            'background.atmosphere' => ['required', Rule::in(array_keys(ShotDefaults::ATMOSPHERE))],
            'background.notes' => ['nullable', 'string', 'max:1000'], 'notes' => ['nullable', 'string', 'max:2000'],
        ], [], ['foreground.key_kelvin' => 'key colour temperature', 'background.kelvin' => 'background colour temperature'])->validate();
        $fg = $l['foreground'];
        $bg = $l['background'];
        $shot->update(['lighting' => [
            'preset' => $l['preset'] ?? 'custom',
            'foreground' => ['key_intensity' => (int) $fg['key_intensity'], 'key_kelvin' => (int) $fg['key_kelvin'], 'key_direction' => $fg['key_direction'],
                'softness' => $fg['softness'], 'fill_ratio' => $fg['fill_ratio'], 'rim' => (bool) ($fg['rim'] ?? false),
                'rim_intensity' => (int) $fg['rim_intensity'], 'rim_kelvin' => (int) $fg['rim_kelvin']],
            'background' => ['intensity' => (int) $bg['intensity'], 'kelvin' => (int) $bg['kelvin'], 'practicals' => array_values(array_unique($bg['practicals'] ?? [])),
                'atmosphere' => $bg['atmosphere'], 'notes' => trim((string) ($bg['notes'] ?? ''))],
            'notes' => trim((string) ($l['notes'] ?? '')),
        ]]);
        $this->reopen($shot, 'lighting changed');
        Activity::log($shot->project, 'shot.lighting', "Shot {$shot->code()}: lighting saved");
    }

    public function saveExposure(Shot $shot, array $e): void
    {
        Validator::make($e, [
            'subject_ire' => ['required', 'integer', 'between:0,100'], 'background_ire' => ['required', 'integer', 'between:0,100'],
            'highlight_limit' => ['required', 'integer', 'between:50,100'], 'notes' => ['nullable', 'string', 'max:1000'],
        ], [], ['subject_ire' => 'subject IRE', 'background_ire' => 'background IRE'])->validate();
        $shot->update(['exposure' => ['subject_ire' => (int) $e['subject_ire'], 'background_ire' => (int) $e['background_ire'],
            'highlight_limit' => (int) $e['highlight_limit'], 'notes' => trim((string) ($e['notes'] ?? ''))]]);
        $this->reopen($shot, 'exposure targets changed');
        Activity::log($shot->project, 'shot.exposure', "Shot {$shot->code()}: exposure targets saved");
    }

    public function saveCalibration(Shot $shot, array $c): void
    {
        Validator::make($c, [
            'lens_mm' => ['required', 'numeric', 'between:1,1200'], 'camera_height_m' => ['required', 'numeric', 'between:0,100'],
            'subject_distance_m' => ['required', 'numeric', 'between:0.05,1000'], 'accuracy' => ['required', Rule::in(array_keys(ShotDefaults::ACCURACY))],
            'tolerance_m' => ['nullable', 'numeric', 'between:0,100'], 'sensor' => ['required', Rule::in(array_keys(ShotDefaults::SENSORS))],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [], ['lens_mm' => 'lens', 'camera_height_m' => 'camera height', 'subject_distance_m' => 'subject distance', 'tolerance_m' => 'tolerance'])->validate();
        $shot->update(['calibration' => [
            'lens_mm' => round((float) $c['lens_mm'], 1), 'camera_height_m' => round((float) $c['camera_height_m'], 2),
            'subject_distance_m' => round((float) $c['subject_distance_m'], 2), 'accuracy' => $c['accuracy'],
            'tolerance_m' => $c['tolerance_m'] === null || $c['tolerance_m'] === '' ? null : round((float) $c['tolerance_m'], 2),
            'sensor' => $c['sensor'], 'notes' => trim((string) ($c['notes'] ?? '')),
        ]]);
        $this->reopen($shot, 'calibration changed');
        Activity::log($shot->project, 'shot.calibration', "Shot {$shot->code()}: camera calibration saved");
    }

    /* ------------------------------------------------------------------ bridges */

    /**
     * Each pair of consecutive sequences (storyboards with shots): last shot of one, first shot of the next.
     *
     * @return Collection<int, array{from: \App\Models\Storyboard, to: \App\Models\Storyboard, out: ?Shot, in: ?Shot, bridge: ?BridgeShot}>
     */
    public function boundaries(Project $project): Collection
    {
        $boards = $project->storyboards()->with(['shots.startFrame.currentVersion', 'shots.endFrame.currentVersion'])->get()->filter(fn ($b) => $b->shots->isNotEmpty())->values();
        $bridges = $project->bridgeShots()->get()->keyBy(fn ($b) => $b->from_storyboard_id.'-'.$b->to_storyboard_id);

        return $boards->slice(0, max(0, $boards->count() - 1))->values()->map(fn ($from, $i) => [
            'from' => $from, 'to' => $boards[$i + 1], 'out' => $from->shots->last(), 'in' => $boards[$i + 1]->shots->first(),
            'bridge' => $bridges->get($from->id.'-'.$boards[$i + 1]->id),
        ]);
    }

    public function saveBridge(Project $project, int $fromId, int $toId, array $d, bool $approve = false): BridgeShot
    {
        $pair = $this->boundaries($project)->first(fn ($b) => $b['from']->id === $fromId && $b['to']->id === $toId);
        if (! $pair) {
            throw new RuntimeException('These two sequences are not next to each other.');
        }
        Validator::make($d, [
            'mode' => ['required', Rule::in(array_keys(BridgeShot::MODES))],
            'duration_seconds' => ['nullable', 'required_if:mode,bridge', 'numeric', 'between:0.5,10'],
            'continuity' => ['array'], 'continuity.*' => [Rule::in(array_keys(BridgeShot::CONTINUITY))],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], ['duration_seconds.required_if' => 'Enter how long the bridge shot should be (0.5–10 seconds).'], ['duration_seconds' => 'duration'])->validate();
        if ($approve && $d['mode'] === 'bridge') {
            $missing = [];
            if ($pair['out']?->endFrame?->status !== 'approved') {
                $missing[] = "end frame of {$pair['out']?->code()}";
            }
            if ($pair['in']?->startFrame?->status !== 'approved') {
                $missing[] = "start frame of {$pair['in']?->code()}";
            }
            if ($missing) {
                throw new RuntimeException('A bridge uses both boundary frames. Approve the '.implode(' and the ', $missing).' first.');
            }
        }
        $bridge = $project->bridgeShots()->updateOrCreate(['from_storyboard_id' => $fromId, 'to_storyboard_id' => $toId], [
            'from_shot_id' => $pair['out']?->id, 'to_shot_id' => $pair['in']?->id, 'mode' => $d['mode'],
            'duration_seconds' => $d['mode'] === 'bridge' ? (float) $d['duration_seconds'] : null,
            'continuity' => $d['mode'] === 'bridge' ? array_values(array_unique($d['continuity'] ?? [])) : [],
            'notes' => trim((string) ($d['notes'] ?? '')) ?: null,
            'status' => $approve ? 'approved' : 'draft', 'approved_at' => $approve ? now() : null,
        ]);
        Activity::log($project, 'bridge.saved', "{$pair['from']->name} → {$pair['to']->name}: ".BridgeShot::MODES[$d['mode']][0].($approve ? ' (approved)' : ''));

        return $bridge;
    }

    /* ------------------------------------------------------------------ helpers */

    private function purposeFor(string $framing): string
    {
        return match ($framing) {
            'ews', 'ws' => 'Establish the location', 'two', 'ots' => 'Dialogue coverage', 'mcu', 'ms' => 'Dialogue coverage',
            'cu' => 'Emotional beat', 'ecu', 'insert' => 'Reveal a detail', 'pov' => 'Point of view', default => 'Show the action',
        };
    }

    private function subjectFor(array $characters, string $framing): string
    {
        if (in_array($framing, ['ews', 'insert'], true) || ! $characters) {
            return $framing === 'insert' ? 'Object / detail' : 'Environment';
        }

        return collect($characters)->map(fn ($n) => CharacterService::displayName($n))->implode(' & ');
    }

    private function heightFor(string $angle): float
    {
        return match ($angle) {
            'high' => 2.6, 'low' => 0.6, 'overhead' => 4.0, default => 1.6,
        };
    }
}
