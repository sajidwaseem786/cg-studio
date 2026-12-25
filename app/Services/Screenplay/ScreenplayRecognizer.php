<?php

namespace App\Services\Screenplay;

use Illuminate\Support\Str;

/**
 * V1.41.2 AM-025: one deterministic (free, no AI) recognizer for four input formats.
 *  - standard : professional screenplay (INT./EXT. headings, cues, parentheticals) — delegated to ScreenplayParser
 *  - markdown : "## SCENE 01 — TITLE", "**Location:** …", "### MARIA", "*(Frightened)*", "**Camera:** …"
 *  - cssp     : CG Studio Structured Screenplay (proposed syntax, to confirm): "[SCENE 01] Title", "[LOCATION] …",
 *               "[CHARACTER] MARIA — description", "[DIALOGUE MARIA] (softly) Text", "[VO NARRATOR] …", "[CAMERA] …"
 *  - pasted   : loose text — "Scene 1: …" headings and "NAME: line" dialogue, falling back to the other formats
 * Every result has the same shape so one preview and one commit path serve all formats. Nothing is invented:
 * missing information is reported as a warning, never filled in.
 */
class ScreenplayRecognizer
{
    public const FORMATS = [
        'auto' => 'Detect automatically',
        'standard' => 'Standard screenplay (INT. / EXT.)',
        'markdown' => 'Structured Markdown',
        'cssp' => 'CG Studio Structured Screenplay (CSSP)',
        'pasted' => 'Pasted text',
    ];

    private const CAMERA_WORDS = '/^(CAMERA|ANGLE ON|CLOSE ON|CLOSE-UP|WIDE ON|PAN|TILT|DOLLY|TRACKING|CRANE|ZOOM|POV|INSERT|OVERHEAD|AERIAL)\b/i';

    private const SOUND_WORDS = '/^(SOUND|SFX|MUSIC|AUDIO)\b|\b(we hear|sound of|SFX:)/i';

    public static function detect(string $text): string
    {
        $lines = preg_split('/\R/', $text);
        $count = fn (string $re) => count(preg_grep($re, $lines));
        if ($count('/^\s*\[(SCENE|LOCATION|CHARACTER|DIALOGUE|VO|OS|ACTION|CAMERA|SOUND|PROP)\b[^\]]*\]/i') >= 2) {
            return 'cssp';
        }
        if ($count('/^\s*#{1,3}\s+\S/') >= 1 && ($count('/^\s*#{1,3}\s*SCENE\b/i') || $count('/^\s*\*\*[A-Za-z ]+:\*\*/'))) {
            return 'markdown';
        }
        foreach ($lines as $l) {
            if (ScreenplayParser::isHeading($l)) {
                return 'standard';
            }
        }

        return 'pasted';
    }

    /** @return array{format:string, detected:string, title:?string, scenes:array, characters:array, locations:array, props:array, notes:array, warnings:array, unrecognized:array, stats:array} */
    public function recognize(string $text, string $format = 'auto', array $settings = []): array
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $detected = self::detect($text);
        $use = $format === 'auto' ? $detected : $format;
        $result = match ($use) {
            'standard' => $this->standard($text, $settings),
            'markdown' => $this->structured($text, 'markdown'),
            'cssp' => $this->structured($text, 'cssp'),
            default => $this->pasted($text, $settings),
        };

        return $this->finish($result, $use, $detected);
    }

    // ---------------------------------------------------------------- standard

    private function standard(string $text, array $settings): array
    {
        $p = (new ScreenplayParser($settings))->parse($text);
        $scenes = [];
        foreach ($p['scenes'] as $i => $s) {
            $scenes[$i] = $s + ['title' => null, 'timestamp' => null, 'environment' => null, 'dialogue' => [], 'camera' => [], 'sound' => [], 'transitions' => [], 'movements' => []];
            $scenes[$i]['description'] = $s['summary'] ?? null;
        }
        // Enrich from the element stream: dialogue with parentheticals and V.O. / O.S., camera, sound, transitions.
        $idx = -1;
        $pending = null;
        foreach ($p['elements'] as $el) {
            if ($el['type'] === 'heading') {
                $idx++;

                continue;
            }
            if ($idx < 0 || ! isset($scenes[$idx])) {
                continue;
            }
            $s = &$scenes[$idx];
            match ($el['type']) {
                'character' => $pending = ['speaker' => $el['name'], 'parenthetical' => null, 'mode' => $this->mode($el['text'])],
                'parenthetical' => $pending ? $pending['parenthetical'] = trim($el['text'], '() ') : null,
                'dialogue' => $pending ? $s['dialogue'][] = $pending + ['text' => $el['text']] : null,
                'transition' => $s['transitions'][] = $el['text'],
                'action' => $this->classifyAction($s, $el['text']),
                default => null,
            };
            unset($s);
        }

        return ['title' => $p['title'], 'synopsis' => $p['synopsis'] ?? null, 'scenes' => array_values($scenes), 'characters' => $p['characters'], 'props' => $p['props'], 'notes' => $p['notes'],
            'warnings' => [], 'unrecognized' => [], 'uncertain_cues' => $p['uncertain'] ?? []];
    }

    private function mode(string $cue): ?string
    {
        return preg_match('/\(V\.?O\.?\)/i', $cue) ? 'voice_over' : (preg_match('/\(O\.?[SC]\.?\)/i', $cue) ? 'off_screen' : null);
    }

    private function classifyAction(array &$s, string $line): void
    {
        if (preg_match(self::CAMERA_WORDS, $line)) {
            $s['camera'][] = $line;
        } elseif (preg_match(self::SOUND_WORDS, $line)) {
            $s['sound'][] = $line;
        } elseif (preg_match('/\b(walks?|runs?|steps?|turns?|enters?|exits?|sits?|stands?|moves?|crosses?|backs? away|stepping)\b/i', $line)) {
            $s['movements'][] = $line;
        }
    }

    // ---------------------------------------------------------------- markdown / CSSP

    private function newScene(int $n, string $number, ?string $title, int $line): array
    {
        return ['number' => $number, 'heading' => $title ? "SCENE {$number} — {$title}" : "SCENE {$number}", 'title' => $title, 'setting' => null,
            'location' => null, 'time_of_day' => null, 'timestamp' => null, 'environment' => null, 'description' => null, 'action' => [],
            'characters' => [], 'props' => [], 'dialogue' => [], 'camera' => [], 'sound' => [], 'transitions' => [], 'movements' => [],
            'line_start' => $line, 'line_end' => $line, 'dialogue_lines' => 0, 'position' => $n];
    }

    private function structured(string $text, string $kind): array
    {
        $lines = explode("\n", $text);
        $scenes = [];
        $chars = [];
        $props = [];
        $unrecognized = [];
        $warnings = [];
        $cur = null;
        $speaker = null;
        $paren = null;
        $mode = null;
        $title = null;
        $push = function () use (&$cur, &$scenes) {
            if ($cur) {
                $scenes[] = $cur;
            }
        };
        foreach ($lines as $i => $raw) {
            $t = trim($raw);
            if ($t === '' || $t === '---') {
                continue;
            }
            $tag = null;
            $val = null;
            $arg = null;
            if ($kind === 'cssp' && preg_match('/^\[([A-Z]+)(?:\s+([^\]]*))?\]\s*(.*)$/i', $t, $m)) {
                [$tag, $arg, $val] = [strtoupper($m[1]), trim($m[2] ?? ''), trim($m[3])];
            } elseif ($kind === 'markdown' && preg_match('/^#{1,2}\s*SCENE\s+([\w.-]+)\s*(?:[—–:-]+\s*(.+))?$/iu', $t, $m)) {
                [$tag, $arg, $val] = ['SCENE', $m[1], trim($m[2] ?? '')];
            } elseif ($kind === 'markdown' && preg_match('/^#\s+(.+)$/', $t, $m) && ! $scenes && ! $cur) {
                $title = trim($m[1]);

                continue;
            } elseif ($kind === 'markdown' && preg_match('/^#{3,4}\s*(.+)$/', $t, $m)) {
                [$tag, $arg] = ['DIALOGUE', trim($m[1])];
            } elseif ($kind === 'markdown' && preg_match('/^\*\*([A-Za-z ]+?):?\*\*:?\s*(.*)$/', $t, $m)) {
                [$tag, $val] = [strtoupper(trim($m[1])), trim($m[2])];
            }

            $val = (string) $val;
            $arg = (string) $arg;
            if ($tag === 'TITLE') {
                $title = $val;

                continue;
            }
            if ($tag === 'SCENE') {
                $push();
                $cur = $this->newScene(count($scenes) + 1, ltrim($arg ?: (string) (count($scenes) + 1), '0') ?: '0', $val ?: null, $i);
                $speaker = null;

                continue;
            }
            if (! $cur) {
                $unrecognized[] = ['line' => $i + 1, 'text' => Str::limit($t, 160)];

                continue;
            }
            $cur['line_end'] = $i;
            switch ($tag) {
                case 'TIME':
                case 'TIMESTAMP':
                    $cur['timestamp'] = $val;
                    break;
                case 'LOCATION':
                    $cur['location'] = mb_strtoupper($val);
                    break;
                case 'SETTING':
                    $cur['setting'] = strtoupper(str_replace(['.', ' '], '', $val));
                    break;
                case 'ENVIRONMENT':
                case 'ENV':
                    $cur['environment'] = $val;
                    if (! $cur['setting'] && preg_match('/\b(interior|inside|room|office)\b/i', $val)) {
                        $cur['setting'] = 'INT';
                    } elseif (! $cur['setting'] && preg_match('/\b(street|exterior|outside|road|forest|beach)\b/i', $val)) {
                        $cur['setting'] = 'EXT';
                    }
                    break;
                case 'TIME OF DAY':
                case 'TOD':
                    $cur['time_of_day'] = mb_strtoupper($val);
                    break;
                case 'CAMERA':
                    $cur['camera'][] = $val;
                    break;
                case 'SOUND':
                case 'SFX':
                case 'MUSIC':
                    $cur['sound'][] = $val;
                    break;
                case 'PROP':
                case 'PROPS':
                    foreach (array_filter(array_map('trim', explode(',', $val))) as $pr) {
                        $cur['props'][] = Str::title($pr);
                    }
                    break;
                case 'TRANSITION':
                    $cur['transitions'][] = $val;
                    break;
                case 'MOVEMENT':
                    $cur['movements'][] = $val;
                    break;
                case 'CHARACTER':
                    [$name, $desc] = array_map('trim', preg_split('/\s+[—–-]\s+/u', $val, 2) + [1 => null]);
                    $name = mb_strtoupper($name);
                    $chars[$name] ??= ['name' => $name, 'description' => null, 'dialogue_lines' => 0, 'scenes' => []];
                    $chars[$name]['description'] ??= $desc ?: null;
                    $cur['characters'][] = $name;
                    break;
                case 'DIALOGUE':
                case 'VO':
                case 'OS':
                    $mode = $tag === 'VO' ? 'voice_over' : ($tag === 'OS' ? 'off_screen' : null);
                    $name = $arg;
                    if (preg_match('/\((V\.?O\.?|O\.?S\.?)\)/i', $name, $mm)) {
                        $mode = stripos($mm[1], 'V') === 0 ? 'voice_over' : 'off_screen';
                        $name = trim(str_replace($mm[0], '', $name));
                    }
                    $speaker = mb_strtoupper($name);
                    $paren = null;
                    $chars[$speaker] ??= ['name' => $speaker, 'description' => null, 'dialogue_lines' => 0, 'scenes' => []];
                    $cur['characters'][] = $speaker;
                    if ($val !== '') {   // CSSP: dialogue on the same line, optional "(parenthetical)" first
                        if (preg_match('/^\(([^)]*)\)\s*(.*)$/', $val, $pm)) {
                            [$paren, $val] = [trim($pm[1]), trim($pm[2])];
                        }
                        $this->say($cur, $chars, $speaker, $val, $paren, $mode);
                        $speaker = $kind === 'cssp' ? null : $speaker;
                    }
                    break;
                case 'ACTION':
                    $cur['action'][] = $val;
                    $this->classifyAction($cur, $val);
                    break;
                case null:
                    if (preg_match('/^\*?\(([^)]*)\)\*?$/', $t, $pm) && $speaker) {       // *(Frightened, stepping backwards)*
                        $paren = trim($pm[1]);
                        if (preg_match('/\b(step|walk|turn|back|run|sit|stand|move)/i', $paren)) {
                            $cur['movements'][] = "{$speaker}: {$paren}";
                        }
                    } elseif ($speaker) {
                        $this->say($cur, $chars, $speaker, trim($t, '*_ '), $paren, $mode);
                    } else {
                        $cur['action'][] = trim($t, '*_ ');
                        $this->classifyAction($cur, $t);
                    }
                    break;
                default:
                    $unrecognized[] = ['line' => $i + 1, 'text' => Str::limit($t, 160)];
            }
            if ($tag !== null && ! in_array($tag, ['DIALOGUE', 'VO', 'OS'], true)) {
                $speaker = null;   // a field line ends the current speech
            }
        }
        $push();

        foreach ($scenes as &$s) {
            $s['characters'] = array_values(array_unique($s['characters']));
            $s['props'] = array_values(array_unique($s['props']));
            $s['description'] = $s['action'] ? Str::limit(implode(' ', $s['action']), 400) : null;
            $s['summary'] = $s['description'] ? Str::limit($s['description'], 280) : null;
            foreach ($s['characters'] as $c) {
                $chars[$c]['scenes'][] = $s['number'];
            }
            foreach ($s['props'] as $pr) {
                $props[$pr] ??= ['name' => $pr, 'scenes' => []];
                $props[$pr]['scenes'][] = $s['number'];
            }
        }
        unset($s);

        return ['title' => $title, 'scenes' => $scenes, 'characters' => $chars, 'props' => array_values($props), 'notes' => [], 'warnings' => $warnings, 'unrecognized' => $unrecognized];
    }

    private function say(array &$scene, array &$chars, string $speaker, string $text, ?string $paren, ?string $mode): void
    {
        if ($text === '') {
            return;
        }
        $scene['dialogue'][] = ['speaker' => $speaker, 'text' => $text, 'parenthetical' => $paren, 'mode' => $mode];
        $scene['dialogue_lines']++;
        $chars[$speaker]['dialogue_lines']++;
    }

    // ---------------------------------------------------------------- pasted

    private function pasted(string $text, array $settings): array
    {
        // Loose text: convert "Scene 1: Title" and "NAME: line" into structured Markdown, then reuse that path.
        $out = [];
        foreach (explode("\n", $text) as $l) {
            $t = trim($l);
            if (preg_match('/^scene\s+([\w.-]+)\s*[:—–.-]?\s*(.*)$/i', $t, $m)) {
                $out[] = "## SCENE {$m[1]}".($m[2] !== '' ? " — {$m[2]}" : '');
            } elseif (preg_match('/^(INT\.?|EXT\.?)/', $t)) {
                $out[] = "## SCENE ".(count(preg_grep('/^## SCENE/', $out)) + 1)." — {$t}";
                if (preg_match('/^(INT\.?\s*\/\s*EXT|INT|EXT)\.?\s+(.+?)(?:\s+-\s+(.+))?$/', $t, $hm)) {
                    $out[] = '**Location:** '.trim($hm[2]);
                    $out[] = '**Setting:** '.$hm[1];
                    if (! empty($hm[3])) {
                        $out[] = '**Time of day:** '.$hm[3];
                    }
                }
            } elseif (preg_match('/^([\p{Lu}][\p{Lu} .\'-]{1,30}):\s+(.+)$/u', $t, $m)) {
                $out[] = "### {$m[1]}";
                $out[] = $m[2];
                $out[] = '**Line end:**';
            } else {
                $out[] = $t;
            }
        }
        if (! preg_grep('/^## SCENE/', $out)) {
            array_unshift($out, '## SCENE 1');
        }
        $r = $this->structured(implode("\n", $out), 'markdown');
        $r['unrecognized'] = array_values(array_filter($r['unrecognized'], fn ($u) => ! str_contains($u['text'], 'Line end')));

        return $r;
    }

    // ---------------------------------------------------------------- shared

    private function finish(array $r, string $format, string $detected): array
    {
        $locations = [];
        $warnings = $r['warnings'];
        foreach ($r['scenes'] as $i => &$s) {
            $s += ['est_pages' => max(0.125, round((count($s['action'] ?? []) + count($s['dialogue'] ?? []) * 2 + 2) / 55 * 8) / 8),
                'line_start' => 0, 'line_end' => 0, 'dialogue_lines' => count($s['dialogue'] ?? [])];
            $s['notes'] = null;
            $key = $s['location'] ?: 'UNKNOWN';
            $locations[$key] ??= ['name' => $key, 'setting' => $s['setting'], 'times' => [], 'scenes' => [], 'environment' => $s['environment']];
            if ($s['time_of_day'] && ! in_array($s['time_of_day'], $locations[$key]['times'], true)) {
                $locations[$key]['times'][] = $s['time_of_day'];
            }
            $locations[$key]['scenes'][] = $s['number'];
            $code = 'Scene '.$s['number'];
            if (! $s['location']) {
                $warnings[] = ['scene' => $i, 'text' => "{$code}: no location given."];
            }
            if (! $s['time_of_day']) {
                $warnings[] = ['scene' => $i, 'text' => "{$code}: no time of day given."];
            }
            if (! $s['characters'] && ! $s['action']) {
                $warnings[] = ['scene' => $i, 'text' => "{$code}: no characters or action recognised."];
            }
        }
        unset($s);
        foreach ($r['uncertain_cues'] ?? [] as $u) {
            $warnings[] = ['scene' => null, 'text' => "Line {$u['line']}: “{$u['text']}” {$u['reason']} — choose Action, Speaker or Ignore. No character is created until you decide."];
        }
        if (! $r['scenes']) {
            $warnings[] = ['scene' => null, 'text' => 'No scenes were recognised. Check the format, or read the screenplay formatting guide.'];
        }
        $numbers = array_count_values(array_map(fn ($s) => (string) $s['number'], $r['scenes']));
        foreach (array_filter($numbers, fn ($n) => $n > 1) as $num => $n) {
            $warnings[] = ['scene' => null, 'text' => "Scene number {$num} appears {$n} times."];
        }
        $similar = [];   // potential duplicate characters ("MARIA" vs "MARIA SANCHEZ")
        $names = array_keys($r['characters']);
        foreach ($names as $a) {
            foreach ($names as $b) {
                if ($a < $b && (str_starts_with($b, $a.' ') || str_starts_with($a, $b.' ') || levenshtein($a, $b) === 1)) {
                    $similar[] = [$a, $b];
                }
            }
        }

        return [
            'format' => $format, 'detected' => $detected, 'title' => $r['title'], 'synopsis' => $r['synopsis'] ?? null,
            'scenes' => array_values($r['scenes']), 'characters' => $r['characters'], 'locations' => $locations, 'props' => $r['props'],
            'notes' => $r['notes'], 'warnings' => $warnings, 'unrecognized' => $r['unrecognized'], 'similar_characters' => $similar,
            'uncertain_cues' => $r['uncertain_cues'] ?? [],
            'blocking' => $r['scenes'] ? [] : ['No scenes recognised'],
            'stats' => [
                'scenes' => count($r['scenes']), 'characters' => count($r['characters']), 'locations' => count($locations), 'props' => count($r['props']),
                'dialogue_lines' => array_sum(array_map(fn ($s) => count($s['dialogue']), $r['scenes'])),
                'est_pages' => array_sum(array_column($r['scenes'], 'est_pages')),
                'int' => count(array_filter($r['scenes'], fn ($s) => $s['setting'] === 'INT')),
                'ext' => count(array_filter($r['scenes'], fn ($s) => $s['setting'] === 'EXT')),
            ],
        ];
    }
}
