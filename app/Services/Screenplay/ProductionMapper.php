<?php

namespace App\Services\Screenplay;

use App\Models\Activity;
use App\Models\Character;
use App\Models\Environment;
use App\Models\Prop;
use App\Models\ScreenplayAnalysis;
use App\Models\ScreenplayImport;
use App\Models\Shot;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * V1.41.2 AM-030: prepopulates production records from the APPROVED screenplay breakdown.
 * Every field remembers its origin ("screenplay" or "manual"). review() is a dry run listing each change;
 * apply() writes only what the review allows: empty fields and fields still owned by the screenplay.
 * Manual overrides and approved records are never replaced (reported as "kept"). Free and deterministic.
 */
class ProductionMapper
{
    private function source(ScreenplayAnalysis $a): array
    {
        if ($a->status !== 'approved') {
            throw new RuntimeException('Approve the screenplay breakdown first. Only approved screenplay information is loaded.');
        }
        $import = ScreenplayImport::where('screenplay_analysis_id', $a->id)->first();
        $parsedScenes = collect($import?->parsed['scenes'] ?? [])->keyBy(fn ($s) => (string) $s['number']);
        $locEnv = collect($import?->parsed['locations'] ?? []);

        return [$import, $parsedScenes, $locEnv];
    }

    /** @return array<int,array{entity:string, code:?string, name:string, field:string, current:?string, incoming:string, action:string}> */
    public function review(ScreenplayAnalysis $a): array
    {
        [, $parsedScenes, $locEnv] = $this->source($a);
        $out = [];
        $project = $a->project;
        $plan = function (string $entity, $model, string $name, array $fields) use (&$out) {
            if (! $model && $entity !== 'shot') {
                $fields = ['name' => $name] + $fields;   // a missing record is created even when the screenplay gives no details
            }
            foreach ($fields as $field => $incoming) {
                if (blank($incoming)) {
                    continue;
                }
                $current = $model?->{$field};
                $current = is_array($current) ? json_encode($current) : $current;
                $incomingS = is_array($incoming) ? json_encode($incoming) : (string) $incoming;
                if ($current === $incomingS) {
                    continue;
                }
                $origin = $model?->origin[$field] ?? null;
                $action = match (true) {
                    ! $model => 'create',
                    ($model->status ?? null) === 'approved' => 'kept_approved',
                    blank($current) => 'fill',
                    $origin === 'screenplay' => 'update',
                    default => 'kept_manual',
                };
                $out[] = ['entity' => $entity, 'code' => $model?->display_code, 'name' => $name, 'field' => $field,
                    'current' => $current, 'incoming' => $incomingS, 'action' => $action];
            }
        };

        foreach ($a->characters()->where('included', true)->get() as $c) {
            $model = Character::where('project_id', $project->id)->where(fn ($q) => $q->where('analysis_character_id', $c->id)->orWhere('name', $c->name))->first();
            $plan('character', $model, $c->name, ['description' => $c->description]);
        }
        foreach ($a->locations()->get() as $l) {
            $model = Environment::where('project_id', $project->id)->where(fn ($q) => $q->where('analysis_location_id', $l->id)->orWhere('name', $l->name))->first();
            $env = $locEnv->get($l->name)['environment'] ?? null;
            $plan('environment', $model, $l->name, ['description' => $env, 'settings.setting' => $l->setting, 'settings.time_of_day' => implode(', ', $l->times ?? [])]);
        }
        foreach ($a->props()->get() as $p) {
            $model = Prop::where('project_id', $project->id)->where(fn ($q) => $q->where('analysis_prop_id', $p->id)->orWhere('name', $p->name))->first();
            $scenes = $a->scenes()->get()->filter(fn ($s) => in_array($p->name, $s->props ?? [], true))->pluck('number')->values()->all();
            $plan('prop', $model, $p->name, ['scenes' => $scenes]);
        }
        foreach ($a->scenes()->get() as $s) {
            $ps = $parsedScenes->get((string) $s->number);
            foreach (Shot::where('analysis_scene_id', $s->id)->orderBy('position')->get() as $shot) {
                $dialogue = $ps ? collect($ps['dialogue'])->map(fn ($d) => $d['speaker'].($d['parenthetical'] ? " ({$d['parenthetical']})" : '').': '.$d['text'])->implode("\n") : null;
                $notes = $ps ? collect(array_merge($ps['camera'] ?? [], $ps['movements'] ?? []))->implode("\n") : null;
                $plan('shot', $shot, "Shot {$shot->scene_number}-{$shot->shot_number}", ['dialogue' => $dialogue, 'director_notes' => $notes, 'action' => $s->summary]);
            }
        }

        return $out;
    }

    /** Applies the review: creates missing records, fills empty fields, updates screenplay-owned fields. */
    public function apply(ScreenplayAnalysis $a, User $user): array
    {
        abort_unless($user->can('update', $a->project), 403);
        $changes = $this->review($a);
        $done = ['created' => 0, 'filled' => 0, 'updated' => 0, 'kept' => 0];
        DB::transaction(function () use ($a, $changes, &$done) {
            $project = $a->project;
            foreach ($changes as $c) {
                if (str_starts_with($c['action'], 'kept')) {
                    $done['kept']++;

                    continue;
                }
                $model = match ($c['entity']) {
                    'character' => Character::where('project_id', $project->id)->where('name', $c['name'])->first()
                        ?? ($c['action'] === 'create' ? Character::create(['project_id' => $project->id, 'name' => Str::limit($c['name'], 100, ''),
                            'analysis_character_id' => $a->characters()->where('name', $c['name'])->value('id')]) : null),
                    'environment' => Environment::where('project_id', $project->id)->where('name', $c['name'])->first()
                        ?? Environment::create(['project_id' => $project->id, 'name' => Str::limit($c['name'], 150, ''),
                            'analysis_location_id' => $a->locations()->where('name', $c['name'])->value('id')]),
                    'prop' => Prop::where('project_id', $project->id)->where('name', $c['name'])->first()
                        ?? Prop::create(['project_id' => $project->id, 'name' => Str::limit($c['name'], 150, ''),
                            'analysis_prop_id' => $a->props()->where('name', $c['name'])->value('id')]),
                    'shot' => Shot::where('project_id', $project->id)->where('analysis_scene_id', '!=', null)
                        ->get()->first(fn ($s) => "Shot {$s->scene_number}-{$s->shot_number}" === $c['name']),
                };
                if (! $model) {
                    continue;
                }
                $value = in_array($c['field'], ['scenes'], true) ? json_decode($c['incoming'], true) : $c['incoming'];
                if (str_starts_with($c['field'], 'settings.')) {
                    $settings = $model->settings ?? [];
                    $settings[substr($c['field'], 9)] = $value;
                    $model->settings = $settings;
                } else {
                    $model->{$c['field']} = $value;
                }
                if ($c['entity'] !== 'shot') {
                    $origin = $model->origin ?? [];
                    $origin[$c['field']] = 'screenplay';
                    $origin['_analysis'] = $a->id;
                    $model->origin = $origin;
                }
                $model->save();
                $done[$c['action'] === 'create' ? 'created' : ($c['action'] === 'fill' ? 'filled' : 'updated')]++;
            }
            Activity::log($project, 'screenplay.mapped', "Screenplay descriptions loaded: {$done['created']} created, {$done['filled']} filled, {$done['updated']} updated, {$done['kept']} kept (manual or approved)");
        });

        return $done;
    }

    /** A person edited a field by hand: the screenplay no longer owns it. */
    public static function markManual($model, array $fields): void
    {
        $origin = $model->origin ?? [];
        foreach ($fields as $f) {
            $origin[$f] = 'manual';
        }
        $model->origin = $origin;
    }
}
