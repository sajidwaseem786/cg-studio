<?php

namespace App\Services\Writing;

use App\Models\Activity;
use App\Models\AnalysisScene;
use App\Models\Character;
use App\Models\CharacterLook;
use App\Models\Environment;
use App\Models\GenerationQuote;
use App\Models\PreparedImport;
use App\Models\PreparedItem;
use App\Models\ProductionCue;
use App\Models\Project;
use App\Models\Shot;
use App\Models\StoryboardPanel;
use App\Models\User;
use App\Services\Characters\CharacterService;
use App\Services\Screenplay\ProductionMapper;
use App\Services\Shots\ShotDefaults;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * V1.43 §08 — review, fine-tune and approve prepared drafts.
 * Counts derive from the stored records. Approve validates first and never touches release, stage completion,
 * generation or delivery. Edits keep the prepared value so Restore can bring it back; every write checks the item
 * revision so a stale window cannot overwrite a newer change. Bulk changes preview affected, excluded (locked) and
 * conflicting records, then recheck permissions and revisions at commit.
 */
class PreparationReview
{
    /** Fields a director may fine-tune per department, with their option lists (cards / quick selections first). */
    public static function editable(string $dept): array
    {
        return match ($dept) {
            'shot' => ['framing' => array_map(fn ($f) => $f[0], StoryboardPanel::FRAMINGS), 'angle' => StoryboardPanel::ANGLES,
                'movement' => StoryboardPanel::MOVEMENTS, 'duration_seconds' => 'number', 'action' => 'text', 'director_notes' => 'text'],
            'character' => ['role' => 'text', 'age_range' => 'text', 'description' => 'text', 'appearance' => 'text'],
            'look' => ['wardrobe' => 'text', 'hair' => 'text', 'makeup' => 'text', 'conditions' => 'text'],
            'environment' => ['description' => 'text', 'settings.setting' => ['INT' => 'Interior', 'EXT' => 'Exterior', 'INT/EXT' => 'Interior / exterior']],
            'prop' => ['description' => 'text'],
            'story' => ['working_title' => 'text', 'logline' => 'text', 'synopsis' => 'text'],
            'scene' => ['time_of_day' => 'text', 'summary' => 'text', 'notes' => 'text'],
            'sound' => ['kind' => ProductionCue::KINDS, 'text' => 'text'],
            'music' => ['text' => 'text'],
            'blocking' => ['text' => 'text', 'rehearsal' => 'text'],
            'dialogue' => ['mode' => ['on_screen' => 'On screen', 'voice_over' => 'Voice-over (V.O.)', 'off_screen' => 'Off screen (O.S.)'],
                'delivery' => 'text', 'intensity' => [1 => '1 · very soft', 2 => '2', 3 => '3 · natural', 4 => '4', 5 => '5 · very strong']],
            default => [],
        };
    }

    private function authorize(User $user, Project $project): void
    {
        abort_unless($user->can('update', $project), 403);
    }

    // ------------------------------------------------------------------ counts and eligibility

    /** @return array<string,array{prepared:int, missing:int, conflicts:int, eligible:int, approved:int}> */
    public function counts(PreparedImport $imp, ?ProductionPreparer $preparer = null): array
    {
        $out = [];
        foreach (array_keys(PreparedItem::DEPARTMENTS) as $d) {
            $out[$d] = ['prepared' => 0, 'missing' => 0, 'conflicts' => 0, 'eligible' => 0, 'approved' => 0];
        }
        if ($imp->status === 'preview') {
            foreach (($preparer ?? app(ProductionPreparer::class))->plan($imp) as $p) {
                $out[$p['department']]['prepared']++;
                $out[$p['department']]['missing'] += collect($p['issues'])->where('type', 'missing')->count();
                $out[$p['department']]['conflicts'] += collect($p['issues'])->where('type', 'conflict')->count();
            }
        } else {
            foreach ($imp->items()->get() as $i) {
                $out[$i->department]['prepared']++;
                $out[$i->department]['missing'] += collect($i->issues ?? [])->where('type', 'missing')->count();
                $out[$i->department]['conflicts'] += collect($i->issues ?? [])->where('type', 'conflict')->count();
                $out[$i->department]['approved'] += $i->status === 'approved' ? 1 : 0;
                $out[$i->department]['eligible'] += $this->ineligible($i) === null ? 1 : 0;
            }
        }

        return array_filter($out, fn ($c) => array_sum($c) > 0);
    }

    /** Why an item cannot be approved, or null when it can. */
    public function ineligible(PreparedItem $item): ?string
    {
        if ($item->status === 'approved') {
            return 'Already approved.';
        }
        if ($item->preparedImport->status !== 'applied') {
            return 'Quick Fill this preparation first.';
        }
        if ($item->status === 'conflict' || collect($item->issues ?? [])->contains(fn ($i) => $i['type'] === 'conflict')) {
            return 'Resolve the conflict first.';
        }
        if ($item->department === 'shot' && collect($item->issues ?? [])->contains(fn ($i) => $i['type'] === 'missing' && $i['field'] === 'framing')) {
            return 'Choose a framing first (the current one is an unconfirmed default).';
        }
        if ($item->entity_type) {
            $m = $item->entity();
            if (! $m) {
                return 'The record no longer exists.';
            }
            if ($m instanceof Shot) {
                if (! $m->framing) {
                    return 'Choose a framing first.';
                }
                if ($m->duration_seconds > (float) config('v143.limits.max_clip_seconds', 30)) {
                    return 'Shots are limited to '.config('v143.limits.max_clip_seconds', 30).' seconds.';
                }
                if (count($m->characters ?? []) > (int) config('v143.limits.max_speakers', 5)) {
                    return 'More than '.config('v143.limits.max_speakers', 5).' speakers in one shot.';
                }
            }
            if (($m instanceof Character || $m instanceof CharacterLook) && trim((string) $m->name) === '') {
                return 'A name is required.';
            }
            // Owner decision 2: the same validations as the Characters module.
            if ($m instanceof CharacterLook) {
                if ($why = $this->identityProblem($item, $m)) {
                    return $why;
                }
                if ($why = app(CharacterService::class)->lookApprovalProblem($m)) {
                    return $why;
                }
            }
            if ($m instanceof Character && ($why = app(CharacterService::class)->characterApprovalProblem($m))) {
                return $why;
            }
        }

        return null;
    }

    /** A look depends on its character identity: an unresolved identity (conflict or missing record) blocks it. */
    private function identityProblem(PreparedItem $item, CharacterLook $look): ?string
    {
        $owner = $look->character;
        if (! $owner) {
            return 'The character this look belongs to no longer exists.';
        }
        $ownerItem = PreparedItem::where('prepared_import_id', $item->prepared_import_id)->where('entity_type', Character::class)->where('entity_id', $owner->id)->first();
        if ($ownerItem && ($ownerItem->status === 'conflict' || collect($ownerItem->issues ?? [])->contains(fn ($i) => $i['type'] === 'conflict'))) {
            return "Resolve {$owner->name}’s identity first (it has an open conflict).";
        }

        return null;
    }

    /** Version token of the record an approval applies to (stale windows are refused). */
    public function approvalVersion(PreparedItem $item): ?string
    {
        $m = $item->entity();
        // Content hashes, not timestamps (stored with one-second precision): any change to the record is a new version.
        $sig = fn ($x) => $x ? md5(json_encode(collect($x->getAttributes())->except(['created_at', 'updated_at'])->all())) : '-';
        if ($m instanceof Character) {
            $default = $m->looks()->where('is_default', true)->first();

            return 'character:'.$m->id.':'.$sig($m).':look'.($default?->id ?? 0).':'.$sig($default);
        }
        if ($m instanceof CharacterLook) {
            $m->load('references.asset');
            $ref = $m->primaryReference();

            return 'look:'.$m->id.':'.$sig($m).':ref'.($ref?->asset?->current_version_id ?? 0);
        }

        return null;
    }

    /** What an approval applies to: the selected version and the assignments it affects (shown before approving). */
    public function approvalContext(PreparedItem $item): ?array
    {
        $m = $item->entity();
        if ($m instanceof Character) {
            $looks = $m->looks()->orderBy('position')->get();
            $default = $looks->firstWhere('is_default', true);

            return ['kind' => 'Character identity', 'version' => $m->name.' · record #'.$m->id.' · changed '.$m->updated_at?->format('Y-m-d H:i'),
                'requires' => $default ? 'Default look “'.$default->name.'” — '.($default->status === 'approved' ? 'approved' : 'not approved yet') : 'No default look yet',
                'assignments' => $looks->map(fn ($l) => 'Look “'.$l->name.'”'.($l->is_default ? ' (default)' : '').' — '.$l->status.($l->scenes ? ' · scenes '.implode(', ', $l->scenes) : ''))->all(),
                'note' => 'Approves the identity only. Its looks are approved separately; no shot is released and nothing is generated.'];
        }
        if ($m instanceof CharacterLook) {
            $m->load('references.asset.currentVersion');
            $ref = $m->primaryReference();
            $v = $ref?->asset?->currentVersion;

            return ['kind' => 'Look (appearance)', 'version' => $ref ? (($ref->asset->display_name ?: $ref->asset->title).' · version '.($v?->version ?? '?').' (#'.($v?->id ?? '?').')') : 'No reference image yet',
                'requires' => 'Character “'.$m->character?->name.'” — identity '.($m->character?->status === 'approved' ? 'approved' : 'not approved (approved separately)'),
                'assignments' => $m->scenes ? array_map(fn ($n) => 'Scene '.$n, $m->scenes) : ['No scenes assigned yet'],
                'note' => 'As in Characters, approving a look also approves its main reference image shown above. The character identity is not approved by this.'];
        }

        return null;
    }

    // ------------------------------------------------------------------ approve

    public function approve(PreparedItem $item, User $user, ?int $revision = null, ?string $version = null): PreparedItem
    {
        $this->authorize($user, $item->preparedImport->project);

        return DB::transaction(function () use ($item, $user, $revision, $version) {
            $i = PreparedItem::whereKey($item->id)->lockForUpdate()->first();
            if ($revision !== null && $i->revision !== $revision) {
                throw new RuntimeException('This item changed in another window. Reload it — nothing was approved.');
            }
            if ($version !== null && $version !== $this->approvalVersion($i)) {
                throw new RuntimeException('The version you reviewed changed in the meantime. Review the current version — nothing was approved.');
            }
            if ($why = $this->ineligible($i)) {
                throw new RuntimeException($why);
            }
            // Owner decision 2: characters and looks are approved through the Characters module's own service (same
            // checks, version, audit). Shots, scenes and other drafts are approved as prepared items only — approval
            // never approves related versions, releases a shot, completes a stage, generates or delivers.
            $m = $i->entity();
            if ($m instanceof Character) {
                app(CharacterService::class)->setStatus($m, 'approved', $user);
            } elseif ($m instanceof CharacterLook) {
                app(CharacterService::class)->approveLook($m, $user);
            }
            $i->update(['status' => 'approved', 'approved_by' => $user->id, 'approved_at' => now(), 'revision' => $i->revision + 1]);
            Activity::log($i->preparedImport->project, 'preparation.approved', "Prepared item approved from Preparation: {$i->label}");

            return $i;
        });
    }

    /** @return array{approved:array<int,string>, skipped:array<int,string>} */
    public function approveMany(iterable $items, User $user): array
    {
        $r = ['approved' => [], 'skipped' => []];
        foreach ($items as $item) {
            try {
                $this->approve($item, $user);
                $r['approved'][] = $item->label;
            } catch (RuntimeException $e) {
                $r['skipped'][] = $item->label.' — '.$e->getMessage();
            }
        }

        return $r;
    }

    public function approveAllEligible(PreparedImport $imp, User $user): array
    {
        $this->authorize($user, $imp->project);

        return $this->approveMany($imp->items()->get()->filter(fn ($i) => $this->ineligible($i) === null), $user);
    }

    // ------------------------------------------------------------------ fine-tune / edit / swap / restore

    /** Validates and saves edited values on the item's record; the item becomes a draft again (re-approval needed). */
    public function update(PreparedItem $item, User $user, array $values, int $revision): PreparedItem
    {
        $this->authorize($user, $item->preparedImport->project);
        $allowed = self::editable($item->department);
        $errors = [];
        foreach ($values as $f => $v) {
            if (! isset($allowed[$f])) {
                $errors[] = "“{$f}” cannot be edited here.";
            } elseif (is_array($allowed[$f]) && $v !== null && $v !== '' && ! array_key_exists($v, $allowed[$f])) {
                $errors[] = "Choose a valid {$f}.";
            } elseif ($f === 'duration_seconds' && $v !== null && $v !== '' && (! is_numeric($v) || $v < 0.5 || $v > (float) config('v143.limits.max_clip_seconds', 30))) {
                $errors[] = 'Duration must be 0.5–'.config('v143.limits.max_clip_seconds', 30).' seconds.';
            } elseif (is_string($v) && mb_strlen($v) > 5000) {
                $errors[] = "{$f} is too long.";
            }
        }
        if ($errors) {
            throw new RuntimeException(implode(' ', $errors));
        }

        return DB::transaction(function () use ($item, $values, $revision) {
            $i = PreparedItem::whereKey($item->id)->lockForUpdate()->first();
            if ($i->revision !== $revision) {
                throw new RuntimeException('This item changed in another window. Reload it — your edit was not saved.');
            }
            $fields = $i->fields;
            $m = $i->entity();
            foreach ($values as $f => $v) {
                $v = $v === '' ? null : ($f === 'duration_seconds' && $v !== null ? (float) $v : ($f === 'intensity' && $v !== null ? (int) $v : $v));
                $fields[$f] = ($fields[$f] ?? ['value' => null, 'previous' => ProductionPreparer::get($m, $f), 'origin' => 'manual']);
                $fields[$f]['edited'] = $v;
                if ($m) {
                    $this->set($m, $f, $v);
                }
            }
            if ($m) {
                if (array_key_exists('origin', $m->getCasts())) {
                    ProductionMapper::markManual($m, array_keys($values));
                }
                if ($m instanceof Shot && isset($values['framing'])) {
                    $m->lens_mm = ShotDefaults::lensFor($values['framing']);
                }
                if (in_array($m->status ?? null, ['approved'], true) && ($m instanceof Character || $m instanceof CharacterLook)) {
                    $m->status = 'draft';
                }
                $m->save();
            }
            $issues = collect($i->issues ?? [])->reject(fn ($x) => $x['type'] === 'missing' && array_key_exists($x['field'], $values) && filled($values[$x['field']]))->values()->all();
            $i->update(['fields' => $fields, 'origin' => 'manual', 'status' => collect($issues)->contains(fn ($x) => $x['type'] === 'conflict') ? 'conflict' : 'draft',
                'issues' => $issues ?: null, 'approved_by' => null, 'approved_at' => null, 'revision' => $i->revision + 1]);
            GenerationQuote::where('project_id', $i->project_id)->where('status', 'open')->update(['status' => 'expired']);

            return $i;
        });
    }

    /** Marks a conflict as resolved by the director's explicit choice (the chosen value is saved like an edit). */
    public function resolve(PreparedItem $item, User $user, int $revision, array $values = []): PreparedItem
    {
        $i = $values ? $this->update($item, $user, $values, $revision) : $item;
        $i = $i->fresh();
        $issues = collect($i->issues ?? [])->reject(fn ($x) => $x['type'] === 'conflict')->values()->all();
        $i->update(['issues' => $issues ?: null, 'status' => 'draft', 'revision' => $i->revision + 1]);

        return $i;
    }

    /** Brings back the prepared values (the director's edits are replaced). */
    public function restore(PreparedItem $item, User $user, int $revision): PreparedItem
    {
        $this->authorize($user, $item->preparedImport->project);

        return DB::transaction(function () use ($item, $revision) {
            $i = PreparedItem::whereKey($item->id)->lockForUpdate()->first();
            if ($i->revision !== $revision) {
                throw new RuntimeException('This item changed in another window. Reload it — nothing was restored.');
            }
            $fields = $i->fields;
            $m = $i->entity();
            foreach ($fields as $f => &$fv) {
                if ($f === '_key' || ! array_key_exists('edited', $fv)) {
                    continue;
                }
                if ($m) {
                    $this->set($m, $f, $fv['value'] ?? $fv['previous'] ?? null);
                }
                unset($fv['edited']);
            }
            unset($fv);
            if ($m) {
                if (array_key_exists('origin', $m->getCasts())) {
                    $o = (array) $m->origin;
                    foreach (array_keys($fields) as $f) {
                        if (($o[$f] ?? null) === 'manual') {
                            $o[$f] = 'prepared';
                        }
                    }
                    $m->origin = $o;
                }
                $m->save();
            }
            $origin = collect($fields)->except('_key')->pluck('origin')->first() ?? 'suggested';
            $i->update(['fields' => $fields, 'origin' => $origin === 'manual' ? 'suggested' : $origin, 'status' => 'draft', 'approved_by' => null, 'approved_at' => null, 'revision' => $i->revision + 1]);

            return $i;
        });
    }

    private function set($m, string $f, mixed $v): void
    {
        if (str_starts_with($f, 'settings.')) {
            $s = $m->settings ?? [];
            $s[substr($f, 9)] = $v;
            $m->settings = $s;
        } else {
            $m->{$f} = $v;
        }
    }

    // ------------------------------------------------------------------ bulk edits

    public const BULK_SCOPES = ['shot' => 'This shot', 'selection' => 'Selected shots', 'scene' => 'Whole scene', 'character' => 'Every shot with this character',
        'environment' => 'Every shot at this location', 'project' => 'Whole project'];

    public const BULK_FIELDS = ['framing', 'angle', 'movement', 'duration_seconds'];

    private function bulkShots(Project $project, string $scope, mixed $target)
    {
        $q = Shot::where('project_id', $project->id);

        return match ($scope) {
            'shot' => $q->whereKey((int) $target)->get(),
            'selection' => $q->whereIn('id', array_map('intval', (array) $target))->get(),
            'scene' => $q->where('scene_number', (string) $target)->get(),
            'character' => $q->get()->filter(fn ($s) => in_array(mb_strtoupper((string) $target), array_map('mb_strtoupper', $s->characters ?? []), true))->values(),
            'environment' => $q->whereRaw('UPPER(location) = ?', [mb_strtoupper((string) $target)])->get(),
            'project' => $q->get(),
            default => throw new RuntimeException('Choose a scope.'),
        };
    }

    /** @return array{affected:array, excluded:array, conflicts:array, expected:array<int,string>} */
    public function bulkPreview(Project $project, User $user, string $scope, mixed $target, string $field, mixed $value): array
    {
        $this->authorize($user, $project);
        if (! in_array($field, self::BULK_FIELDS, true)) {
            throw new RuntimeException('That field cannot be changed in bulk.');
        }
        $opts = self::editable('shot')[$field];
        if (is_array($opts) && ! array_key_exists($value, $opts)) {
            throw new RuntimeException('Choose a valid value.');
        }
        $r = ['affected' => [], 'excluded' => [], 'conflicts' => [], 'expected' => []];
        $max = (float) config('v143.limits.max_clip_seconds', 30);
        foreach ($this->bulkShots($project, $scope, $target) as $s) {
            $row = ['id' => $s->id, 'code' => $s->code(), 'from' => $s->{$field}, 'to' => $value];
            if (in_array($s->status, ['approved', 'under_review'], true)) {
                $r['excluded'][] = $row + ['reason' => 'approved or under review (locked version)'];
            } elseif ($field === 'duration_seconds' && (! is_numeric($value) || $value <= 0 || $value > $max)) {
                $r['conflicts'][] = $row + ['reason' => "limit is {$max} s"];
            } elseif (ProductionPreparer::same($s->{$field}, $value)) {
                continue;
            } else {
                $r['affected'][] = $row;
                $r['expected'][$s->id] = (string) $s->updated_at?->format('Y-m-d H:i:s.u');
            }
        }

        return $r;
    }

    /** Applies a previewed bulk change; refuses the whole change if any record changed since the preview. */
    public function bulkCommit(Project $project, User $user, string $scope, mixed $target, string $field, mixed $value, array $expected): array
    {
        $this->authorize($user, $project);
        $fresh = $this->bulkPreview($project, $user, $scope, $target, $field, $value);

        return DB::transaction(function () use ($project, $field, $value, $expected, $fresh) {
            $ids = array_map('intval', array_keys($expected));
            $shots = Shot::where('project_id', $project->id)->whereIn('id', $ids)->lockForUpdate()->get()->keyBy('id');
            foreach ($expected as $id => $stamp) {
                $s = $shots->get((int) $id);
                if (! $s || (string) $s->updated_at?->format('Y-m-d H:i:s.u') !== $stamp || in_array($s->status, ['approved', 'under_review'], true)) {
                    throw new RuntimeException('Some shots changed since the preview. Preview again — nothing was changed.');
                }
            }
            $changed = [];
            foreach ($shots as $s) {
                $s->{$field} = $field === 'duration_seconds' ? (float) $value : $value;
                if ($field === 'framing') {
                    $s->lens_mm = ShotDefaults::lensFor($value);
                }
                $s->save();
                $changed[] = $s->code();
                PreparedItem::where('project_id', $project->id)->where('entity_type', Shot::class)->where('entity_id', $s->id)->get()->each(function ($i) use ($field, $value) {
                    $f = $i->fields;
                    $f[$field] = ($f[$field] ?? ['value' => null, 'previous' => null, 'origin' => 'manual']) + [];
                    $f[$field]['edited'] = $value;
                    $i->update(['fields' => $f, 'origin' => 'manual', 'status' => $i->status === 'approved' ? 'draft' : $i->status, 'approved_at' => null, 'approved_by' => null, 'revision' => $i->revision + 1]);
                });
            }
            GenerationQuote::where('project_id', $project->id)->where('status', 'open')->update(['status' => 'expired']);
            Activity::log($project, 'preparation.bulk', 'Bulk change '.$field.' → '.$value.' on '.count($changed).' shot(s); '.count($fresh['excluded']).' locked shot(s) skipped');

            return ['changed' => $changed, 'excluded' => array_column($fresh['excluded'], 'code'), 'conflicts' => array_column($fresh['conflicts'], 'code')];
        });
    }
}
