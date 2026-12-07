<?php

namespace App\Services\Post;

use App\Models\AssetVersion;
use App\Models\BridgeShot;
use App\Models\Project;
use App\Models\Shot;
use App\Models\StoryboardPanel;
use App\Models\UpscaleJob;
use App\Support\MediaDuration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * The edit order of a project and its scopes (beat, sequence, scene, movie).
 * Movie order = the shot planner order; a planned bridge shot sits right after its outgoing shot.
 * Used by review, upscaling and the DaVinci Resolve export, so all three agree on what a scope contains.
 */
class Timeline
{
    /** @return Collection<int, array{type: string, model: Shot|BridgeShot, label: string, planned: float}> */
    public function entries(Project $project, string $scope = 'movie', array $ref = []): Collection
    {
        $shots = $project->shots()->with(['videoAsset.approvedVersion', 'videoAsset.currentVersion', 'masterAsset.currentVersion', 'storyboard'])->get();
        $shots = match ($scope) {
            'sequence' => $shots->where('storyboard_id', (int) ($ref['storyboard_id'] ?? 0)),
            'scene' => $shots->filter(fn ($s) => (string) $s->scene_number === (string) ($ref['scene'] ?? '')),
            'beat' => $this->beatShots($shots, $ref),
            default => $shots,
        };
        $ids = $shots->pluck('id')->all();
        $bridges = $project->bridgeShots()->where('mode', 'bridge')
            ->with(['videoAsset.approvedVersion', 'videoAsset.currentVersion', 'masterAsset.currentVersion', 'fromStoryboard', 'toStoryboard'])
            ->get()
            // Sequence and movie scopes carry their outgoing bridges; scene / beat only when both ends are inside.
            ->filter(fn ($b) => in_array($b->from_shot_id, $ids, true)
                && (in_array($scope, ['sequence', 'movie'], true) || in_array($b->to_shot_id, $ids, true)))
            ->groupBy('from_shot_id');

        $out = collect();
        foreach ($shots->values() as $shot) {
            $out->push(['type' => 'shot', 'model' => $shot, 'label' => $shot->code(), 'planned' => (float) ($shot->duration_seconds ?: 5)]);
            foreach ($bridges->get($shot->id, []) as $b) {
                $out->push(['type' => 'bridge', 'model' => $b, 'label' => 'Bridge · '.$b->label(), 'planned' => (float) ($b->duration_seconds ?: 3)]);
            }
        }

        return $out;
    }

    private function beatShots(Collection $shots, array $ref): Collection
    {
        $scene = $shots->filter(fn ($s) => (string) $s->scene_number === (string) ($ref['scene'] ?? ''))->values();
        $from = $scene->search(fn ($s) => $s->id === (int) ($ref['from_shot_id'] ?? 0));
        $to = $scene->search(fn ($s) => $s->id === (int) ($ref['to_shot_id'] ?? $ref['from_shot_id'] ?? 0));
        if ($from === false || $to === false) {
            return collect();
        }

        return $scene->slice(min($from, $to), abs($to - $from) + 1);
    }

    /** Throws a validation error when the scope reference does not match the project. */
    public function validate(Project $project, string $scope, array $ref): array
    {
        $fail = fn (string $m) => throw ValidationException::withMessages(['scope' => $m]);
        if (! array_key_exists($scope, UpscaleJob::SCOPES)) {
            $fail('Choose a scope: beat, sequence, scene or movie.');
        }
        $clean = match ($scope) {
            'sequence' => ['storyboard_id' => (int) ($ref['storyboard_id'] ?? 0)],
            'scene' => ['scene' => (string) ($ref['scene'] ?? '')],
            'beat' => ['scene' => (string) ($ref['scene'] ?? ''), 'from_shot_id' => (int) ($ref['from_shot_id'] ?? 0), 'to_shot_id' => (int) ($ref['to_shot_id'] ?? $ref['from_shot_id'] ?? 0)],
            default => [],
        };
        if ($scope === 'sequence' && ! $project->storyboards()->whereKey($clean['storyboard_id'])->exists()) {
            $fail('Choose a sequence.');
        }
        if ($scope === 'scene' && ! $project->shots()->where('scene_number', $clean['scene'])->exists()) {
            $fail('Choose a scene.');
        }
        if ($scope === 'beat' && $this->entries($project, 'beat', $clean)->isEmpty()) {
            $fail('Choose the first and last shot of the beat (both in the same scene).');
        }

        return $clean;
    }

    public function label(Project $project, string $scope, array $ref): string
    {
        return match ($scope) {
            'sequence' => 'Sequence · '.($project->storyboards()->find($ref['storyboard_id'] ?? 0)?->name ?? '?'),
            'scene' => 'Scene SC'.StoryboardPanel::pad((string) ($ref['scene'] ?? '')),
            'beat' => (function () use ($project, $ref) {
                $e = $this->entries($project, 'beat', $ref)->where('type', 'shot');
                $first = $e->first()['model'] ?? null;
                $last = $e->last()['model'] ?? null;

                return 'Beat · '.($first ? $first->code() : '?').($last && $last->id !== $first?->id ? ' – '.$last->shotCode() : '');
            })(),
            default => 'Whole movie',
        };
    }

    /** Choices for the scope pickers: sequences, scenes and the shots of each scene. */
    public function options(Project $project): array
    {
        $shots = $project->shots()->get(['id', 'scene_number', 'shot_number', 'storyboard_id', 'position']);

        return [
            'sequences' => $project->storyboards()->get(['id', 'name'])->filter(fn ($b) => $shots->where('storyboard_id', $b->id)->isNotEmpty())->values(),
            'scenes' => $shots->pluck('scene_number')->unique()->values(),
            'shots' => $shots->groupBy(fn ($s) => (string) $s->scene_number),
        ];
    }

    /** The approved take of a shot or bridge (what is reviewed as final, upscaled and exported). */
    public static function approvedTake(Shot|BridgeShot $m): ?AssetVersion
    {
        $a = $m->videoAsset;
        if (! $a || ! $a->approved_version_id || ($a->status === 'rejected' && $a->current_version_id === $a->approved_version_id)) {
            return null; // never approved, or the approved take itself was rejected later
        }

        return $a->approvedVersion ?? AssetVersion::find($a->approved_version_id);
    }

    /** Seconds of a stored version (read from the file; null when unknown). */
    public static function seconds(?AssetVersion $v): ?float
    {
        return $v ? MediaDuration::seconds(Storage::disk($v->disk)->path($v->path), $v->extension) : null;
    }

    public static function height(?AssetVersion $v): ?int
    {
        return $v ? MediaDuration::height(Storage::disk($v->disk)->path($v->path)) : null;
    }
}
