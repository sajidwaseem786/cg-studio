<?php

namespace App\Services\Writing;

use App\Models\StoryboardPanel;
use Illuminate\Support\Str;

/**
 * V1.43 §06 — the ONE shared import contract (version config('v143.contract_version')).
 * A single definition generates: the field definitions sent in the compiled prompt (instructions()), the strict
 * JSON schema for the integrated assistant (jsonSchema()), the backend validation (validate()) and test fixtures
 * (fixture()). The deterministic screenplay recognizer produces the same document shape (fromRecognized()).
 *
 * Associations use document-local references ("c1", "s2"…); they are resolved to internal records server-side.
 * Response-supplied ids, ownership, approval, status, prices or billing flags are rejected before anything is written.
 * Every extracted value keeps its evidence (scene + quote); quotes are checked against the original text and a value
 * labelled as a fact without verifiable evidence is kept as a suggestion. Nothing is truncated silently: over-long
 * values and over-large groups are errors.
 */
class ImportContract
{
    public const MODES = ['create', 'analyse'];

    public const ORIGINS = ['extracted', 'suggested'];

    public const DIALOGUE_MODES = ['on_screen', 'voice_over', 'off_screen'];

    /** Keys that must never come from a response (anywhere in the document). */
    public const UNSAFE = ['id', 'uuid', 'owner', 'owner_id', 'user', 'user_id', 'project_id', 'team', 'approved', 'approved_at', 'approved_by',
        'approval', 'approval_status', 'status', 'released', 'release', 'billing', 'billable', 'coins', 'cost', 'price', 'charge', 'charged',
        'paid', 'permission', 'permissions', 'access', 'admin', 'is_admin', 'database_id', 'db_id', 'record_id', 'asset_id', 'url', 'storage_url'];

    /** Fields shared by entity groups. */
    /** Item ids only link items inside one document: any short safe id (V1.43 live test, 23 Dec 2026: descriptive ids such as char_maya are valid). */
    /** Reserved target for project-level missing facts, conflicts and suggestions (V1.43 live test, 23 Dec 2026). */
    public const PROJECT_TARGET = 'project';

    public const REF_PATTERN = '/^[A-Za-z][A-Za-z0-9_-]{0,39}$/';

    private const ENTITY = ['ref' => ['ref', true], 'origin' => ['enum', true, self::ORIGINS], 'evidence' => ['evidence', false]];

    public static function version(): string
    {
        return (string) config('v143.contract_version', 'cg-import/1.0');
    }

    /**
     * group => [description, fields, entity?]. Field spec: [type, required, extra] where type is
     * string (extra = max length) | enum (extra = values) | ref (extra = group) | refs (extra = group) | number (extra = [min,max]) | bool.
     */
    public static function groups(): array
    {
        $f = array_keys(StoryboardPanel::FRAMINGS);
        $a = array_keys(StoryboardPanel::ANGLES);
        $m = array_keys(StoryboardPanel::MOVEMENTS);

        return [
            'characters' => ['Each recurring character once.', [
                'name' => ['string', true, 100], 'role' => ['string', false, 100], 'age_range' => ['string', false, 40],
                'description' => ['string', false, 500], 'appearance' => ['string', false, 1000], 'voice_suggestion' => ['string', false, 200],
            ], true],
            'looks' => ['Distinct appearances of a character (wardrobe / hair / condition) and the scenes they apply to.', [
                'character' => ['ref', true, 'characters'], 'name' => ['string', true, 100], 'wardrobe' => ['string', false, 500],
                'hair' => ['string', false, 255], 'makeup' => ['string', false, 255], 'conditions' => ['string', false, 255], 'scenes' => ['refs', false, 'scenes'],
            ], true],
            'environments' => ['Reusable locations.', [
                'name' => ['string', true, 150], 'setting' => ['enum', false, ['INT', 'EXT', 'INT/EXT']], 'description' => ['string', false, 1000], 'era' => ['string', false, 100],
            ], true],
            'props' => ['Objects that matter to the action.', [
                'name' => ['string', true, 100], 'description' => ['string', false, 500], 'held_by' => ['ref', false, 'characters'], 'scenes' => ['refs', false, 'scenes'],
            ], true],
            'scenes' => ['Scenes in screenplay order.', [
                'number' => ['string', true, 10], 'heading' => ['string', false, 255], 'environment' => ['ref', false, 'environments'],
                'time_of_day' => ['string', false, 40], 'weather' => ['string', false, 60], 'summary' => ['string', false, 1000],
                'characters' => ['refs', false, 'characters'], 'props' => ['refs', false, 'props'],
            ], true],
            'shots' => ['Shots. supplied=true only when the screenplay states the shot; proposed coverage is supplied=false with origin "suggested".', [
                'scene' => ['ref', true, 'scenes'], 'number' => ['string', true, 10], 'supplied' => ['bool', true],
                'duration_seconds' => ['number', false, [0.5, 600]], 'framing' => ['enum', false, $f], 'angle' => ['enum', false, $a], 'movement' => ['enum', false, $m],
                'lighting' => ['string', false, 200], 'emotion' => ['string', false, 100], 'description' => ['string', false, 500],
                'start_frame' => ['string', false, 500], 'end_frame' => ['string', false, 500],
            ], true],
            'dialogue' => ['Every speech, word for word, in its original language.', [
                'scene' => ['ref', true, 'scenes'], 'shot' => ['ref', false, 'shots'], 'character' => ['ref', true, 'characters'],
                'text' => ['string', true, 5000], 'parenthetical' => ['string', false, 255], 'mode' => ['enum', true, self::DIALOGUE_MODES],
                'language' => ['string', false, 40], 'delivery' => ['string', false, 100], 'intensity' => ['number', false, [1, 5]],
            ], true],
            'sound' => ['Sound effects and ambience cues.', [
                'scene' => ['ref', true, 'scenes'], 'cue' => ['string', true, 500], 'kind' => ['enum', false, ['sfx', 'ambience', 'foley']],
            ], true],
            'music' => ['Music direction.', ['scene' => ['ref', false, 'scenes'], 'direction' => ['string', true, 500]], true],
            'blocking' => ['Character movement and optional 3D rehearsal guidance.', [
                'scene' => ['ref', true, 'scenes'], 'character' => ['ref', false, 'characters'], 'note' => ['string', true, 500], 'rehearsal' => ['string', false, 500],
            ], true],
            'continuity' => ['Continuity points to keep consistent.', [
                'subject' => ['string', true, 200], 'note' => ['string', true, 500], 'scenes' => ['refs', false, 'scenes'],
            ], true],
            'suggestions' => ['Proposals the director may accept; never facts.', [
                'target' => ['ref', true, '*'], 'field' => ['string', true, 60], 'value' => ['string', true, 1000], 'reason' => ['string', false, 500],
            ], false],
            'missing' => ['Information the source does not give.', [
                'target' => ['ref', false, '*'], 'field' => ['string', true, 60], 'note' => ['string', false, 500],
            ], false],
            'conflicts' => ['Contradictions or incompatible settings needing a decision.', [
                'target' => ['ref', false, '*'], 'field' => ['string', false, 60], 'note' => ['string', true, 500],
            ], false],
            'unmapped' => ['Source text that could not be placed.', ['text' => ['string', true, 2000], 'scene' => ['ref', false, 'scenes']], false],
        ];
    }

    /** Top-level scalar keys. */
    public static function scalars(): array
    {
        return ['logline' => 500, 'synopsis' => 10000, 'story' => 100000, 'screenplay' => 2000000];
    }

    public static function projectFields(): array
    {
        return ['title' => 150, 'language' => 40, 'duration_minutes' => null, 'production_type' => 60];
    }

    // ------------------------------------------------------------------ generated instructions / schema / fixture

    /** Concrete field definitions for the compiled prompt (no placeholders). */
    public static function instructions(): string
    {
        $out = ['Return ONE JSON object only — no Markdown fences, no commentary. Schema version: "'.self::version().'".',
            'Top-level keys (all required; use null or [] when unknown): schemaVersion, mode ("create" or "analyse"), project {title, language, duration_minutes, production_type}, logline, synopsis, story, screenplay, '.implode(', ', array_keys(self::groups())).'.',
            'References: give every item in characters, looks, environments, props, scenes, shots, dialogue, sound, music, blocking and continuity a unique "ref" (a short lowercase prefix plus a number, e.g. c1, l1, e1, p1, s1, sh1, d1, sd1, m1, b1, n1). Link items only with these refs.',
            'origin: "extracted" only when the value is stated in the screenplay, with evidence; otherwise "suggested". evidence: a list of {scene: scene ref, quote: text copied word for word from the screenplay}.',
            'Do NOT include ids, database ids, owners, users, approval, status, release, prices, coins, billing, permissions or links. Leave unknown values null and list them under "missing". Never invent facts.',
            'Keep dialogue word for word in its original language. Camera, lighting and performance belong in shots, never in dialogue text.',
            'Groups and fields:'];
        foreach (self::groups() as $g => [$desc, $fields, $entity]) {
            $parts = [];
            foreach (($entity ? ['ref' => ['ref', true]] : []) + $fields as $name => $spec) {
                $parts[] = $name.' ('.self::describe($spec).')';
            }
            if ($entity) {
                $parts[] = 'origin (extracted|suggested, required)';
                $parts[] = 'evidence (list of {scene, quote})';
            }
            $out[] = "- {$g}: {$desc} Fields: ".implode('; ', $parts).'.';
        }

        return implode("\n", $out);
    }

    private static function describe(array $spec): string
    {
        [$type, $req] = $spec;
        $extra = $spec[2] ?? null;
        $t = match ($type) {
            'string' => "text, max {$extra} characters",
            'enum' => 'one of '.implode('|', $extra),
            'ref' => $extra === '*' ? 'ref of any item, or "project" for a project-level field' : 'ref to '.$extra,
            'refs' => 'list of refs to '.$extra,
            'number' => 'number '.$extra[0].'–'.$extra[1],
            'bool' => 'true or false',
            default => $type,
        };

        return $t.($req ? ', required' : '');
    }

    /** Strict JSON schema (all properties required, optional ones nullable, no additional properties). */
    public static function jsonSchema(): array
    {
        $nullable = fn (array $s, bool $req) => $req ? $s : ['anyOf' => [$s, ['type' => 'null']]];
        $evidence = ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => false, 'required' => ['scene', 'quote'],
            'properties' => ['scene' => ['anyOf' => [['type' => 'string'], ['type' => 'null']]], 'quote' => ['type' => 'string']]]];
        $props = ['schemaVersion' => ['type' => 'string', 'enum' => [self::version()]], 'mode' => ['type' => 'string', 'enum' => self::MODES],
            'project' => ['type' => 'object', 'additionalProperties' => false, 'required' => array_keys(self::projectFields()), 'properties' => [
                'title' => ['anyOf' => [['type' => 'string'], ['type' => 'null']]], 'language' => ['anyOf' => [['type' => 'string'], ['type' => 'null']]],
                'duration_minutes' => ['anyOf' => [['type' => 'number'], ['type' => 'null']]], 'production_type' => ['anyOf' => [['type' => 'string'], ['type' => 'null']]],
            ]]];
        foreach (self::scalars() as $k => $max) {
            $props[$k] = ['anyOf' => [['type' => 'string'], ['type' => 'null']]];
        }
        foreach (self::groups() as $g => [, $fields, $entity]) {
            $item = [];
            if ($entity) {
                $item['ref'] = ['type' => 'string', 'description' => 'Short id, unique in this response, used by other items to refer to this one (e.g. c1, s2). Letters, digits, _ or -, at most 40.'];
                $item['origin'] = ['type' => 'string', 'enum' => self::ORIGINS];
                $item['evidence'] = $evidence;
            }
            foreach ($fields as $name => $spec) {
                $s = match ($spec[0]) {
                    'enum' => ['type' => 'string', 'enum' => $spec[2]],
                    'refs' => ['type' => 'array', 'items' => ['type' => 'string']],
                    'number' => ['type' => 'number'],
                    'bool' => ['type' => 'boolean'],
                    'ref' => ['type' => 'string', 'description' => ($spec[2] ?? null) === '*'
                        ? 'The ref of the item this is about, or "project" for a project-level field.' : 'The ref of an item in '.($spec[2] ?? 'this response').'.'],
                    default => ['type' => 'string'],
                };
                $item[$name] = $nullable($s, $spec[1]);
            }
            $props[$g] = ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => false, 'required' => array_keys($item), 'properties' => $item]];
        }

        return ['type' => 'object', 'additionalProperties' => false, 'required' => array_keys($props), 'properties' => $props];
    }

    /** A minimal valid document generated from the definition (test fixture and example). */
    public static function fixture(string $mode = 'analyse', string $source = "INT. KITCHEN - NIGHT\n\nMAYA\nHello."): array
    {
        $doc = self::empty($mode);
        $doc['characters'][] = ['ref' => 'c1', 'origin' => 'extracted', 'evidence' => [['scene' => 's1', 'quote' => 'MAYA']], 'name' => 'MAYA',
            'role' => null, 'age_range' => null, 'description' => null, 'appearance' => null, 'voice_suggestion' => null];
        $doc['environments'][] = ['ref' => 'e1', 'origin' => 'extracted', 'evidence' => [['scene' => 's1', 'quote' => 'INT. KITCHEN - NIGHT']], 'name' => 'KITCHEN',
            'setting' => 'INT', 'description' => null, 'era' => null];
        $doc['scenes'][] = ['ref' => 's1', 'origin' => 'extracted', 'evidence' => [['scene' => 's1', 'quote' => 'INT. KITCHEN - NIGHT']], 'number' => '1',
            'heading' => 'INT. KITCHEN - NIGHT', 'environment' => 'e1', 'time_of_day' => 'NIGHT', 'weather' => null, 'summary' => null, 'characters' => ['c1'], 'props' => []];
        $doc['dialogue'][] = ['ref' => 'd1', 'origin' => 'extracted', 'evidence' => [['scene' => 's1', 'quote' => 'Hello.']], 'scene' => 's1', 'shot' => null,
            'character' => 'c1', 'text' => 'Hello.', 'parenthetical' => null, 'mode' => 'on_screen', 'language' => null, 'delivery' => null, 'intensity' => null];
        $doc['missing'][] = ['target' => 's1', 'field' => 'camera', 'note' => 'No camera direction given.'];
        if ($mode === 'create') {
            $doc['screenplay'] = $source;
        }

        return $doc;
    }

    public static function empty(string $mode = 'analyse'): array
    {
        $doc = ['schemaVersion' => self::version(), 'mode' => $mode, 'project' => ['title' => null, 'language' => null, 'duration_minutes' => null, 'production_type' => null]];
        foreach (self::scalars() as $k => $max) {
            $doc[$k] = null;
        }
        foreach (array_keys(self::groups()) as $g) {
            $doc[$g] = [];
        }

        return $doc;
    }

    // ------------------------------------------------------------------ parsing a pasted / uploaded response

    /**
     * Decodes a response. Returns ['json' => array] for a contract document, ['screenplay' => text] when the response is
     * a screenplay rather than JSON, or ['error' => message] for malformed / truncated JSON. Original text is never altered.
     */
    public static function decode(string $raw): array
    {
        $t = trim(str_replace("\u{FEFF}", '', $raw));
        if ($t === '') {
            return ['error' => 'The response is empty. Paste the complete response or upload the file.'];
        }
        if (strlen($t) > (int) config('v143.limits.response_bytes', 4000000)) {
            return ['error' => 'The response is larger than '.round(config('v143.limits.response_bytes') / 1e6, 1).' MB. Split the screenplay and import it in parts.'];
        }
        if (preg_match('/```(?:json)?\s*(\{.*)```/s', $t, $m)) {
            $t = trim($m[1]);
        }
        $start = strpos($t, '{');
        if ($start === false || ($start !== 0 && ! str_contains($t, '"schemaVersion"'))) {
            return ['screenplay' => $raw];
        }
        $json = substr($t, $start);
        $data = json_decode($json, true, 64);
        if (! is_array($data)) {
            $open = substr_count($json, '{') - substr_count($json, '}');

            return ['error' => $open > 0
                ? 'The response is incomplete — it stops before the end of the JSON ('.$open.' unclosed object(s)). Ask ChatGPT to continue, then paste the complete response. Nothing was imported.'
                : 'The response is not valid JSON ('.json_last_error_msg().'). Paste it again without edits. Nothing was imported.'];
        }

        return ['json' => $data];
    }

    // ------------------------------------------------------------------ validation

    /**
     * @return array{ok:bool, errors:array<int,string>, warnings:array<int,string>, document:array, stats:array}
     */
    public static function validate(array $doc, ?string $source = null, ?string $expectMode = null): array
    {
        $errors = [];
        $warnings = [];
        self::scanUnsafe($doc, '', $errors);

        if (($doc['schemaVersion'] ?? null) !== self::version()) {
            $errors[] = 'schemaVersion must be "'.self::version().'" (got '.json_encode($doc['schemaVersion'] ?? null).').';
        }
        $mode = $doc['mode'] ?? null;
        if (! in_array($mode, self::MODES, true)) {
            $errors[] = 'mode must be "create" or "analyse".';
            $mode = $expectMode ?? 'analyse';
        } elseif ($expectMode && $mode !== $expectMode) {
            $warnings[] = "The response says mode “{$mode}”; the composer was in “{$expectMode}”. The response mode is used.";
        }
        $known = array_merge(['schemaVersion', 'mode', 'project'], array_keys(self::scalars()), array_keys(self::groups()));
        foreach (array_diff(array_keys($doc), $known) as $extra) {
            $errors[] = "Unknown top-level field “{$extra}”.";
        }
        foreach (array_keys(self::groups()) as $g) {
            if (! array_key_exists($g, $doc)) {
                $errors[] = "Incomplete response: the “{$g}” group is missing (use [] when empty).";
            }
        }

        $out = self::empty($mode);
        $project = is_array($doc['project'] ?? null) ? $doc['project'] : [];
        foreach (self::projectFields() as $k => $max) {
            $v = $project[$k] ?? null;
            if ($k === 'duration_minutes') {
                $out['project'][$k] = is_numeric($v) && $v > 0 && $v <= 600 ? (float) $v : null;
            } else {
                $out['project'][$k] = self::str($v, $max, "project.{$k}", $errors);
            }
        }
        foreach (self::scalars() as $k => $max) {
            $out[$k] = self::str($doc[$k] ?? null, $max, $k, $errors);
        }

        // Pass 1: shape, types, limits, duplicate refs.
        $refs = [];
        foreach (self::groups() as $g => [, $fields, $entity]) {
            $items = $doc[$g] ?? [];
            if (! is_array($items) || ($items && ! array_is_list($items))) {
                $errors[] = "“{$g}” must be a list.";

                continue;
            }
            $limit = (int) config("v143.limits.{$g}", 1000);
            if (count($items) > $limit) {
                $errors[] = "“{$g}” has ".count($items)." items; the limit is {$limit}. Split the import — nothing was truncated.";

                continue;
            }
            foreach ($items as $i => $item) {
                $path = "{$g}[{$i}]";
                if (! is_array($item) || array_is_list($item) && $item) {
                    $errors[] = "{$path} must be an object.";

                    continue;
                }
                $allowed = array_merge(array_keys($fields), $entity ? ['ref', 'origin', 'evidence'] : []);
                foreach (array_diff(array_keys($item), $allowed) as $extra) {
                    $errors[] = "{$path}: unknown field “{$extra}”.";
                }
                $clean = [];
                if ($entity) {
                    $ref = is_string($item['ref'] ?? null) ? trim($item['ref']) : '';
                    if (! preg_match(self::REF_PATTERN, $ref)) {
                        $errors[] = "{$path}: ref is missing or invalid (a short id such as c1 or scene_02: letters, digits, _ or -, at most 40).";
                    } elseif (isset($refs[$ref])) {
                        $errors[] = "Duplicate ref “{$ref}” ({$refs[$ref]} and {$g}).";
                    } else {
                        $refs[$ref] = $g;
                    }
                    $clean['ref'] = $ref;
                    $clean['origin'] = in_array($item['origin'] ?? null, self::ORIGINS, true) ? $item['origin'] : 'suggested';
                    if (! in_array($item['origin'] ?? null, self::ORIGINS, true)) {
                        $warnings[] = "{$path}: origin missing — treated as a suggestion.";
                    }
                    $clean['evidence'] = [];
                    foreach ((array) ($item['evidence'] ?? []) as $ev) {
                        if (is_array($ev) && is_string($ev['quote'] ?? null) && trim($ev['quote']) !== '') {
                            $clean['evidence'][] = ['scene' => is_string($ev['scene'] ?? null) ? $ev['scene'] : null, 'quote' => Str::limit(trim($ev['quote']), 2000, '')];
                        }
                    }
                }
                foreach ($fields as $name => $spec) {
                    $clean[$name] = self::field($item[$name] ?? null, $spec, "{$path}.{$name}", $errors);
                }
                $out[$g][] = $clean;
            }
        }

        // Pass 2: references resolve to the right group.
        foreach (self::groups() as $g => [, $fields]) {
            foreach ($out[$g] as $i => $item) {
                foreach ($fields as $name => $spec) {
                    if (! in_array($spec[0], ['ref', 'refs'], true)) {
                        continue;
                    }
                    foreach ((array) ($spec[0] === 'ref' ? array_filter([$item[$name]]) : $item[$name]) as $r) {
                        if ($r === self::PROJECT_TARGET && ($spec[2] ?? null) === '*') {
                            continue;   // a note or suggestion about the project itself
                        }
                        if (! isset($refs[$r])) {
                            $errors[] = "{$g}[{$i}].{$name}: “{$r}” does not refer to any item (dangling reference).";
                        } elseif ($spec[2] !== '*' && $refs[$r] !== $spec[2]) {
                            $errors[] = "{$g}[{$i}].{$name}: “{$r}” is a {$refs[$r]} item, expected {$spec[2]}.";
                        }
                    }
                }
                foreach ($item['evidence'] ?? [] as $ev) {
                    if ($ev['scene'] !== null && ($refs[$ev['scene']] ?? null) !== 'scenes') {
                        $errors[] = "{$g}[{$i}].evidence: scene “{$ev['scene']}” is not a scene ref.";
                    }
                }
            }
        }

        // Pass 3: evidence spans against the original; facts without evidence stay suggestions.
        $original = $mode === 'create' ? (string) ($out['screenplay'] ?? '') : (string) $source;
        $norm = self::normalizeText($original);
        foreach (self::groups() as $g => [, , $entity]) {
            if (! $entity) {
                continue;
            }
            foreach ($out[$g] as $i => &$item) {
                $valid = false;
                foreach ($item['evidence'] as &$ev) {
                    $pos = $norm === '' ? false : mb_stripos($norm, self::normalizeText($ev['quote']));
                    $ev['span'] = $pos === false ? null : [$pos, $pos + mb_strlen(self::normalizeText($ev['quote']))];
                    $valid = $valid || $pos !== false;
                }
                unset($ev);
                if ($g === 'dialogue' && $mode === 'analyse' && $norm !== '' && mb_strpos($norm, self::normalizeText((string) $item['text'])) === false) {
                    if ($item['origin'] === 'extracted') {
                        $warnings[] = "Dialogue {$item['ref']} is not word for word in the screenplay — kept as a suggestion for review.";
                    }
                    $item['origin'] = 'suggested';
                } elseif ($item['origin'] === 'extracted' && ! $valid && $mode === 'analyse') {
                    $item['origin'] = 'suggested';
                    $warnings[] = "{$g} {$item['ref']} was labelled as extracted but its evidence is not in the screenplay — kept as a suggestion.";
                }
                if ($mode === 'create') {
                    $item['origin'] = 'suggested';   // invented creative material is always a draft suggestion
                }
                if ($g === 'shots' && $item['supplied'] && $item['origin'] !== 'extracted') {
                    $item['supplied'] = false;
                }
            }
            unset($item);
        }

        // Pass 4: inherited production limits become conflicts for review (never silently fixed).
        $maxClip = (int) config('v143.limits.max_clip_seconds', 30);
        foreach ($out['shots'] as $s) {
            if ($s['duration_seconds'] !== null && $s['duration_seconds'] > $maxClip) {
                $out['conflicts'][] = ['target' => $s['ref'], 'field' => 'duration_seconds', 'note' => "Shot {$s['number']} is {$s['duration_seconds']} s; generated clips are limited to {$maxClip} s. Split it or shorten it."];
            }
        }
        $speakers = [];
        foreach ($out['dialogue'] as $d) {
            if ($d['shot']) {
                $speakers[$d['shot']][$d['character']] = true;
            }
        }
        foreach ($speakers as $shot => $who) {
            if (count($who) > (int) config('v143.limits.max_speakers', 5)) {
                $out['conflicts'][] = ['target' => $shot, 'field' => 'dialogue', 'note' => count($who).' speakers in one shot; targeted lip-sync supports up to '.config('v143.limits.max_speakers', 5).'. Split the shot or choose the speakers.'];
            }
        }

        // Coverage: an analysis that covers fewer scenes than the screenplay has is incomplete.
        if ($mode === 'analyse' && $source !== null && trim($source) !== '' && ! $errors) {
            $expected = self::countScenes($source);
            if ($expected > 0 && count($out['scenes']) < $expected) {
                $errors[] = 'Incomplete coverage: the response has '.count($out['scenes'])." of {$expected} scenes. Ask for the remaining scenes (or split the screenplay) — nothing was imported.";
            }
        }

        return ['ok' => ! $errors, 'errors' => array_values(array_unique($errors)), 'warnings' => array_values(array_unique($warnings)),
            'document' => $out, 'stats' => collect(array_keys(self::groups()))->mapWithKeys(fn ($g) => [$g => count($out[$g])])->all()];
    }

    public static function countScenes(string $text): int
    {
        $n = 0;
        foreach (preg_split('/\R/', $text) as $l) {
            if (\App\Services\Screenplay\ScreenplayParser::isHeading($l) && ! str_starts_with(trim($l), '.') || preg_match('/^\s*(#{1,2}\s*SCENE\b|\[SCENE\b)/i', $l)) {
                $n++;
            }
        }

        return $n;
    }

    public static function normalizeText(string $t): string
    {
        return trim(preg_replace('/\s+/u', ' ', str_replace(['’', '‘', '“', '”'], ["'", "'", '"', '"'], $t)));
    }

    private static function scanUnsafe(array $data, string $path, array &$errors): void
    {
        foreach ($data as $k => $v) {
            if (is_string($k) && (in_array(strtolower($k), self::UNSAFE, true) || preg_match('/_id$/i', $k))) {
                $errors[] = 'Unsafe field “'.ltrim("{$path}.{$k}", '.').'” — ids, ownership, approval, status, prices and billing are never accepted from a response.';
            }
            if (is_array($v)) {
                self::scanUnsafe($v, is_int($k) ? "{$path}[{$k}]" : "{$path}.{$k}", $errors);
            }
        }
    }

    private static function str(mixed $v, ?int $max, string $path, array &$errors): ?string
    {
        if ($v === null) {
            return null;
        }
        if (is_int($v) || is_float($v)) {
            $v = (string) $v;
        }
        if (! is_string($v)) {
            $errors[] = "{$path} must be text.";

            return null;
        }
        $v = trim($v);
        if ($max !== null && mb_strlen($v) > $max) {
            $errors[] = "{$path} is ".mb_strlen($v)." characters; the limit is {$max}. Nothing was truncated — shorten it and import again.";
        }

        return $v === '' ? null : $v;
    }

    private static function field(mixed $v, array $spec, string $path, array &$errors): mixed
    {
        [$type, $req] = $spec;
        $extra = $spec[2] ?? null;
        $blank = $v === null || $v === '' || $v === [];
        if ($blank) {
            if ($req && $type !== 'refs') {
                $errors[] = "{$path} is required.";
            }

            return $type === 'refs' ? [] : null;
        }

        return match ($type) {
            'string' => self::str($v, $extra, $path, $errors),
            'enum' => in_array($v, $extra, true) ? $v : (function () use ($v, $extra, $path, &$errors) {
                $errors[] = "{$path}: “".(is_scalar($v) ? $v : json_encode($v))."” is not one of ".implode(', ', $extra).'.';

                return null;
            })(),
            'ref' => is_string($v) ? trim($v) : (function () use ($path, &$errors) {
                $errors[] = "{$path} must be a ref.";

                return null;
            })(),
            'refs' => is_array($v) && array_is_list($v) && collect($v)->every(fn ($r) => is_string($r))
                ? array_values(array_unique(array_map('trim', $v))) : (function () use ($path, &$errors) {
                    $errors[] = "{$path} must be a list of refs.";

                    return [];
                })(),
            'number' => is_numeric($v) && $v >= $extra[0] && $v <= $extra[1] ? $v + 0 : (function () use ($v, $extra, $path, &$errors) {
                $errors[] = "{$path} must be a number from {$extra[0]} to {$extra[1]}.";

                return null;
            })(),
            'bool' => is_bool($v) ? $v : (function () use ($path, &$errors) {
                $errors[] = "{$path} must be true or false.";

                return null;
            })(),
            default => null,
        };
    }

    // ------------------------------------------------------------------ deterministic extraction (free)

    /** Builds a contract document from the free screenplay recognizer (extraction only; no AI inference). */
    public static function fromRecognized(array $p, string $text): array
    {
        $doc = self::empty('analyse');
        $doc['project']['title'] = $p['title'] ?? null;
        $doc['synopsis'] = isset($p['synopsis']) && $p['synopsis'] !== '' ? Str::limit($p['synopsis'], 10000, '') : null;
        $quote = function (string $needle) use ($text): ?string {
            $pos = mb_stripos($text, $needle);

            return $pos === false ? null : mb_substr($text, $pos, mb_strlen($needle));
        };
        $ev = function (?string $scene, ?string $q) {
            return $q ? [['scene' => $scene, 'quote' => $q]] : [];
        };
        $cRef = [];
        $i = 0;
        foreach ($p['characters'] as $name => $c) {
            $cRef[$name] = 'c'.(++$i);
        }
        $eRef = [];
        $i = 0;
        foreach ($p['locations'] as $name => $l) {
            if ($name !== 'UNKNOWN') {
                $eRef[$name] = 'e'.(++$i);
            }
        }
        $pRef = [];
        $i = 0;
        foreach ($p['props'] as $pr) {
            $pRef[$pr['name']] = 'p'.(++$i);
        }
        $sRef = [];
        foreach ($p['scenes'] as $k => $s) {
            $sRef[(string) $s['number']] ??= 's'.($k + 1);
        }
        $first = fn (array $nums) => $nums ? ($sRef[(string) $nums[0]] ?? null) : null;

        foreach ($p['characters'] as $name => $c) {
            $doc['characters'][] = ['ref' => $cRef[$name], 'origin' => 'extracted', 'evidence' => $ev($first($c['scenes'] ?? []), $quote($name)),
                'name' => Str::limit($name, 100, ''), 'role' => null, 'age_range' => null,
                'description' => $c['description'] ? Str::limit($c['description'], 500, '') : null, 'appearance' => null, 'voice_suggestion' => null];
        }
        foreach ($p['locations'] as $name => $l) {
            if (! isset($eRef[$name])) {
                continue;
            }
            $firstScene = collect($p['scenes'])->first(fn ($s) => $s['location'] === $name);
            $doc['environments'][] = ['ref' => $eRef[$name], 'origin' => 'extracted', 'evidence' => $ev($first($l['scenes']), $quote($firstScene['heading'] ?? $name) ?? $quote($name)),
                'name' => Str::limit($name, 150, ''), 'setting' => in_array($l['setting'], ['INT', 'EXT', 'INT/EXT'], true) ? $l['setting'] : null,
                'description' => isset($l['environment']) && $l['environment'] ? Str::limit($l['environment'], 1000, '') : null, 'era' => null];
        }
        foreach ($p['props'] as $pr) {
            $doc['props'][] = ['ref' => $pRef[$pr['name']], 'origin' => 'extracted', 'evidence' => $ev($first($pr['scenes']), $quote($pr['name'])),
                'name' => Str::limit($pr['name'], 100, ''), 'description' => null, 'held_by' => null,
                'scenes' => array_values(array_filter(array_map(fn ($n) => $sRef[(string) $n] ?? null, array_unique($pr['scenes']))))];
        }
        $d = $sh = $sd = $m = $b = $n = 0;
        foreach ($p['scenes'] as $k => $s) {
            $ref = 's'.($k + 1);
            $doc['scenes'][] = ['ref' => $ref, 'origin' => 'extracted', 'evidence' => $ev($ref, $quote($s['heading']) ?? null),
                'number' => Str::limit((string) $s['number'], 10, ''), 'heading' => Str::limit((string) $s['heading'], 255, ''),
                'environment' => $s['location'] ? ($eRef[$s['location']] ?? null) : null, 'time_of_day' => $s['time_of_day'] ? Str::limit($s['time_of_day'], 40, '') : null,
                'weather' => null, 'summary' => ($s['summary'] ?? $s['description'] ?? null) ? Str::limit($s['summary'] ?? $s['description'], 1000, '') : null,
                'characters' => array_values(array_filter(array_map(fn ($c) => $cRef[$c] ?? null, $s['characters']))),
                'props' => array_values(array_filter(array_map(fn ($x) => $pRef[$x] ?? null, $s['props'] ?? [])))];
            foreach ($s['camera'] ?? [] as $cam) {
                $doc['shots'][] = ['ref' => 'sh'.(++$sh), 'origin' => 'extracted', 'evidence' => $ev($ref, $quote($cam)), 'scene' => $ref,
                    'number' => (string) (count(array_filter($doc['shots'], fn ($x) => $x['scene'] === $ref)) + 1), 'supplied' => true,
                    'duration_seconds' => null, 'framing' => self::framingFrom($cam), 'angle' => self::angleFrom($cam), 'movement' => self::movementFrom($cam),
                    'lighting' => null, 'emotion' => null, 'description' => Str::limit($cam, 500, ''), 'start_frame' => null, 'end_frame' => null];
            }
            if (! ($s['camera'] ?? [])) {
                $doc['missing'][] = ['target' => $ref, 'field' => 'camera', 'note' => 'Scene '.$s['number'].': the screenplay gives no camera direction.'];
            }
            if (! $s['location']) {
                $doc['missing'][] = ['target' => $ref, 'field' => 'location', 'note' => 'Scene '.$s['number'].': no location given.'];
            }
            if (! $s['time_of_day']) {
                $doc['missing'][] = ['target' => $ref, 'field' => 'time_of_day', 'note' => 'Scene '.$s['number'].': no time of day given.'];
            }
            foreach ($s['dialogue'] ?? [] as $line) {
                if (! isset($cRef[$line['speaker']])) {
                    continue;
                }
                $doc['dialogue'][] = ['ref' => 'd'.(++$d), 'origin' => 'extracted', 'evidence' => $ev($ref, $quote($line['text'])), 'scene' => $ref, 'shot' => null,
                    'character' => $cRef[$line['speaker']], 'text' => Str::limit($line['text'], 5000, ''),
                    'parenthetical' => $line['parenthetical'] ? Str::limit($line['parenthetical'], 255, '') : null,
                    'mode' => $line['mode'] ?? 'on_screen', 'language' => null, 'delivery' => null, 'intensity' => null];
            }
            foreach ($s['sound'] ?? [] as $cue) {
                $isMusic = (bool) preg_match('/^\s*MUSIC\b|\bmusic\b/i', $cue);
                if ($isMusic) {
                    $doc['music'][] = ['ref' => 'm'.(++$m), 'origin' => 'extracted', 'evidence' => $ev($ref, $quote($cue)), 'scene' => $ref, 'direction' => Str::limit($cue, 500, '')];
                } else {
                    $doc['sound'][] = ['ref' => 'sd'.(++$sd), 'origin' => 'extracted', 'evidence' => $ev($ref, $quote($cue)), 'scene' => $ref, 'cue' => Str::limit($cue, 500, ''), 'kind' => 'sfx'];
                }
            }
            foreach ($s['movements'] ?? [] as $mv) {
                $who = collect($s['characters'])->first(fn ($c) => stripos($mv, $c) !== false);
                $doc['blocking'][] = ['ref' => 'b'.(++$b), 'origin' => 'extracted', 'evidence' => $ev($ref, $quote(preg_replace('/^[^:]+:\s*/', '', $mv))), 'scene' => $ref,
                    'character' => $who ? ($cRef[$who] ?? null) : null, 'note' => Str::limit($mv, 500, ''), 'rehearsal' => null];
            }
        }
        foreach ($p['notes'] ?? [] as $note) {
            $doc['continuity'][] = ['ref' => 'n'.(++$n), 'origin' => 'suggested', 'evidence' => [], 'subject' => Str::limit((string) ($note['subject'] ?? $note['category']), 200, ''),
                'note' => Str::limit($note['note'], 500, ''), 'scenes' => []];
        }
        foreach ($p['unrecognized'] ?? [] as $u) {
            $doc['unmapped'][] = ['text' => Str::limit($u['text'], 2000, ''), 'scene' => null];
        }

        return $doc;
    }

    public static function framingFrom(string $t): ?string
    {
        return match (true) {
            (bool) preg_match('/extreme close|\bECU\b/i', $t) => 'ecu',
            (bool) preg_match('/medium close|\bMCU\b/i', $t) => 'mcu',
            (bool) preg_match('/close[- ]?up|close on|\bCU\b/i', $t) => 'cu',
            (bool) preg_match('/extreme wide|establishing|\bEWS\b|aerial/i', $t) => 'ews',
            (bool) preg_match('/\bwide\b|\bWS\b|long shot/i', $t) => 'ws',
            (bool) preg_match('/over the shoulder|\bOTS\b/i', $t) => 'ots',
            (bool) preg_match('/\bPOV\b|point of view/i', $t) => 'pov',
            (bool) preg_match('/two[- ]shot/i', $t) => 'two',
            (bool) preg_match('/\binsert\b/i', $t) => 'insert',
            (bool) preg_match('/\bmedium\b|\bMS\b/i', $t) => 'ms',
            default => null,
        };
    }

    public static function angleFrom(string $t): ?string
    {
        return match (true) {
            (bool) preg_match('/overhead|bird/i', $t) => 'overhead',
            (bool) preg_match('/low angle/i', $t) => 'low',
            (bool) preg_match('/high angle/i', $t) => 'high',
            (bool) preg_match('/dutch/i', $t) => 'dutch',
            default => null,
        };
    }

    public static function movementFrom(string $t): ?string
    {
        return match (true) {
            (bool) preg_match('/dolly[- ]?in|push[- ]?in/i', $t) => 'dolly_in',
            (bool) preg_match('/dolly[- ]?out|pull[- ]?back/i', $t) => 'dolly_out',
            (bool) preg_match('/tracking|follows/i', $t) => 'tracking',
            (bool) preg_match('/handheld/i', $t) => 'handheld',
            (bool) preg_match('/crane/i', $t) => 'crane',
            (bool) preg_match('/\bzoom/i', $t) => 'zoom',
            (bool) preg_match('/\bpan/i', $t) => 'pan',
            (bool) preg_match('/\btilt/i', $t) => 'tilt',
            (bool) preg_match('/static|locked[- ]off/i', $t) => 'static',
            default => null,
        };
    }
}
