<?php

namespace App\Services\Storyboards;

use App\Models\Activity;
use App\Models\AnalysisScene;
use App\Models\Asset;
use App\Models\Project;
use App\Models\ProjectFolder;
use App\Models\Storyboard;
use App\Models\StoryboardPanel;
use App\Models\User;
use App\Services\AssetService;
use App\Services\Characters\CharacterService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class StoryboardService
{
    public function __construct(private AssetService $assets, private StoryboardSketch $sketch) {}

    /** Builds a sequence from the approved breakdown with starter panels for every scene. */
    public function createFromBreakdown(Project $project, string $name, ?array $sceneNumbers = null, bool $starterPanels = true): Storyboard
    {
        $analysis = $project->approvedAnalysis;
        if (! $analysis) {
            throw new RuntimeException('Approve a screenplay breakdown first (Screenplay & Analysis).');
        }
        $scenes = $analysis->scenes()->get()->when($sceneNumbers, fn ($c) => $c->whereIn('number', $sceneNumbers))->values();
        if ($scenes->isEmpty()) {
            throw new RuntimeException('Choose at least one scene.');
        }

        return DB::transaction(function () use ($project, $analysis, $name, $scenes, $starterPanels) {
            $board = $project->storyboards()->create([
                'name' => Str::limit($name, 120, ''), 'screenplay_analysis_id' => $analysis->id,
                'scene_numbers' => $scenes->pluck('number')->values()->all(),
                'position' => (int) $project->storyboards()->max('position') + 1,
            ]);
            if ($starterPanels) {
                foreach ($scenes as $scene) {
                    $this->starterPanels($board, $scene);
                }
            }
            Activity::log($project, 'storyboard.created', "Storyboard “{$board->name}” created with ".$board->panels()->count().' starter panels');

            return $board;
        });
    }

    /**
     * Rule-based starting shots for a scene: an establishing wide, coverage of
     * speaking characters, and an insert of the first prop. Edit freely afterwards.
     */
    public function starterPanels(Storyboard $board, AnalysisScene $scene): void
    {
        $chars = $scene->characters ?? [];
        $base = ['analysis_scene_id' => $scene->id, 'scene_number' => $scene->number, 'location' => $scene->location, 'time_of_day' => $scene->time_of_day];
        $plans = [['framing' => 'ws', 'movement' => 'static', 'characters' => $chars, 'action' => $scene->summary ?: 'Establish '.Str::title(mb_strtolower((string) $scene->location)).'.', 'duration_seconds' => 4]];
        foreach (array_slice($chars, 0, 2) as $name) {
            $plans[] = ['framing' => 'mcu', 'movement' => 'static', 'characters' => [$name], 'action' => Str::title(mb_strtolower($name)).' — reaction / dialogue.', 'duration_seconds' => 3];
        }
        if ($prop = ($scene->props ?? [])[0] ?? null) {
            $plans[] = ['framing' => 'insert', 'movement' => 'static', 'characters' => [], 'action' => "Insert: the {$prop}.", 'duration_seconds' => 2];
        }
        $pos = (int) $board->panels()->max('position');
        foreach ($plans as $i => $p) {
            $board->panels()->create($base + $p + [
                'project_id' => $board->project_id, 'shot_number' => (string) ($i + 1), 'position' => $pos + $i + 1, 'angle' => 'eye',
            ]);
        }
    }

    public function addPanel(Storyboard $board, string $sceneNumber, ?StoryboardPanel $after = null): StoryboardPanel
    {
        $scene = $board->analysis?->scenes()->where('number', $sceneNumber)->first();
        $sceneShots = $board->panels()->where('scene_number', $sceneNumber)->get();
        $next = (string) ($sceneShots->map(fn ($p) => (int) $p->shot_number)->max() + 1);
        $position = $after ? $after->position + 1 : ((int) ($sceneShots->max('position') ?? $board->panels()->max('position')) + 1);
        $board->panels()->where('position', '>=', $position)->increment('position');

        $panel = $board->panels()->create([
            'project_id' => $board->project_id, 'analysis_scene_id' => $scene?->id, 'scene_number' => $sceneNumber, 'shot_number' => $next,
            'position' => $position, 'framing' => $after->framing ?? 'ms', 'characters' => $after?->characters ?? $scene?->characters ?? [],
            'location' => $scene?->location ?? $after?->location, 'time_of_day' => $scene?->time_of_day ?? $after?->time_of_day,
        ]);
        $this->markBoardDraft($board);

        return $panel;
    }

    public function duplicate(StoryboardPanel $panel): StoryboardPanel
    {
        $copy = $this->addPanel($panel->storyboard, $panel->scene_number, $panel);
        $copy->update($panel->only(['framing', 'angle', 'movement', 'action', 'dialogue', 'characters', 'notes', 'duration_seconds']));

        return $copy;
    }

    public function delete(StoryboardPanel $panel): void
    {
        $board = $panel->storyboard;
        $panel->delete(); // the image stays in the Asset Library
        $this->markBoardDraft($board);
    }

    /** Moves a panel one place earlier/later within its scene. */
    public function move(StoryboardPanel $panel, int $dir): void
    {
        $siblings = $panel->storyboard->panels()->where('scene_number', $panel->scene_number)->get()->values();
        $i = $siblings->search(fn ($p) => $p->id === $panel->id);
        $j = $i + $dir;
        if ($i === false || $j < 0 || $j >= $siblings->count()) {
            return;
        }
        $other = $siblings[$j];
        [$a, $b] = [$panel->position, $other->position];
        $panel->update(['position' => $b]);
        $other->update(['position' => $a]);
    }

    /** Renumbers the shots of a scene 1, 2, 3… in board order. */
    public function renumber(Storyboard $board, string $sceneNumber): void
    {
        foreach ($board->panels()->where('scene_number', $sceneNumber)->get()->values() as $i => $p) {
            $p->update(['shot_number' => (string) ($i + 1)]);
            $p->asset?->update(['shot_ref' => $p->fresh()->shotCode()]);
        }
    }

    public function update(StoryboardPanel $panel, array $data): void
    {
        $content = ['framing', 'angle', 'movement', 'action', 'characters', 'shot_number'];
        $changed = collect($content)->contains(fn ($k) => array_key_exists($k, $data) && $data[$k] != $panel->{$k});
        if ($changed && $panel->status === 'approved') {
            $data['status'] = 'under_review';
            $data['approved_at'] = null;
        }
        $panel->update($data);
        $panel->asset?->update(['scene_ref' => $panel->sceneCode(), 'shot_ref' => $panel->shotCode()]);
        if ($changed) {
            $this->markBoardDraft($panel->storyboard);
        }
    }

    public function folder(Storyboard $board): ProjectFolder
    {
        $root = $board->project->folders()->whereNull('parent_id')->where('code', 'STB')->firstOrFail();

        return $board->project->folders()->firstOrCreate(
            ['parent_id' => $root->id, 'name' => Str::limit($board->name, 100, '')],
            ['position' => (int) $root->children()->max('position') + 1]
        );
    }

    /** New image for the panel: first image creates the asset, later ones become new versions. */
    public function setImage(StoryboardPanel $panel, UploadedFile $file, User $user, string $note): Asset
    {
        if (AssetService::detectType($file) !== 'image') {
            throw new RuntimeException('Storyboard panels must be images (JPG, PNG, WebP…).');
        }
        if ($error = $this->assets->validate($file, $user)) {
            throw new RuntimeException($error);
        }

        return DB::transaction(function () use ($panel, $file, $user, $note) {
            if ($panel->asset) {
                $this->assets->addVersion($panel->asset, $file, $user, $note);
                $asset = $panel->asset->refresh();
            } else {
                $asset = $this->assets->createFromUpload($panel->project, $this->folder($panel->storyboard), $file, $user);
                $asset->update([
                    'title' => Str::limit("Storyboard {$panel->code()} — ".$panel->framingLabel(), 150, ''),
                    'context' => 'storyboard', 'scene_ref' => $panel->sceneCode(), 'shot_ref' => $panel->shotCode(),
                    'tags' => ['storyboard', Str::slug($panel->storyboard->name)],
                ]);
                $asset->update(['base_name' => $this->assets->generateBaseName($panel->project, 'image', $asset->title, $asset->only('scene_ref', 'shot_ref'), $asset->id)]);
                $panel->update(['asset_id' => $asset->id]);
            }
            $this->linkCharacterReferences($panel, $asset);
            $panel->update(['status' => 'draft', 'approved_at' => null]);
            $this->markBoardDraft($panel->storyboard);
            Activity::log($panel->project, 'storyboard.image', "Storyboard {$panel->code()}: {$note}", $asset);

            return $asset;
        });
    }

    public function useLibraryImage(StoryboardPanel $panel, Asset $asset): void
    {
        if ($asset->project_id !== $panel->project_id || $asset->type !== 'image') {
            throw new RuntimeException('Choose an image from this project.');
        }
        $panel->update(['asset_id' => $asset->id, 'status' => $asset->status === 'approved' ? 'under_review' : 'draft', 'approved_at' => null]);
        if (! $asset->scene_ref) {
            $asset->update(['scene_ref' => $panel->sceneCode(), 'shot_ref' => $panel->shotCode(), 'context' => 'storyboard']);
        }
        $this->linkCharacterReferences($panel, $asset);
        $this->markBoardDraft($panel->storyboard);
        Activity::log($panel->project, 'storyboard.image', "Storyboard {$panel->code()}: linked image {$asset->title}", $asset);
    }

    public function quickSketch(StoryboardPanel $panel, User $user): Asset
    {
        $path = $this->sketch->render($panel, $panel->project->aspect_ratio ?: '16:9');
        try {
            return $this->setImage($panel, new UploadedFile($path, "storyboard-{$panel->sceneCode()}-{$panel->shotCode()}-sketch.png", null, null, true), $user, 'Quick sketch (free, not AI)');
        } finally {
            @unlink($path);
        }
    }

    /** Links the panel image to the approved identity images of the characters in it. */
    private function linkCharacterReferences(StoryboardPanel $panel, Asset $asset): void
    {
        $names = array_map(fn ($n) => CharacterService::displayName($n), $panel->characters ?? []);
        foreach ($panel->project->characters()->whereIn('name', $names)->get() as $character) {
            $ref = $character->approvedReferences()->firstWhere('is_primary', true);
            if ($ref && $ref->asset_id !== $asset->id) {
                $asset->outgoingLinks()->firstOrCreate(['linked_asset_id' => $ref->asset_id, 'relation' => 'references']);
            }
        }
    }

    public function setStatus(StoryboardPanel $panel, string $status): void
    {
        if (! array_key_exists($status, StoryboardPanel::STATUSES)) {
            throw new RuntimeException('Unknown status.');
        }
        if ($status === 'approved' && ! $panel->asset) {
            throw new RuntimeException('Add an image to this panel before approving it.');
        }
        DB::transaction(function () use ($panel, $status) {
            if ($panel->asset && in_array($status, ['under_review', 'approved', 'rejected'], true) && $panel->asset->status !== $status) {
                if ($status !== 'under_review' && $panel->asset->status !== 'under_review') {
                    $this->assets->changeStatus($panel->asset, 'under_review', true);
                }
                $this->assets->changeStatus($panel->asset->refresh(), $status, true);
            }
            $panel->update(['status' => $status, 'approved_at' => $status === 'approved' ? now() : null]);
            if ($status !== 'approved') {
                $this->markBoardDraft($panel->storyboard);
            }
            Activity::log($panel->project, 'storyboard.panel', "Storyboard {$panel->code()}: ".StoryboardPanel::STATUSES[$status], $panel->asset);
        });
    }

    public function approveBoard(Storyboard $board, User $user): void
    {
        $panels = $board->panels()->get();
        if ($panels->isEmpty()) {
            throw new RuntimeException('This storyboard has no panels.');
        }
        $pending = $panels->filter(fn ($p) => $p->status !== 'approved')->map->code();
        if ($pending->isNotEmpty()) {
            throw new RuntimeException('Approve every panel first. Still pending: '.$pending->take(8)->implode(', ').($pending->count() > 8 ? '…' : ''));
        }
        $board->update(['status' => 'approved', 'approved_at' => now(), 'approved_by' => $user->id]);
        // The Storyboard stage is approved when every storyboard of the project is approved.
        if ($board->project->storyboards()->where('status', '!=', 'approved')->doesntExist()) {
            $board->project->stages()->where('stage', 'storyboard')->update(['status' => 'approved', 'approved_at' => now()]);
        }
        Activity::log($board->project, 'storyboard.approved', "Storyboard “{$board->name}” approved ({$panels->count()} panels)");
    }

    /**
     * Rename / change scenes. Scenes added get starter panels (optional);
     * scenes removed lose their panels (images stay in the Asset Library).
     */
    public function updateBoard(Storyboard $board, string $name, ?string $description, array $sceneNumbers, bool $starterForNew = true): array
    {
        $name = trim($name);
        if ($name === '') {
            throw new RuntimeException('Give the storyboard a name.');
        }
        if ($board->project->storyboards()->where('id', '!=', $board->id)->where('name', $name)->exists()) {
            throw new RuntimeException('Another storyboard in this project already has that name.');
        }
        $wanted = array_map('strval', $sceneNumbers);
        $known = $board->analysis ? $board->analysis->scenes()->orderBy('id')->pluck('number')->map(fn ($n) => (string) $n)->all() : array_map('strval', $board->scene_numbers ?? []);
        // Keep the breakdown's scene order; ignore unknown scene numbers.
        $sceneNumbers = array_values(array_filter($known, fn ($n) => in_array($n, $wanted, true)));
        if (! $sceneNumbers) {
            throw new RuntimeException('A storyboard needs at least one scene.');
        }
        $current = array_map('strval', $board->scene_numbers ?? []);
        $added = array_values(array_diff($sceneNumbers, $current));
        $removed = array_values(array_diff($current, $sceneNumbers));

        DB::transaction(function () use ($board, $name, $description, $sceneNumbers, $added, $removed, $starterForNew) {
            $oldName = $board->name;
            $board->update(['name' => Str::limit($name, 120, ''), 'description' => trim((string) $description) ?: null, 'scene_numbers' => $sceneNumbers]);
            if ($oldName !== $board->name) {
                // Keep the board's sub-folder in 03 Storyboards in step with its name.
                $root = $board->project->folders()->whereNull('parent_id')->where('code', 'STB')->first();
                $folder = $root ? $board->project->folders()->where('parent_id', $root->id)->where('name', Str::limit($oldName, 100, ''))->first() : null;
                $folder?->update(['name' => Str::limit($board->name, 100, '')]);
            }
            if ($removed) {
                $board->panels()->whereIn('scene_number', $removed)->delete();
            }
            if ($added && $starterForNew && $board->analysis) {
                foreach ($board->analysis->scenes()->whereIn('number', $added)->get() as $scene) {
                    $this->starterPanels($board, $scene);
                }
            }
            if ($added) {
                $this->resequence($board);
            }
            if ($added || $removed) {
                $this->markBoardDraft($board);
            }
            Activity::log($board->project, 'storyboard.updated', "Storyboard “{$board->name}” updated"
                .($added ? '; scenes added: '.implode(', ', $added) : '').($removed ? '; scenes removed: '.implode(', ', $removed) : ''));
        });

        return ['added' => $added, 'removed' => $removed];
    }

    /** Deletes the storyboard and its panels. Panel images stay in the Asset Library. */
    public function deleteBoard(Storyboard $board): void
    {
        $project = $board->project;
        DB::transaction(function () use ($board, $project) {
            $name = $board->name;
            $count = $board->panels()->count();
            $board->delete();
            $this->syncStage($project);
            Activity::log($project, 'storyboard.deleted', "Storyboard “{$name}” deleted ({$count} panels). Images kept in the Asset Library.");
        });
    }

    /** Panel positions follow the board's scene order (keeps the animatic in story order). */
    private function resequence(Storyboard $board): void
    {
        $order = array_flip(array_map('strval', $board->scene_numbers ?? []));
        $board->panels()->get()
            ->sortBy(fn ($p) => [$order[(string) $p->scene_number] ?? PHP_INT_MAX, $p->position, $p->id])
            ->values()->each(fn ($p, $i) => $p->position === $i + 1 ?: $p->update(['position' => $i + 1]));
    }

    /** Storyboard stage is approved only when at least one storyboard exists and all are approved. */
    private function syncStage(Project $project): void
    {
        $boards = $project->storyboards()->get();
        $approved = $boards->isNotEmpty() && $boards->every(fn ($b) => $b->status === 'approved');
        $project->stages()->where('stage', 'storyboard')->update(['status' => $approved ? 'approved' : 'pending', 'approved_at' => $approved ? now() : null]);
    }

    private function markBoardDraft(Storyboard $board): void
    {
        if ($board->status === 'approved') {
            $board->update(['status' => 'draft', 'approved_at' => null, 'approved_by' => null]);
            $board->project->stages()->where('stage', 'storyboard')->update(['status' => 'pending', 'approved_at' => null]);
            Activity::log($board->project, 'storyboard.reopened', "Storyboard “{$board->name}” changed — needs approval again");
        }
    }
}
