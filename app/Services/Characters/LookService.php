<?php

namespace App\Services\Characters;

use App\Models\Activity;
use App\Models\Character;
use App\Models\CharacterLook;
use App\Models\LookAssignment;
use App\Models\Shot;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * V1.41.2 AM-035: "Visual Look" = character appearance and continuity (not film colour grading, which stays in the
 * visual style / finishing controls). The character keeps one master identity (description, appearance, identity
 * references); looks are named appearances on top of it. Effective look: explicit shot → explicit scene → default.
 * Replacing existing assignments needs confirmation, after the affected scenes and shots are listed.
 */
class LookService
{
    private function can(User $user, Character $c): void
    {
        abort_unless($user->can('update', $c->project), 403);
    }

    public function create(User $user, Character $c, array $data): CharacterLook
    {
        $this->can($user, $c);
        $fields = array_intersect_key($data, array_flip(['name', 'description', 'wardrobe', 'hair', 'facial_hair', 'makeup', 'accessories', 'conditions']));
        if (blank($fields['name'] ?? null)) {
            throw new RuntimeException('Give the look a name.');
        }
        $look = $c->looks()->create($fields + ['is_default' => ! $c->looks()->exists(), 'status' => 'draft', 'position' => (int) $c->looks()->max('position') + 1]);
        Activity::log($c->project, 'look.created', "{$c->label()}: look “{$look->name}” created");

        return $look;
    }

    public function duplicate(User $user, CharacterLook $look): CharacterLook
    {
        $this->can($user, $look->character);
        $copy = $look->replicate(['is_default', 'status', 'approved_at', 'scenes']);
        $copy->fill(['name' => mb_substr($look->name.' (copy)', 0, 100), 'is_default' => false, 'status' => 'draft', 'approved_at' => null,
            'position' => (int) $look->character->looks()->max('position') + 1])->save();

        return $copy;
    }

    public function setDefault(User $user, CharacterLook $look): void
    {
        $this->can($user, $look->character);
        DB::transaction(function () use ($look) {
            $look->character->looks()->update(['is_default' => false]);
            $look->update(['is_default' => true]);
        });
    }

    /** Existing assignments that an assignment would replace (explicit rows, or the looks' scene lists). */
    public function affected(Character $c, string $scope, array $keys, CharacterLook $look): array
    {
        $rows = LookAssignment::with('look')->where('character_id', $c->id)->where('scope', $scope)->whereIn('scope_key', array_map('strval', $keys))->get()->keyBy('scope_key');
        $looks = $c->looks()->get();
        $out = [];
        foreach (array_unique(array_map('strval', $keys)) as $k) {
            $current = $rows->get($k)?->look ?? ($scope === 'scene' ? $looks->first(fn ($l) => in_array($k, array_map('strval', $l->scenes ?? []), true)) : null);
            if ($current && $current->id !== $look->id) {
                $out[] = ['scope' => $scope, 'key' => $k, 'current' => $current->name];
            }
        }

        return $out;
    }

    /** @return array{saved:bool, affected:array} */
    public function assign(User $user, CharacterLook $look, string $scope, array $keys, bool $confirmed = false): array
    {
        $c = $look->character;
        $this->can($user, $c);
        abort_unless(in_array($scope, ['scene', 'shot'], true), 422);
        if ($scope === 'shot') {
            $valid = Shot::where('project_id', $c->project_id)->whereIn('id', $keys)->pluck('id')->map(fn ($i) => (string) $i)->all();
            if (count($valid) !== count(array_unique($keys))) {
                throw new RuntimeException('One of the shots is not in this project.');
            }
        }
        $affected = $this->affected($c, $scope, $keys, $look);
        if ($affected && ! $confirmed) {
            return ['saved' => false, 'affected' => $affected];
        }
        DB::transaction(function () use ($look, $c, $scope, $keys, $user) {
            foreach (array_unique(array_map('strval', $keys)) as $k) {
                LookAssignment::updateOrCreate(['character_id' => $c->id, 'scope' => $scope, 'scope_key' => $k],
                    ['character_look_id' => $look->id, 'assigned_by' => $user->id]);
            }
            if ($scope === 'scene') {   // keep the existing look "scenes" list in step for the screens that read it
                $look->update(['scenes' => array_values(array_unique(array_merge($look->scenes ?? [], array_map('strval', $keys))))]);
                foreach ($c->looks()->whereKeyNot($look->id)->get() as $other) {
                    $other->update(['scenes' => array_values(array_diff($other->scenes ?? [], array_map('strval', $keys)))]);
                }
            }
        });
        Activity::log($c->project, 'look.assigned', "{$c->label()}: look “{$look->name}” assigned to {$scope} ".implode(', ', $keys));

        return ['saved' => true, 'affected' => $affected];
    }

    public function unassign(User $user, Character $c, string $scope, string $key): void
    {
        $this->can($user, $c);
        LookAssignment::where(['character_id' => $c->id, 'scope' => $scope, 'scope_key' => $key])->delete();
        if ($scope === 'scene') {
            foreach ($c->looks()->get() as $l) {
                $l->update(['scenes' => array_values(array_diff(array_map('strval', $l->scenes ?? []), [$key]))]);
            }
        }
    }

    /** Effective look for a character in a shot: explicit shot → explicit scene → default look. */
    public function effective(Character $c, ?Shot $shot = null, ?string $scene = null): array
    {
        $scene ??= $shot?->scene_number;
        $rows = LookAssignment::with('look')->where('character_id', $c->id)->get();
        $byShot = $shot ? $rows->first(fn ($a) => $a->scope === 'shot' && $a->scope_key === (string) $shot->id) : null;
        $byScene = $scene !== null ? $rows->first(fn ($a) => $a->scope === 'scene' && $a->scope_key === (string) $scene) : null;
        $listed = $scene !== null && ! $byScene ? $c->looks()->get()->first(fn ($l) => in_array((string) $scene, array_map('strval', $l->scenes ?? []), true)) : null;
        $look = $byShot?->look ?? $byScene?->look ?? $listed ?? $c->defaultLook();
        $byScene ??= $listed;

        return [
            'look' => $look,
            'source' => $byShot ? 'shot' : ($byScene ? 'scene' : 'default'),
            // Master identity is always the character's own record, never the look.
            'identity' => ['name' => $c->name, 'description' => $c->description, 'appearance' => $c->appearance],
        ];
    }
}
