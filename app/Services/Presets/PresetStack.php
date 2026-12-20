<?php

namespace App\Services\Presets;

use App\Models\Activity;
use App\Models\GenerationQuote;
use App\Models\LibraryPreset;
use App\Models\PresetAssignment;
use App\Models\Project;
use App\Models\Shot;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * V1.41.2 AM-024 / AM-029 / §07: multiple presets per level, stored as assignments with canonical preset id + version.
 * Adding a preset that disagrees with one already at the same level returns the conflicts and saves nothing
 * until the person picks: keep existing, use incoming, select individual settings, or cancel.
 * Manual, free operations: nothing here charges coins or starts a generation. Open quotations of the project
 * are expired because a billable input changed.
 */
class PresetStack
{
    public const LEVELS = ['manual', 'shot', 'scene', 'sequence', 'project', 'user'];

    public function __construct(private PresetResolver $resolver) {}

    /** property => value from a library preset (meta.values when present, else its field). */
    public static function valuesOf(LibraryPreset $p): array
    {
        if (! empty($p->meta['values']) && is_array($p->meta['values'])) {
            return $p->meta['values'];
        }

        return [str_replace('|', '.', $p->field) => $p->value];
    }

    private function authorize(User $user, Project $project, string $level): void
    {
        if (! in_array($level, self::LEVELS, true)) {
            throw new RuntimeException('Unknown preset level.');
        }
        if ($user->cannot('update', $project)) {
            throw new RuntimeException('You are not allowed to change presets on this project.'); // TEST-008
        }
    }

    private function existing(Project $project, string $level, ?string $scope, ?User $user = null)
    {
        return PresetAssignment::query()
            ->when($level === 'user', fn ($q) => $q->whereNull('project_id')->where('user_id', $user?->id), fn ($q) => $q->where('project_id', $project->id))
            ->where('level', $level)->where('scope_key', $scope)->orderBy('id')->get();
    }

    /**
     * @param  'keep'|'incoming'|'select'|null  $resolution
     * @param  array<string,'current'|'incoming'>  $choices  property => choice (for 'select')
     * @return array{saved:bool, conflicts:array, assignment:?PresetAssignment}
     */
    public function add(User $user, Project $project, string $level, ?string $scope, LibraryPreset|array $preset, ?string $resolution = null, array $choices = []): array
    {
        $this->authorize($user, $project, $level);
        $incoming = $preset instanceof LibraryPreset ? self::valuesOf($preset) : $preset;
        if ($level === 'manual' && $preset instanceof LibraryPreset) {
            throw new RuntimeException('A manual override holds values, not a preset.');
        }
        $current = $this->existing($project, $level, $scope, $user);
        $locked = $current->where('locked', true)->flatMap(fn ($a) => $a->values)->all();
        foreach ($incoming as $prop => $v) {
            if (array_key_exists($prop, $locked) && $locked[$prop] !== $v) {
                throw new RuntimeException("“{$prop}” is protected. Use the authorized revision workflow to change it.");
            }
        }
        $conflicts = $this->resolver->conflictsWith($current->mapWithKeys(fn ($a) => [$a->id => $a->values])->all(), $incoming);
        if ($conflicts && $resolution === null) {
            return ['saved' => false, 'conflicts' => $conflicts, 'assignment' => null];
        }

        $assignment = DB::transaction(function () use ($user, $project, $level, $scope, $preset, $incoming, $conflicts, $resolution, $choices, $current) {
            foreach ($conflicts as $c) {
                $choice = $resolution === 'select' ? ($choices[$c['property']] ?? 'current') : ($resolution === 'incoming' ? 'incoming' : 'current');
                if ($choice === 'incoming') {          // drop the property from the existing assignment, keep its other settings
                    $a = $current->firstWhere('id', $c['current_source']);
                    $vals = $a->values;
                    unset($vals[$c['property']]);
                    $vals ? $a->update(['values' => $vals]) : $a->delete();
                } else {                               // keep existing: the incoming preset is applied without that property
                    unset($incoming[$c['property']]);
                }
            }
            if (! $incoming) {
                return null;
            }
            $row = PresetAssignment::create([
                'project_id' => $level === 'user' ? null : $project->id, 'user_id' => $level === 'user' ? $user->id : null,
                'level' => $level, 'scope_key' => $scope, 'values' => $incoming, 'created_by' => $user->id,
                'library_preset_id' => $preset instanceof LibraryPreset ? $preset->id : null,
                'preset_version' => $preset instanceof LibraryPreset ? $preset->version : null,
            ]);
            $this->changed($project, 'preset.applied', 'Preset applied at '.$level.' level: '.PresetResolver::compile($incoming));

            return $row;
        });

        return ['saved' => true, 'conflicts' => $conflicts, 'assignment' => $assignment];
    }

    public function remove(User $user, PresetAssignment $a): void
    {
        if ($a->locked) {
            throw new RuntimeException('This preset is protected and cannot be removed here.');
        }
        if ($a->level === 'user') {
            abort_unless($a->user_id === $user->id, 403);
            $a->delete();

            return;
        }
        $project = Project::findOrFail($a->project_id);
        $this->authorize($user, $project, $a->level);
        $a->delete();
        $this->changed($project, 'preset.removed', 'Preset removed from '.$a->level.' level');
    }

    /** Reset to inherited settings: remove every unlocked assignment at one level / scope. */
    public function reset(User $user, Project $project, string $level, ?string $scope): int
    {
        $this->authorize($user, $project, $level);
        $n = $this->existing($project, $level, $scope, $user)->where('locked', false)->each->delete()->count();
        $this->changed($project, 'preset.reset', "Presets reset at {$level} level");

        return $n;
    }

    /** Effective values for a shot through all levels (shot → scene → sequence → project → user → system). */
    public function effective(Project $project, ?Shot $shot, User $user, array $protected = [], array $resolutions = []): array
    {
        $scopes = ['manual' => $shot?->id, 'shot' => $shot?->id, 'scene' => $shot?->scene_number, 'sequence' => $shot?->storyboard_id, 'project' => null];
        $layers = [];
        foreach ($scopes as $level => $key) {
            if ($level !== 'project' && $key === null) {
                continue;
            }
            foreach ($this->existing($project, $level, $key === null ? null : (string) $key) as $a) {
                $layers[] = ['level' => $level, 'source' => $a->source(), 'values' => $a->values, 'locked' => $a->locked];
            }
        }
        foreach ($this->existing($project, 'user', null, $user) as $a) {
            $layers[] = ['level' => 'user', 'source' => $a->source(), 'values' => $a->values, 'locked' => false];
        }
        $system = collect(config('v1412.smart_sliders'))->mapWithKeys(fn ($s) => [$s['property'] => $s['values'][$s['default'] - 1].$s['unit']])->all();
        $layers[] = ['level' => 'system', 'source' => 'system:default', 'values' => $system, 'locked' => false];

        return $this->resolver->resolve($layers, $protected, $user->can('update', $project), $resolutions);
    }

    private function changed(Project $project, string $action, string $text): void
    {
        // A billable input changed: open quotations of this project can no longer be used.
        GenerationQuote::where('project_id', $project->id)->where('status', 'open')->update(['status' => 'expired']);
        Activity::log($project, $action, $text);
    }
}
