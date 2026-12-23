<?php

namespace App\Services\Writing;

use App\Models\Activity;
use App\Models\AnalysisScene;
use App\Models\Character;
use App\Models\CharacterLook;
use App\Models\Environment;
use App\Models\GenerationQuote;
use App\Models\LibraryPreset;
use App\Models\PreparedImport;
use App\Models\PreparedItem;
use App\Models\PresetAssignment;
use App\Models\ProductionCue;
use App\Models\Project;
use App\Models\ProjectStory;
use App\Models\Prop;
use App\Models\ScreenplayAnalysis;
use App\Models\Shot;
use App\Models\StoryboardPanel;
use App\Models\User;
use App\Services\Presets\PresetStack;
use App\Services\Screenplay\ScreenplayImportService;
use App\Services\Shots\ShotDefaults;
use App\Services\Shots\ShotService;
use App\Support\CameraPresetMap;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * V1.43 §07 / §09 — shared production preparation after a valid analysis.
 *  preview()   stores the validated document only (NO production records are written)
 *  plan()      dry run against the live records: create / fill / update / unchanged / kept (manual, approved, locked)
 *  apply()     Quick Fill All: the director's reviewed choices become linked DRAFT records, in one transaction,
 *              with a revision check; every written field remembers the value it replaced
 *  rollback()  restores only fields still holding the imported value (later independent edits survive) and deletes a
 *              created record only when nothing else changed or depends on it
 * Reimporting identical content creates nothing new; changed content shows a field-level diff with selective acceptance.
 * Nothing here generates media, completes a stage, releases a shot or charges coins.
 */
class ProductionPreparer
{
    public const ORDER = ['story', 'character', 'look', 'environment', 'prop', 'scene', 'shot', 'dialogue', 'sound', 'music', 'blocking', 'continuity', 'preset'];

    /** Owner decision 1: departments whose accepted drafts are saved as production cue records. */
    public const CUE_DEPARTMENTS = ['sound', 'music', 'blocking'];

    public function __construct(private ShotService $shots, private ScreenplayImportService $screenplays) {}

    // ------------------------------------------------------------------ preview

    /**
     * @throws PreparationRejected when the document is not valid (nothing is stored)
     */
    public function preview(Project $project, User $user, array $doc, string $origin, ?string $source, array $pins = [], array $extra = [], ?int $operationId = null): PreparedImport
    {
        abort_unless($user->can('update', $project), 403);
        $v = ImportContract::validate($doc, $source);
        if (! $v['ok']) {
            throw new PreparationRejected($v['errors']);
        }
        $document = $v['document'];
        $hash = hash('sha256', json_encode($document, JSON_UNESCAPED_UNICODE).'|'.ImportContract::normalizeText((string) $source));
        $previous = PreparedImport::where('project_id', $project->id)->where('status', 'applied')->latest('id')->first();
        $duplicate = PreparedImport::where('project_id', $project->id)->where('status', 'applied')->where('content_hash', $hash)->latest('id')->first();
        // An identical open preview is reused (double submit, repeated paste).
        $open = PreparedImport::where('project_id', $project->id)->where('status', 'preview')->where('content_hash', $hash)->where('user_id', $user->id)->first();
        if ($open) {
            return $open;
        }

        $imp = PreparedImport::create([
            'project_id' => $project->id, 'user_id' => $user->id, 'origin' => $origin, 'mode' => $document['mode'],
            'contract_version' => ImportContract::version(), 'content_hash' => $hash,
            'source_hash' => $source !== null && trim($source) !== '' ? hash('sha256', ImportContract::normalizeText($source)) : null,
            'source_text' => $source, 'document' => $document, 'pins' => $pins + ['schema' => ImportContract::version()],
            'warnings' => ['messages' => array_merge($v['warnings'], $extra['warnings'] ?? []), 'uncertain_cues' => $extra['uncertain_cues'] ?? [],
                'similar_characters' => $extra['similar_characters'] ?? []],
            'status' => 'preview', 'revision' => 1, 'previous_id' => $previous?->id, 'duplicate_of_id' => $duplicate?->id, 'operation_id' => $operationId,
        ]);
        Activity::log($project, 'preparation.preview', 'Production preparation preview from '.(PreparedImport::ORIGINS[$origin] ?? $origin).' — nothing written yet');

        return $imp;
    }

    // ------------------------------------------------------------------ natural keys and lookups

    private function sceneNumbers(array $doc): array
    {
        return collect($doc['scenes'])->mapWithKeys(fn ($s) => [$s['ref'] => (string) $s['number']])->all();
    }

    private function byRef(array $doc, string $group): array
    {
        return collect($doc[$group])->keyBy('ref')->all();
    }

    /** Stable key of an item across imports (refs may change between responses). */
    public function naturalKey(string $dept, array $item, array $doc): string
    {
        $sn = $this->sceneNumbers($doc);
        $chars = $this->byRef($doc, 'characters');
        $scene = fn ($ref) => $sn[$ref] ?? '?';
        $idx = function (string $group, array $item) use ($doc) {
            $same = array_values(array_filter($doc[$group], fn ($x) => ($x['scene'] ?? null) === ($item['scene'] ?? null)));

            return (int) array_search($item['ref'] ?? null, array_column($same, 'ref'), true) + 1;
        };

        return match ($dept) {
            'story' => 'story',
            'character' => 'character:'.mb_strtoupper($item['name']),
            'look' => 'look:'.mb_strtoupper($chars[$item['character']]['name'] ?? '?').'/'.mb_strtolower($item['name']),
            'environment' => 'environment:'.mb_strtoupper($item['name']),
            'prop' => 'prop:'.mb_strtolower($item['name']),
            'scene' => 'scene:'.$item['number'],
            'shot' => 'shot:'.$scene($item['scene']).'-'.$item['number'],
            'dialogue', 'sound', 'blocking', 'music' => $dept.':'.$scene($item['scene'] ?? null).'#'.$idx(['dialogue' => 'dialogue', 'sound' => 'sound', 'blocking' => 'blocking', 'music' => 'music'][$dept], $item),
            'continuity' => 'continuity:'.mb_strtolower($item['subject']).'#'.md5($item['note']),
            default => $dept.':'.($item['ref'] ?? '?'),
        };
    }

    private static function display(string $name): string
    {
        return mb_strtoupper($name) === $name ? Str::title(mb_strtolower($name)) : $name;
    }

    private function findCharacter(Project $p, string $name): ?Character
    {
        return Character::where('project_id', $p->id)->whereRaw('LOWER(name) = ?', [mb_strtolower(self::display($name))])->first()
            ?? Character::where('project_id', $p->id)->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first();
    }

    private function findEnvironment(Project $p, string $name): ?Environment
    {
        return Environment::where('project_id', $p->id)->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first();
    }

    private function findProp(Project $p, string $name): ?Prop
    {
        return Prop::where('project_id', $p->id)->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first();
    }

    /** The project's current screenplay breakdown: its scene records hold the prepared scenes (owner decision 1). */
    public function sceneHome(Project $p): ?ScreenplayAnalysis
    {
        if ($p->kind === 'quick') {
            return null;   // Quick Creation never gets a forced screenplay; its scenes stay preparation drafts
        }

        return ScreenplayAnalysis::where('project_id', $p->id)->whereIn('status', ['ready', 'approved'])->latest('id')->first();
    }

    private function findScene(Project $p, string $number): ?AnalysisScene
    {
        $home = $this->sceneHome($p);

        return $home ? $home->scenes()->where('number', $number)->orderBy('position')->first() : null;
    }

    private function findCue(Project $p, string $key): ?ProductionCue
    {
        return ProductionCue::where('project_id', $p->id)->where('natural_key', $key)->first();
    }

    private function findShot(Project $p, string $scene, string $number): ?Shot
    {
        return Shot::where('project_id', $p->id)->where('scene_number', $scene)->where('shot_number', $number)->first();
    }

    public static function get($model, string $field): mixed
    {
        if (! $model) {
            return null;
        }
        if (str_starts_with($field, 'settings.')) {
            return ($model->settings ?? [])[substr($field, 9)] ?? null;
        }

        return $model->{$field};
    }

    public static function same(mixed $a, mixed $b): bool
    {
        $n = fn ($v) => is_array($v) ? json_encode(array_values($v)) : (is_numeric($v) ? (string) (0 + $v) : trim((string) $v));

        return $n($a) === $n($b);
    }

    // ------------------------------------------------------------------ plan (dry run)

    /**
     * @return array<int,array{key:string, department:string, ref:string, label:string, model:?object, entity_type:?string,
     *               action:string, origin:string, suggested:bool, fields:array, issues:array, diff:array}>
     */
    public function plan(PreparedImport $imp, array $choices = []): array
    {
        $project = $imp->project;
        $doc = $imp->document;
        $prevDoc = $imp->previous?->document;
        $sn = $this->sceneNumbers($doc);
        $chars = $this->byRef($doc, 'characters');
        $envs = $this->byRef($doc, 'environments');
        $scenes = $this->byRef($doc, 'scenes');
        $includeSuggestions = (bool) ($choices['include_suggestions'] ?? false);
        $missingBy = collect($doc['missing'])->groupBy(fn ($m) => (string) ($m['target'] ?? ''));
        $conflictsBy = collect($doc['conflicts'])->groupBy(fn ($m) => (string) ($m['target'] ?? ''));
        $uncertainNames = collect($imp->warnings['similar_characters'] ?? [])->flatten()->map(fn ($n) => mb_strtoupper($n))->all();
        $out = [];

        $add = function (string $dept, array $item, string $label, $model, ?string $type, array $fields, array $issues = []) use (&$out, $doc, $prevDoc, $missingBy, $conflictsBy, $includeSuggestions) {
            $key = $this->naturalKey($dept, $item, $doc);
            $origin = $item['origin'] ?? 'suggested';
            $suggested = $origin === 'suggested';
            $locked = $model && (($model->status ?? null) === 'approved' || ($model instanceof Shot && in_array($model->status, ['under_review', 'approved'], true))
                || ($model instanceof AnalysisScene && $model->analysis?->status === 'approved'));
            $manual = $model && method_exists($model, 'getCasts') && array_key_exists('origin', $model->getCasts()) ? (array) ($model->origin ?? []) : [];
            // Field ownership from earlier applied imports (also for records without an origin column, e.g. shots).
            foreach ($model ? $this->writtenValues($model) : [] as $f => $h) {
                if (! isset($manual[$f]) || $manual[$f] === 'prepared') {
                    $manual[$f] = $h['origin'] === 'manual' || ! self::same(self::get($model, $f), $h['value']) ? 'manual' : 'prepared';
                }
            }
            $prevFields = $prevDoc ? $this->previousFields($dept, $key, $prevDoc) : null;
            $fieldPlan = [];
            foreach ($fields as $f => $incoming) {
                if ($incoming === null || $incoming === '' || $incoming === []) {
                    continue;
                }
                $current = self::get($model, $f);
                $action = match (true) {
                    ! $model => 'create',
                    self::same($current, $incoming) => 'unchanged',
                    $locked => 'kept_approved',
                    ($manual[$f] ?? null) === 'manual' => 'kept_manual',
                    blank($current) || $current === [] => 'fill',
                    in_array($manual[$f] ?? null, ['prepared', 'screenplay'], true) => 'update',
                    default => 'kept_manual',
                };
                $fieldPlan[$f] = ['incoming' => $incoming, 'current' => $current, 'action' => $action,
                    'changed_since_previous' => $prevFields !== null && array_key_exists($f, $prevFields) && ! self::same($prevFields[$f], $incoming),
                    'previous_import' => $prevFields[$f] ?? null];
            }
            $actions = array_unique(array_column($fieldPlan, 'action'));
            $action = ! $model ? 'create' : (array_intersect($actions, ['fill', 'update']) ? 'update' : ($actions === ['unchanged'] || ! $actions ? 'unchanged' : ($locked ? 'kept_approved' : 'kept_manual')));
            $ref = $item['ref'] ?? $dept;
            foreach ($missingBy->get($ref, []) as $m) {
                $issues[] = ['type' => 'missing', 'field' => $m['field'], 'note' => $m['note'] ?? ('Missing: '.$m['field'])];
            }
            foreach ($conflictsBy->get($ref, []) as $c) {
                $issues[] = ['type' => 'conflict', 'field' => $c['field'] ?? null, 'note' => $c['note']];
            }
            $out[] = ['key' => $key, 'department' => $dept, 'ref' => $ref, 'label' => $label, 'model' => $model, 'entity_type' => $type,
                'action' => $action, 'origin' => $origin, 'suggested' => $suggested, 'locked' => $locked,
                'included' => ! $suggested || $includeSuggestions || $dept === 'story',
                'fields' => $fieldPlan, 'issues' => $issues, 'is_new_since_previous' => $prevDoc !== null && $prevFields === null];
        };

        // Story (existing Story & Synopsis fields; an approved story is never overwritten).
        $story = $project->story();
        $storyFields = ['working_title' => $doc['project']['title'], 'logline' => $doc['logline'], 'synopsis' => $doc['synopsis'], 'beats' => $doc['story']];
        if (array_filter($storyFields)) {
            $add('story', ['ref' => 'story', 'origin' => $doc['mode'] === 'create' ? 'suggested' : 'extracted'], 'Story & Synopsis', $story, ProjectStory::class, $storyFields);
        }
        foreach ($doc['characters'] as $c) {
            $issues = in_array(mb_strtoupper($c['name']), $uncertainNames, true) ? [['type' => 'conflict', 'field' => 'name', 'note' => 'A similar name exists in this screenplay — confirm it is not the same character.']] : [];
            $add('character', $c, self::display($c['name']), $this->findCharacter($project, $c['name']), Character::class,
                ['name' => self::display($c['name']), 'role' => $c['role'], 'age_range' => $c['age_range'], 'description' => $c['description'], 'appearance' => $c['appearance']], $issues);
        }
        foreach ($doc['looks'] as $l) {
            $owner = $chars[$l['character']] ?? null;
            $ch = $owner ? $this->findCharacter($project, $owner['name']) : null;
            $model = $ch ? $ch->looks()->whereRaw('LOWER(name) = ?', [mb_strtolower($l['name'])])->first() : null;
            $add('look', $l, self::display($owner['name'] ?? '?').' — '.$l['name'], $model, CharacterLook::class, ['name' => $l['name'], 'wardrobe' => $l['wardrobe'],
                'hair' => $l['hair'], 'makeup' => $l['makeup'], 'conditions' => $l['conditions'],
                'scenes' => array_values(array_filter(array_map(fn ($r) => $sn[$r] ?? null, $l['scenes'])))]);
        }
        foreach ($doc['environments'] as $e) {
            $times = collect($doc['scenes'])->where('environment', $e['ref'])->pluck('time_of_day')->filter()->unique()->values()->implode(', ');
            $add('environment', $e, self::display($e['name']), $this->findEnvironment($project, $e['name']), Environment::class,
                ['name' => self::display($e['name']), 'description' => $e['description'], 'settings.setting' => $e['setting'], 'settings.era' => $e['era'], 'settings.time_of_day' => $times ?: null]);
        }
        foreach ($doc['props'] as $pr) {
            $holder = $pr['held_by'] ? ($chars[$pr['held_by']] ?? null) : null;
            $add('prop', $pr, self::display($pr['name']), $this->findProp($project, $pr['name']), Prop::class, ['name' => self::display($pr['name']),
                'description' => $pr['description'], 'scenes' => array_values(array_filter(array_map(fn ($r) => $sn[$r] ?? null, $pr['scenes']))),
                'character_id' => $holder ? $this->findCharacter($project, $holder['name'])?->id : null]);
        }
        // Scenes are saved in the project's screenplay scene records (owner decision 1); Quick Creation keeps them as drafts.
        $sceneType = $project->kind === 'quick' ? null : AnalysisScene::class;
        foreach ($doc['scenes'] as $s) {
            $add('scene', $s, 'Scene '.$s['number'].($s['heading'] ? ' — '.$s['heading'] : ''), $sceneType ? $this->findScene($project, (string) $s['number']) : null, $sceneType, [
                'heading' => $s['heading'], 'location' => $s['environment'] ? mb_strtoupper($envs[$s['environment']]['name'] ?? '') ?: null : null,
                'time_of_day' => $s['time_of_day'], 'notes' => $s['weather'] ? 'Weather: '.$s['weather'] : null, 'summary' => $s['summary'],
                'characters' => array_values(array_map(fn ($r) => mb_strtoupper($chars[$r]['name'] ?? '?'), $s['characters']))]);
        }
        foreach ($doc['shots'] as $sh) {
            $scene = $scenes[$sh['scene']] ?? null;
            $num = $sn[$sh['scene']] ?? '?';
            $lines = collect($doc['dialogue'])->where('shot', $sh['ref']);
            $speakers = $lines->pluck('character')->unique()->map(fn ($r) => mb_strtoupper($chars[$r]['name'] ?? '?'))->values()->all();
            $notes = array_filter([$sh['lighting'] ? 'Lighting: '.$sh['lighting'] : null, $sh['emotion'] ? 'Emotion: '.$sh['emotion'] : null,
                $sh['start_frame'] ? 'Start frame: '.$sh['start_frame'] : null, $sh['end_frame'] ? 'End frame: '.$sh['end_frame'] : null]);
            $issues = [];
            if (! $sh['framing']) {
                $issues[] = ['type' => 'missing', 'field' => 'framing', 'note' => 'No framing given — choose one (cards below).'];
            }
            $add('shot', $sh, "Shot {$num}-{$sh['number']}".($sh['supplied'] ? ' · from the screenplay' : ' · suggested coverage'),
                $this->findShot($project, $num, (string) $sh['number']), Shot::class, [
                    'framing' => $sh['framing'], 'angle' => $sh['angle'], 'movement' => $sh['movement'], 'duration_seconds' => $sh['duration_seconds'],
                    'action' => $sh['description'], 'location' => $scene && $scene['environment'] ? mb_strtoupper($envs[$scene['environment']]['name'] ?? '') : null,
                    'time_of_day' => $scene['time_of_day'] ?? null, 'characters' => $speakers ?: null,
                    'dialogue' => $lines->isNotEmpty() ? $lines->map(fn ($d) => $this->dialogueLine($d, $chars))->implode("\n") : null,
                    'director_notes' => $notes ? implode("\n", $notes) : null], $issues);
        }
        foreach ($doc['dialogue'] as $d) {
            $who = $chars[$d['character']] ?? null;
            $issues = [];
            if (! $d['shot']) {
                $issues[] = ['type' => 'missing', 'field' => 'shot', 'note' => 'Not linked to a shot yet — it is linked when the scene has coverage.'];
            }
            if ($who && in_array(mb_strtoupper($who['name']), $uncertainNames, true)) {
                $issues[] = ['type' => 'conflict', 'field' => 'character', 'note' => 'Speaker name is similar to another character — confirm the assignment.'];
            }
            $add('dialogue', $d, self::display($who['name'] ?? '?').' · scene '.($sn[$d['scene']] ?? '?').': '.Str::limit($d['text'], 60), null, null, [
                'character' => self::display($who['name'] ?? '?'), 'text' => $d['text'], 'parenthetical' => $d['parenthetical'], 'mode' => $d['mode'],
                'language' => $d['language'], 'delivery' => $d['delivery'], 'intensity' => $d['intensity'], 'voice_suggestion' => $who['voice_suggestion'] ?? null], $issues);
        }
        // Sound, music and blocking are saved as production cue records (owner decision 1), matched by a stable key.
        foreach (['sound' => 'cue', 'music' => 'direction', 'blocking' => 'note'] as $g => $main) {
            foreach ($doc[$g] as $x) {
                $fields = ['text' => $x[$main], 'scene_number' => $sn[$x['scene'] ?? ''] ?? null];
                if ($g === 'blocking') {
                    $holder = $x['character'] ? ($chars[$x['character']] ?? null) : null;
                    $fields += ['character_id' => $holder ? $this->findCharacter($project, $holder['name'])?->id : null, 'rehearsal' => $x['rehearsal']];
                }
                if ($g === 'sound') {
                    $fields['kind'] = $x['kind'];
                }
                $add($g, $x, ucfirst($g).' · scene '.($fields['scene_number'] ?? '—').': '.Str::limit($x[$main], 60),
                    $this->findCue($project, $this->naturalKey($g, $x, $doc)), ProductionCue::class, $fields);
            }
        }
        foreach ($doc['continuity'] as $n) {
            $add('continuity', $n, Str::limit($n['subject'].': '.$n['note'], 90), null, null, ['subject' => $n['subject'], 'note' => $n['note'],
                'scenes' => array_values(array_filter(array_map(fn ($r) => $sn[$r] ?? null, $n['scenes'])))]);
        }

        return $out;
    }

    // ------------------------------------------------------------------ owner decision 3: preset preselection

    /** Eligible fields: prepared value => preset field (canonical library field) and the level it is assigned at. */
    private const PRESET_FIELDS = [
        'shot' => ['framing' => ['camera|size', 'framing'], 'angle' => ['camera|angle', 'angle'], 'movement' => ['camera|movement', 'movement']],
        'scene' => ['time_of_day' => ['asset|environment|time', null], 'weather' => ['asset|environment|weather', null]],
    ];

    private static function norm(?string $v): string
    {
        return preg_replace('/[^a-z0-9]+/', '', mb_strtolower(str_replace(['’', '?'], "'", (string) $v)));
    }

    /**
     * For each empty eligible field: a unique, compatible, permitted library preset (canonical id + version) is
     * preselected as an editable draft. Several matches, a conflict or no match leave it unresolved with choices.
     * Existing manual, inherited, locked and approved assignments are kept. Nothing is approved, generated or charged.
     *
     * @return array<string,array{key:string, level:string, scope:string, target:string, property:string, field:string, field_label:string,
     *               value:string, state:string, origin:string, candidates:array<int,int>, options:array<int,array>, selected:?int}>
     */
    public function presetPlan(PreparedImport $imp, array $choices = []): array
    {
        $project = $imp->project;
        $doc = $imp->document;
        $sn = $this->sceneNumbers($doc);
        $picks = (array) ($choices['presets'] ?? []);
        $includeSuggestions = (bool) ($choices['include_suggestions'] ?? false);
        $fields = collect(self::PRESET_FIELDS)->flatten(1)->pluck(0)->unique()->values()->all();
        $library = LibraryPreset::visibleTo($imp->user_id)->whereIn('field', $fields)->orderBy('position')->orderBy('id')->get()->groupBy('field');
        $assignments = PresetAssignment::where('project_id', $project->id)->get();
        $has = fn (string $level, ?string $scope, string $property) => $assignments->first(fn ($a) => $a->level === $level
            && (string) $a->scope_key === (string) $scope && array_key_exists($property, (array) $a->values));
        $rows = [];

        $row = function (string $level, string $scopeKey, string $target, string $label, string $field, string $value, ?string $mapKey, ?Shot $shot, ?string $sceneNo)
            use (&$rows, $library, $has, $picks) {
            $options = $library->get($field, collect());
            $property = str_replace('|', '.', $field);
            $candidates = $options->filter(function ($p) use ($value, $mapKey) {
                if ($mapKey) {   // Director Vision code ("cu") against the preset's own mapping
                    return (CameraPresetMap::changes($p)['details'][$mapKey] ?? null) === $value;
                }

                return self::norm($p->name) === self::norm($value) || self::norm($p->value) === self::norm($value);
            })->pluck('id')->values()->all();
            $key = $scopeKey.'|'.$property;
            $kept = null;
            if ($shot && in_array($shot->status, ['approved', 'under_review'], true)) {
                $kept = 'Kept: the shot is approved or under review (locked).';
            } elseif ($shot && ($a = $has('manual', (string) $shot->id, $property) ?: $has('shot', (string) $shot->id, $property))) {
                $kept = 'Kept: '.($a->locked ? 'locked' : ($a->level === 'manual' ? 'manual' : 'existing shot')).' assignment ('.$a->source().').';
            } elseif ($level === 'scene' && ($a = $has('scene', $sceneNo, $property))) {
                $kept = 'Kept: existing scene assignment ('.$a->source().').';
            } elseif ($level === 'shot' && $sceneNo !== null && ($a = $has('scene', $sceneNo, $property))) {
                $kept = 'Kept: inherited from the scene preset ('.$a->source().').';
            } elseif ($a = $has('project', null, $property)) {
                $kept = 'Kept: inherited from the project preset ('.$a->source().').';
            }
            $pick = $picks[$key] ?? null;
            $state = $kept ? 'kept' : (count($candidates) === 1 ? 'preselected' : (count($candidates) > 1 ? 'choose' : 'none'));
            $selected = null;
            $origin = match ($state) {
                'kept' => $kept,
                'preselected' => 'Preselected — the only compatible preset for “'.$label.'”.',
                'choose' => count($candidates).' compatible presets match “'.$label.'” — choose one or leave it unresolved.',
                default => 'No compatible preset matches “'.$label.'” — choose one or leave it unresolved.',
            };
            if (! $kept) {
                if ($pick === 'none') {
                    $origin = 'Cleared by you — left unresolved.';
                } elseif ($pick !== null && $options->contains('id', (int) $pick)) {
                    $selected = (int) $pick;
                    $origin = 'Chosen by you.';
                } elseif ($state === 'preselected') {
                    $selected = $candidates[0];
                }
            }
            $rows[$key] = ['key' => $key, 'level' => $level, 'scope' => $scopeKey, 'target' => $target, 'property' => $property, 'field' => $field,
                'field_label' => $options->first()?->field_label ?? $property, 'value' => $label, 'state' => $state, 'origin' => $origin,
                'candidates' => $candidates, 'selected' => $selected,
                'options' => $options->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'version' => (int) $p->version, 'source' => "preset:{$p->id}@v{$p->version}",
                    'standard' => $p->isStandard()])->values()->all()];
        };

        foreach ($doc['shots'] as $sh) {
            if (($sh['origin'] ?? 'suggested') === 'suggested' && ! $includeSuggestions) {
                continue;
            }
            $num = $sn[$sh['scene']] ?? null;
            if ($num === null) {
                continue;
            }
            $shot = $this->findShot($project, $num, (string) $sh['number']);
            foreach (self::PRESET_FIELDS['shot'] as $f => [$field, $mapKey]) {
                if (! $sh[$f]) {
                    continue;
                }
                $label = match ($f) {
                    'framing' => StoryboardPanel::FRAMINGS[$sh[$f]][0] ?? $sh[$f],
                    'angle' => StoryboardPanel::ANGLES[$sh[$f]] ?? $sh[$f],
                    default => StoryboardPanel::MOVEMENTS[$sh[$f]] ?? $sh[$f],
                };
                $row('shot', "shot:{$num}-{$sh['number']}", "Shot {$num}-{$sh['number']}", $label, $field, $sh[$f], $mapKey, $shot, $num);
            }
        }
        foreach ($doc['scenes'] as $sc) {
            foreach (self::PRESET_FIELDS['scene'] as $f => [$field]) {
                if (! $sc[$f]) {
                    continue;
                }
                $row('scene', 'scene:'.$sc['number'], 'Scene '.$sc['number'], Str::title(mb_strtolower($sc[$f])), $field, $sc[$f], null, null, (string) $sc['number']);
            }
        }

        return $rows;
    }

    /** Saves the selected presets as draft assignments through the shared preset service (no approval, no charge). */
    private function applyPresets(PreparedImport $imp, User $user, array $choices): array
    {
        $r = ['created' => 0, 'kept' => 0, 'skipped' => 0, 'unresolved' => 0];
        $project = $imp->project;
        $stack = app(PresetStack::class);
        foreach ($this->presetPlan($imp, $choices) as $row) {
            if ($row['state'] === 'kept') {
                $r['kept']++;

                continue;
            }
            if (! $row['selected']) {
                $r['unresolved']++;

                continue;
            }
            $scope = $row['level'] === 'scene' ? Str::after($row['scope'], 'scene:') : null;
            if ($row['level'] === 'shot') {
                [$sc, $no] = explode('-', Str::after($row['scope'], 'shot:'), 2);
                $scope = $this->findShot($project, $sc, $no)?->id;
                if (! $scope) {
                    $r['skipped']++;

                    continue;
                }
            }
            $preset = LibraryPreset::visibleTo($user->id)->find($row['selected']);
            if (! $preset || $preset->field !== $row['field']) {
                $r['skipped']++;   // no longer permitted or not compatible

                continue;
            }
            $res = $stack->add($user, $project, $row['level'], (string) $scope, $preset);
            if (! $res['saved'] || ! $res['assignment']) {
                $r['unresolved']++;   // conflicts with an assignment at the same level: left for the director

                continue;
            }
            PreparedItem::create(['prepared_import_id' => $imp->id, 'project_id' => $project->id, 'department' => 'preset', 'ref' => Str::limit($row['key'], 40, ''),
                'label' => Str::limit($row['target'].' · '.$row['field_label'].': '.$preset->name.' (preset:'.$preset->id.'@v'.$preset->version.')', 200, ''),
                'entity_type' => PresetAssignment::class, 'entity_id' => $res['assignment']->id, 'created_entity' => true,
                'fields' => ['_key' => 'preset:'.$row['key'], 'values' => ['value' => $res['assignment']->values, 'previous' => null,
                    'origin' => str_starts_with($row['origin'], 'Chosen') ? 'manual' : 'suggested']],
                'origin' => str_starts_with($row['origin'], 'Chosen') ? 'manual' : 'suggested', 'status' => 'draft']);
            $r['created']++;
        }

        return $r;
    }

    /** field => [origin prepared|manual, value] last written to this record by an applied import. */
    private function writtenValues($model): array
    {
        $out = [];
        PreparedItem::where('entity_type', get_class($model))->where('entity_id', $model->id)
            ->whereHas('preparedImport', fn ($q) => $q->where('status', 'applied'))->orderByDesc('id')->get()
            ->each(function ($i) use (&$out) {
                foreach (collect($i->fields)->except('_key') as $f => $fv) {
                    $out[$f] ??= array_key_exists('edited', (array) $fv) ? ['origin' => 'manual', 'value' => $fv['edited']] : ['origin' => 'prepared', 'value' => $fv['value'] ?? null];
                }
            });

        return $out;
    }

    private function dialogueLine(array $d, array $chars): string
    {
        $tags = array_filter([$d['mode'] === 'voice_over' ? 'V.O.' : ($d['mode'] === 'off_screen' ? 'O.S.' : null), $d['parenthetical']]);

        return mb_strtoupper($chars[$d['character']]['name'] ?? '?').($tags ? ' ('.implode(', ', $tags).')' : '').': '.$d['text'];
    }

    /** Fields the previous import gave for the same natural key (null = item absent before). */
    private function previousFields(string $dept, string $key, array $prevDoc): ?array
    {
        $group = ['character' => 'characters', 'look' => 'looks', 'environment' => 'environments', 'prop' => 'props', 'scene' => 'scenes', 'shot' => 'shots',
            'dialogue' => 'dialogue', 'sound' => 'sound', 'music' => 'music', 'blocking' => 'blocking', 'continuity' => 'continuity'][$dept] ?? null;
        if ($dept === 'story') {
            return ['working_title' => $prevDoc['project']['title'] ?? null, 'logline' => $prevDoc['logline'] ?? null, 'synopsis' => $prevDoc['synopsis'] ?? null, 'beats' => $prevDoc['story'] ?? null];
        }
        foreach ($prevDoc[$group] ?? [] as $item) {
            if ($this->naturalKey($dept, $item, $prevDoc) === $key) {
                $chars = $this->byRef($prevDoc, 'characters');
                $sn = $this->sceneNumbers($prevDoc);

                return match ($dept) {
                    'character' => ['name' => self::display($item['name']), 'role' => $item['role'], 'age_range' => $item['age_range'], 'description' => $item['description'], 'appearance' => $item['appearance']],
                    'shot' => ['framing' => $item['framing'], 'angle' => $item['angle'], 'movement' => $item['movement'], 'duration_seconds' => $item['duration_seconds'], 'action' => $item['description']],
                    'dialogue' => ['text' => $item['text'], 'parenthetical' => $item['parenthetical'], 'mode' => $item['mode'], 'character' => self::display($chars[$item['character']]['name'] ?? '?')],
                    'environment' => ['name' => self::display($item['name']), 'description' => $item['description'], 'settings.setting' => $item['setting'], 'settings.era' => $item['era']],
                    'prop' => ['name' => self::display($item['name']), 'description' => $item['description'], 'scenes' => array_values(array_filter(array_map(fn ($r) => $sn[$r] ?? null, $item['scenes'])))],
                    'scene' => ['time_of_day' => $item['time_of_day'], 'weather' => $item['weather'], 'summary' => $item['summary']],
                    default => collect($item)->except(['ref', 'origin', 'evidence'])->all(),
                };
            }
        }

        return null;
    }

    /** Field-level diff against the previous applied import (only fields that changed between the two imports). */
    public function diff(PreparedImport $imp): array
    {
        if (! $imp->previous_id) {
            return [];
        }
        $rows = [];
        foreach ($this->plan($imp, ['include_suggestions' => true]) as $p) {
            if ($p['is_new_since_previous']) {
                $rows[] = ['key' => $p['key'], 'label' => $p['label'], 'field' => '*', 'old' => null, 'new' => 'new item', 'id' => $p['key'].'|*'];
            }
            foreach ($p['fields'] as $f => $fp) {
                if ($fp['changed_since_previous']) {
                    $rows[] = ['key' => $p['key'], 'label' => $p['label'], 'field' => $f, 'old' => $fp['previous_import'], 'new' => $fp['incoming'], 'id' => $p['key'].'|'.$f];
                }
            }
        }

        return $rows;
    }

    // ------------------------------------------------------------------ Quick Fill All

    /**
     * Applies the director's reviewed choices as linked drafts.
     * $choices: include_suggestions (bool), exclude (natural keys), reject (diff ids "key|field" not accepted).
     */
    public function apply(PreparedImport $imp, User $user, array $choices, int $revision): array
    {
        $project = $imp->project;
        abort_unless($user->can('update', $project), 403);

        return DB::transaction(function () use ($imp, $user, $choices, $revision, $project) {
            $locked = PreparedImport::whereKey($imp->id)->lockForUpdate()->first();
            if ($locked->status !== 'preview') {
                throw new RuntimeException('This preparation was already applied or discarded. Nothing was changed.');
            }
            if ($locked->revision !== $revision) {
                throw new RuntimeException('This preview changed in another window. Reload it and review again — nothing was changed.');
            }
            $exclude = array_flip((array) ($choices['exclude'] ?? []));
            $reject = array_flip((array) ($choices['reject'] ?? []));
            $report = array_fill_keys(self::ORDER, ['created' => 0, 'filled' => 0, 'updated' => 0, 'kept' => 0, 'skipped' => 0]);
            $sceneShots = [];

            // The screenplay itself goes into the existing screenplay import first (a reviewable analysis, never auto-approved):
            // its scene records are where the prepared scenes are saved (owner decision 1).
            $screenplay = $locked->document['screenplay'] ?: ($locked->mode === 'analyse' ? $locked->source_text : null);
            $report['screenplay'] = $this->storeScreenplay($project, $user, (string) $screenplay);

            foreach ($this->plan($locked, $choices) as $p) {
                $d = $p['department'];
                if (isset($exclude[$p['key']]) || ! $p['included'] || ($p['is_new_since_previous'] && isset($reject[$p['key'].'|*']))) {
                    $report[$d]['skipped']++;

                    continue;
                }
                $writes = [];
                foreach ($p['fields'] as $f => $fp) {
                    if (isset($reject[$p['key'].'|'.$f])) {
                        $report[$d]['kept']++;

                        continue;
                    }
                    if (in_array($fp['action'], ['create', 'fill', 'update'], true)) {
                        $writes[$f] = $fp;
                    } elseif (str_starts_with($fp['action'], 'kept')) {
                        $report[$d]['kept']++;
                    }
                }
                $model = $p['model'];
                $created = false;
                if ($p['entity_type'] && ! $writes && ! ($d === 'scene' && $model && ! PreparedItem::where('entity_type', get_class($model))->where('entity_id', $model->id)
                    ->whereHas('preparedImport', fn ($q) => $q->where('status', 'applied'))->exists())) {
                    continue;   // identical reimport: nothing to write, no duplicate
                }
                // (A scene record the screenplay import just wrote is still linked once, so Preparation shows the same record.)
                if ($p['entity_type']) {
                    [$model, $created] = $this->write($project, $p, $model, $writes, $locked, $user);
                    if (! $model && $d === 'scene') {
                        // No screenplay record can hold it (e.g. a response without screenplay text): keep it as a draft here.
                        $p['entity_type'] = null;
                        $p['issues'][] = ['type' => 'missing', 'field' => 'screenplay', 'note' => 'No screenplay breakdown to hold this scene yet — import the screenplay, then prepare again.'];
                    } elseif (! $model) {
                        $report[$d]['skipped']++;

                        continue;
                    }
                }
                if (! $p['entity_type'] && PreparedItem::where('project_id', $project->id)->where('department', $d)->whereHas('preparedImport', fn ($q) => $q->where('status', 'applied'))
                    ->get()->contains(fn ($i) => ($i->fields['_key'] ?? null) === $p['key'] && self::same(collect($i->fields)->except('_key')->map(fn ($x) => $x['value'] ?? null)->all(), collect($p['fields'])->map(fn ($x) => $x['incoming'])->all()))) {
                    continue;   // the same preparation item already exists from an earlier import
                }
                $fields = ['_key' => $p['key']];
                foreach (($p['entity_type'] ? $writes : $p['fields']) as $f => $fp) {
                    $fields[$f] = ['value' => $fp['incoming'], 'previous' => $fp['current'], 'origin' => $p['origin']];
                }
                if ($created && $model instanceof Shot) {
                    // Required shot columns not given by the source keep the system default, labelled inherited and unconfirmed.
                    foreach (['framing', 'angle', 'movement'] as $f) {
                        if (! isset($fields[$f])) {
                            $fields[$f] = ['value' => $model->{$f}, 'previous' => null, 'origin' => 'inherited'];
                        }
                    }
                }
                $hasIssue = collect($p['issues'])->contains(fn ($i) => $i['type'] === 'conflict');
                PreparedItem::create(['prepared_import_id' => $locked->id, 'project_id' => $project->id, 'department' => $d, 'ref' => Str::limit($p['ref'], 40, ''),
                    'label' => Str::limit($p['label'], 200, ''), 'entity_type' => $model ? get_class($model) : null, 'entity_id' => $model?->id,
                    'created_entity' => $created, 'fields' => $fields, 'origin' => $p['origin'], 'status' => $hasIssue ? 'conflict' : 'draft', 'issues' => $p['issues'] ?: null]);
                $report[$d][$created ? 'created' : ($p['entity_type'] ? (collect($writes)->contains(fn ($w) => $w['action'] === 'update') ? 'updated' : 'filled') : 'created')]++;
                if ($model instanceof Shot) {
                    $sceneShots[$model->scene_number][] = $model->id;
                }
            }

            // Owner decision 3: the director's reviewed preset selections become draft assignments.
            $report['preset'] = $this->applyPresets($locked, $user, $choices) + $report['preset'];

            // Billable inputs changed: open quotes of this project are stale.
            GenerationQuote::where('project_id', $project->id)->where('status', 'open')->update(['status' => 'expired']);
            $locked->update(['status' => 'applied', 'applied_at' => now(), 'choices' => $choices, 'report' => $report, 'revision' => $locked->revision + 1]);
            $sum = collect($report)->except('screenplay')->reduce(fn ($c, $r) => ['created' => $c['created'] + $r['created'], 'filled' => $c['filled'] + $r['filled'], 'updated' => $c['updated'] + $r['updated'], 'kept' => $c['kept'] + $r['kept']], ['created' => 0, 'filled' => 0, 'updated' => 0, 'kept' => 0]);
            Activity::log($project, 'preparation.applied', "Quick Fill All: {$sum['created']} created, {$sum['filled']} filled, {$sum['updated']} updated, {$sum['kept']} kept — all as drafts");

            return $report;
        });
    }

    /** @return array{0: ?object, 1: bool} */
    private function write(Project $project, array $p, $model, array $writes, PreparedImport $imp, User $user): array
    {
        $values = collect($writes)->map(fn ($w) => $w['incoming'])->all();
        $created = false;
        switch ($p['entity_type']) {
            case ProjectStory::class:
                $latest = $project->story();
                if ($latest && $latest->status === 'approved') {
                    return [null, false];
                }
                $model = $latest ?? $project->stories()->create(['version' => ($latest?->version ?? 0) + 1, 'status' => 'draft',
                    'direction' => 'intimate', 'genre' => 'Drama', 'structure' => 'Three act']);
                $created = ! $latest;
                break;
            case Character::class:
                if (! $model) {
                    $model = Character::create(['project_id' => $project->id, 'name' => Str::limit($values['name'], 100, ''), 'status' => 'draft']);
                    $created = true;
                }
                break;
            case CharacterLook::class:
                if (! $model) {
                    $doc = $imp->document;
                    $owner = collect($doc['characters'])->firstWhere('ref', collect($doc['looks'])->firstWhere('ref', $p['ref'])['character'] ?? null);
                    $ch = $owner ? $this->findCharacter($project, $owner['name']) : null;
                    if (! $ch) {
                        return [null, false];
                    }
                    $model = $ch->looks()->create(['name' => Str::limit($values['name'], 100, ''), 'is_default' => false, 'status' => 'draft',
                        'position' => (int) $ch->looks()->max('position') + 1]);
                    $created = true;
                }
                break;
            case Environment::class:
                if (! $model) {
                    $model = Environment::create(['project_id' => $project->id, 'name' => Str::limit($values['name'], 150, '')]);
                    $created = true;
                }
                break;
            case Prop::class:
                if (! $model) {
                    $model = Prop::create(['project_id' => $project->id, 'name' => Str::limit($values['name'], 150, '')]);
                    $created = true;
                }
                break;
            case Shot::class:
                if (! $model) {
                    [$scene, $num] = explode('-', Str::after($p['key'], 'shot:'), 2);
                    $model = $this->shots->create($project, $scene);
                    if (! $this->findShot($project, $scene, $num)) {
                        $model->shot_number = $num;
                    }
                    // Linked to the scene record of the current screenplay revision (owner decision 1).
                    $model->analysis_scene_id ??= $this->findScene($project, $scene)?->id;
                    $created = true;
                }
                break;
            case AnalysisScene::class:
                if (! $model) {
                    $home = $this->sceneHome($project);
                    if (! $home) {
                        return [null, false];
                    }
                    $number = Str::after($p['key'], 'scene:');
                    $model = $home->scenes()->create(['position' => (int) $home->scenes()->max('position') + 1, 'number' => Str::limit($number, 10, ''),
                        'heading' => Str::limit((string) ($values['heading'] ?? 'SCENE '.$number), 255, '')]);
                    $created = true;
                }
                break;
            case ProductionCue::class:
                if (! $model) {
                    $home = $this->sceneHome($project);
                    $sceneNo = $values['scene_number'] ?? null;
                    $model = new ProductionCue(['project_id' => $project->id, 'department' => $p['department'], 'natural_key' => Str::limit($p['key'], 120, ''),
                        'text' => (string) ($values['text'] ?? ''), 'prepared_import_id' => $imp->id, 'status' => 'draft',
                        'source_version_id' => $home?->asset_version_id,
                        'analysis_scene_id' => $sceneNo !== null ? $this->findScene($project, (string) $sceneNo)?->id : null,
                        'shot_id' => $sceneNo !== null ? Shot::where('project_id', $project->id)->where('scene_number', (string) $sceneNo)->orderBy('position')->count() === 1
                            ? Shot::where('project_id', $project->id)->where('scene_number', (string) $sceneNo)->value('id') : null : null]);
                    $created = true;
                }
                if ($p['department'] === 'blocking' && ! array_key_exists('character_id', $values) && ! $model->character_id) {
                    // The character may have been created earlier in this same Quick Fill.
                    $x = collect($imp->document['blocking'])->first(fn ($b) => $this->naturalKey('blocking', $b, $imp->document) === $p['key']);
                    $holder = $x && $x['character'] ? collect($imp->document['characters'])->firstWhere('ref', $x['character']) : null;
                    $model->character_id = $holder ? $this->findCharacter($project, $holder['name'])?->id : null;
                }
                break;
        }
        foreach ($values as $f => $v) {
            if ($f === 'name' && ! $created) {
                continue;
            }
            if (str_starts_with($f, 'settings.')) {
                $s = $model->settings ?? [];
                $s[substr($f, 9)] = $v;
                $model->settings = $s;
            } else {
                $model->{$f} = $f === 'duration_seconds' ? min((float) $v, (float) config('v143.limits.max_clip_seconds', 30)) : $v;
            }
        }
        if ($model instanceof Shot && isset($values['framing'])) {
            $model->lens_mm = ShotDefaults::lensFor($values['framing']);
        }
        if (array_key_exists('origin', $model->getCasts())) {
            $o = (array) ($model->origin ?? []);
            foreach (array_keys($values) as $f) {
                $o[$f] = 'prepared';
            }
            $o['_prepared'] = $imp->id;
            $model->origin = $o;
        }
        $model->save();

        return [$model, $created];
    }

    private function storeScreenplay(Project $project, User $user, string $text): string
    {
        if (trim($text) === '' || $project->kind === 'quick') {
            return 'none';
        }
        try {
            $preview = $this->screenplays->preview($project, $user, $text, 'auto', 'prepared-screenplay.txt');
            if ($this->screenplays->isDuplicate($preview)) {
                $this->screenplays->cancel($preview);

                return 'unchanged';
            }
            $this->screenplays->commit($preview, $user);

            return 'stored for review';
        } catch (RuntimeException $e) {
            return 'not stored: '.$e->getMessage();
        }
    }

    // ------------------------------------------------------------------ uncertain cues, discard, transfer

    /**
     * Resolves one uncertain cue (Action / Speaker / Ignore) and re-extracts the preview deterministically.
     * Until resolved, the line stays action: no character is created and no dialogue is mapped.
     */
    public function resolveCue(PreparedImport $imp, User $user, string $key, string $choice): PreparedImport
    {
        abort_unless($user->can('update', $imp->project), 403);
        if (! in_array($choice, ['action', 'speaker', 'ignore'], true)) {
            throw new RuntimeException('Choose Action, Speaker or Ignore.');
        }
        if ($imp->status !== 'preview' || ! $imp->source_text) {
            throw new RuntimeException('Cues can only be resolved in an open screenplay preview.');
        }
        $resolutions = (array) ($imp->resolutions ?? []);
        $resolutions[$key] = $choice;
        $r = (new \App\Services\Screenplay\ScreenplayRecognizer)->recognize($imp->source_text, 'auto', ['cue_resolutions' => $resolutions]);
        $v = ImportContract::validate(ImportContract::fromRecognized($r, $imp->source_text), $imp->source_text);
        if (! $v['ok']) {
            throw new PreparationRejected($v['errors']);
        }
        $w = (array) $imp->warnings;
        $w['uncertain_cues'] = $r['uncertain_cues'];
        $w['similar_characters'] = $r['similar_characters'];
        $imp->update(['document' => $v['document'], 'resolutions' => $resolutions, 'warnings' => $w, 'revision' => $imp->revision + 1,
            'content_hash' => hash('sha256', json_encode($v['document'], JSON_UNESCAPED_UNICODE).'|'.ImportContract::normalizeText($imp->source_text))]);

        return $imp->fresh();
    }

    public function discard(PreparedImport $imp, User $user): void
    {
        abort_unless($user->can('update', $imp->project), 403);
        if ($imp->status === 'preview') {
            $imp->update(['status' => 'discarded', 'revision' => $imp->revision + 1]);
        }
    }

    /**
     * Quick Creation → project: copies selected prepared characters, environments and props into a project the person
     * may edit (explicit; never automatic). Existing records with the same name are only filled where empty.
     */
    public function transfer(PreparedImport $imp, User $user, Project $target, array $itemIds): array
    {
        abort_unless($user->can('update', $imp->project) && $user->can('update', $target), 403);
        if ($target->kind === 'quick' || $target->id === $imp->project_id) {
            throw new RuntimeException('Choose one of your film projects.');
        }
        $copy = ['character' => [Character::class, ['role', 'age_range', 'description', 'appearance']], 'environment' => [Environment::class, ['description', 'settings']],
            'prop' => [Prop::class, ['description']]];
        $done = [];
        DB::transaction(function () use ($imp, $target, $itemIds, $copy, &$done) {
            foreach ($imp->items()->whereIn('id', $itemIds)->whereIn('department', array_keys($copy))->get() as $item) {
                $src = $item->entity();
                if (! $src) {
                    continue;
                }
                [$class, $fields] = $copy[$item->department];
                $dest = $class::where('project_id', $target->id)->whereRaw('LOWER(name) = ?', [mb_strtolower($src->name)])->first()
                    ?? $class::create(['project_id' => $target->id, 'name' => $src->name] + ($class === Character::class ? ['status' => 'draft'] : []));
                foreach ($fields as $f) {
                    if (blank($dest->{$f}) && filled($src->{$f})) {
                        $dest->{$f} = $src->{$f};
                    }
                }
                $o = (array) ($dest->origin ?? []);
                $o['_transfer'] = 'quick:'.$imp->id;
                $dest->origin = $o;
                $dest->save();
                $done[] = $item->label;
            }
            Activity::log($target, 'preparation.transfer', count($done).' prepared item(s) transferred from Quick Creation');
        });

        return $done;
    }

    // ------------------------------------------------------------------ rollback

    /** Restores fields still holding the imported value; later independent edits and dependent records are kept. */
    public function rollback(PreparedImport $imp, User $user): array
    {
        abort_unless($user->can('update', $imp->project), 403);

        return DB::transaction(function () use ($imp, $user) {
            $locked = PreparedImport::whereKey($imp->id)->lockForUpdate()->first();
            if ($locked->status !== 'applied') {
                throw new RuntimeException('Only an applied preparation can be rolled back.');
            }
            $r = ['restored' => 0, 'kept' => [], 'deleted' => 0, 'kept_records' => []];
            foreach ($locked->items()->orderByDesc('id')->get() as $item) {
                $model = $item->entity();
                if (! $model) {
                    $item->delete();

                    continue;
                }
                $untouched = true;
                foreach (collect($item->fields)->except('_key') as $f => $fv) {
                    if (self::same(self::get($model, $f), $fv['value'])) {
                        if (str_starts_with($f, 'settings.')) {
                            $s = $model->settings ?? [];
                            $s[substr($f, 9)] = $fv['previous'];
                            $model->settings = $s;
                        } elseif ($f !== 'name') {
                            $model->{$f} = $fv['previous'];
                        }
                        $r['restored']++;
                    } else {
                        $untouched = false;
                        $r['kept'][] = "{$item->label}: {$f} (edited after the import)";
                    }
                }
                $deps = $this->dependencies($model);
                if ($item->created_entity && $untouched && ! $deps && $item->status !== 'approved') {
                    $model->delete();
                    $r['deleted']++;
                } else {
                    if ($item->created_entity) {
                        $r['kept_records'][] = $item->label.' — '.($deps ?: ($item->status === 'approved' ? 'approved' : 'edited after the import'));
                    }
                    if (array_key_exists('origin', $model->getCasts())) {
                        $o = (array) $model->origin;
                        foreach (array_keys(collect($item->fields)->except('_key')->all()) as $f) {
                            if (($o[$f] ?? null) === 'prepared') {
                                unset($o[$f]);
                            }
                        }
                        $model->origin = $o;
                    }
                    $model->save();
                }
            }
            GenerationQuote::where('project_id', $locked->project_id)->where('status', 'open')->update(['status' => 'expired']);
            $locked->update(['status' => 'rolled_back', 'rolled_back_at' => now(), 'revision' => $locked->revision + 1]);
            Activity::log($locked->project, 'preparation.rolled_back', "Preparation rolled back: {$r['restored']} fields restored, {$r['deleted']} records removed, ".count($r['kept']).' later edits kept');

            return $r;
        });
    }

    private function dependencies($model): ?string
    {
        return match (true) {
            $model instanceof Character => $model->looks()->where('is_default', true)->exists() || $model->looks()->where('status', 'approved')->exists() ? 'has approved or default looks'
                : (\App\Models\Asset::where('project_id', $model->project_id)->where('folder_id', $model->folder_id)->whereNotNull('folder_id')->exists() ? 'has media' : null),
            $model instanceof Shot => $model->video_asset_id || $model->start_frame_asset_id || $model->end_frame_asset_id || $model->master_asset_id ? 'has media' : null,
            $model instanceof Environment => $model->master_asset_id || $model->views()->exists() ? 'has reference views' : null,
            $model instanceof AnalysisScene => Shot::where('analysis_scene_id', $model->id)->exists() || ProductionCue::where('analysis_scene_id', $model->id)->exists() ? 'has shots or cues' : null,
            default => null,
        };
    }
}
