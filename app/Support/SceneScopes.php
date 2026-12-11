<?php

namespace App\Support;

use App\Models\AnalysisScene;
use App\Models\Project;
use App\Models\Shot;
use Illuminate\Support\Collection;

/**
 * Scenes and assignment scopes (sequence / scene / action / shot / asset) for Scene Explanation and
 * Department Briefs, read from the project's approved screenplay breakdown and shots.
 * Prototype "beats" (action scope) are not modelled in the app: the action scope lists each shot's action.
 */
class SceneScopes
{
    public function __construct(public Project $project) {}

    /** @return Collection<int, AnalysisScene> */
    public function scenes(): Collection
    {
        $a = $this->project->approvedAnalysis ?? $this->project->analyses()->first();

        return $a ? $a->scenes()->get() : collect();
    }

    public function scene(?string $id): ?AnalysisScene
    {
        $all = $this->scenes();

        return $all->firstWhere('id', (int) $id) ?? $all->first();
    }

    public static function sceneLabel(AnalysisScene $s): string
    {
        return $s->folderName();
    }

    private function shotsOf(?AnalysisScene $s): Collection
    {
        return $s ? Shot::where('project_id', $this->project->id)->where('analysis_scene_id', $s->id)->orderBy('position')->get() : collect();
    }

    /** @return array<int, array{0:string,1:string}> */
    public function targets(?AnalysisScene $s, string $scope): array
    {
        if (! $s && $scope !== 'asset' && $scope !== 'sequence') {
            return [];
        }

        return match ($scope) {
            'shot' => $this->shotsOf($s)->map(fn ($h) => [(string) $h->id, 'Shot '.$h->scene_number.'.'.$h->shot_number.($h->subject ? ' · '.$h->subject : '')])->all(),
            'action' => $this->shotsOf($s)->filter(fn ($h) => trim((string) $h->action) !== '')->map(fn ($h) => [(string) $h->id, \Illuminate\Support\Str::limit('Shot '.$h->scene_number.'.'.$h->shot_number.' · '.$h->action, 70)])->values()->all(),
            'sequence' => $this->project->storyboards()->orderBy('id')->get()->map(fn ($b) => [(string) $b->id, $b->title ?: 'Sequence '.$b->id])->all(),
            'asset' => $this->project->assets()->latest('id')->limit(200)->get()->map(fn ($a) => [(string) $a->id, $a->name ?: 'Asset '.$a->id])->all(),
            default => [[(string) $s->id, self::sceneLabel($s)]],
        };
    }

    public static function key(?AnalysisScene $s, string $scope, string $target): string
    {
        return implode('|', [$scope, $scope === 'sequence' ? $target : ($s?->id ?? ''), $scope === 'scene' ? '' : $target]);
    }

    /** Fingerprint of a scene's content, to flag published briefs whose scene changed since. */
    public function rev(?AnalysisScene $s): string
    {
        if (! $s) {
            return '';
        }

        return substr(md5($s->updated_at.'|'.$this->shotsOf($s)->max('updated_at').'|'.$this->shotsOf($s)->count()), 0, 12);
    }

    /** Task-relevant excerpt for one brief field (mirrors the prototype's sourceText()). */
    public function sourceText(?AnalysisScene $s, string $scope, string $target, string $field): string
    {
        if (! $s || $scope === 'asset') {
            return '';
        }
        $shots = match ($scope) {
            'shot', 'action' => $this->shotsOf($s)->where('id', (int) $target)->values(),
            'sequence' => Shot::where('project_id', $this->project->id)->where('storyboard_id', (int) $target)->orderBy('position')->get(),
            default => $this->shotsOf($s),
        };
        $scenes = $scope === 'sequence'
            ? $this->scenes()->whereIn('id', $shots->pluck('analysis_scene_id')->unique()->all())->values()
            : collect([$s]);
        $one = in_array($scope, ['shot', 'action'], true) ? $shots->first() : null;

        return match ($field) {
            'description' => $one ? (string) $one->action : $scenes->pluck('summary')->filter()->implode("\n"),
            'characters' => $scenes->map(fn ($x) => implode(', ', (array) $x->characters))->filter()->implode("\n"),
            'dialogue' => $shots->filter(fn ($h) => trim((string) $h->dialogue) !== '')->map(fn ($h) => 'Shot '.$h->scene_number.'.'.$h->shot_number.': '.trim($h->dialogue))->implode("\n"),
            'location' => $scenes->map(fn ($x) => trim(($x->location ?? '').' · '.($x->time_of_day ?? ''), ' ·'))->filter()->implode("\n"),
            'action' => $shots->pluck('action')->filter()->implode("\n"),
            'camera' => $shots->map(fn ($h) => 'Shot '.$h->scene_number.'.'.$h->shot_number.': '.collect([$h->framing, $h->angle, $h->movement, $h->lens_mm ? $h->lens_mm.'mm' : null])->filter()->implode(', '))->implode("\n"),
            'audio' => $shots->map(fn ($h) => 'Shot '.$h->scene_number.'.'.$h->shot_number.': '.rtrim(rtrim(number_format((float) $h->duration_seconds, 1), '0'), '.').'s')->implode("\n"),
            default => '',
        };
    }
}
