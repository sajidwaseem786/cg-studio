<?php

namespace App\Services\Screenplay;

use Illuminate\Support\Str;

/**
 * Rule-based screenplay parser (no AI, no cost). Understands standard
 * screenplay layout and Fountain conventions: scene headings, character cues,
 * parentheticals, dialogue, action and transitions. Produces a structured
 * breakdown that a person reviews and corrects before approval.
 */
class ScreenplayParser
{
    private const TIMES = ['DAY', 'NIGHT', 'DUSK', 'DAWN', 'MORNING', 'EVENING', 'AFTERNOON', 'SUNSET', 'SUNRISE', 'LATER',
        'CONTINUOUS', 'MOMENTS LATER', 'SAME', 'SAME TIME', 'MAGIC HOUR', 'NOON', 'MIDNIGHT', 'LATE NIGHT', 'EARLY MORNING', 'PRE-DAWN', 'GOLDEN HOUR'];

    private const NOT_PROPS = ['INT', 'EXT', 'CONT', 'CONTD', 'V.O', 'O.S', 'O.C', 'POV', 'CLOSE', 'ANGLE', 'INSERT', 'BACK', 'SCENE', 'CUT', 'FADE',
        'DISSOLVE', 'SMASH', 'MATCH', 'TITLE', 'SUPER', 'END', 'THE', 'AND', 'BUT', 'NOT', 'OFF', 'ON', 'WIDE', 'SHOT', 'FLASHBACK', 'MONTAGE',
        'SERIES', 'SHOTS', 'LATER', 'DAY', 'NIGHT', 'DUSK', 'DAWN', 'CONTINUOUS', 'BEAT', 'MORE', 'ESTABLISHING', 'OK', 'NO', 'YES'];

    private const COMMON_PROPS = ['letter', 'phone', 'cellphone', 'gun', 'pistol', 'rifle', 'knife', 'sword', 'car', 'truck', 'bicycle', 'bag', 'suitcase',
        'backpack', 'briefcase', 'key', 'keys', 'ring', 'necklace', 'photo', 'photograph', 'map', 'cup', 'mug', 'glass', 'bottle', 'book', 'notebook',
        'diary', 'journal', 'camera', 'laptop', 'computer', 'tablet', 'radio', 'television', 'envelope', 'newspaper', 'wallet', 'money', 'cigarette',
        'lighter', 'candle', 'lantern', 'flashlight', 'torch', 'umbrella', 'watch', 'clock', 'box', 'package', 'gift', 'flowers', 'bouquet',
        'rope', 'ladder', 'boat', 'guitar', 'piano', 'violin', 'tea', 'coffee', 'cake', 'bread', 'plate', 'chair', 'table', 'bed', 'mirror',
        'door', 'window', 'painting', 'document', 'file', 'folder', 'ticket', 'passport', 'badge', 'helmet', 'mask', 'paper', 'pen'];

    private const WARDROBE = ['coat', 'jacket', 'dress', 'shirt', 'blouse', 'hat', 'cap', 'scarf', 'uniform', 'boots', 'shoes', 'glasses', 'sunglasses',
        'suit', 'gown', 'apron', 'sweater', 'hoodie', 'tie', 'gloves', 'jeans', 'skirt', 'makeup', 'scar', 'tattoo', 'wig', 'beard', 'moustache',
        'mustache', 'bandage', 'blood', 'bloody', 'wet', 'soaked', 'torn', 'muddy', 'bruise', 'bruised', 'ponytail', 'braids', 'veil', 'cloak', 'robe'];

    /**
     * V1.43 §09 (DOOR SLAMS): uppercase text alone does not establish a speaker. A cue is confirmed by a character
     * extension (V.O. / O.S. / CONT'D), a parenthetical on the next line, a name already known (introduced in action as
     * "NAME (30s)", given by the project, or resolved by the director) or a clean name-like line. Lines ending like a
     * sentence or ending in an action verb ("DOOR SLAMS.", "PHONE RINGS") go to a review queue and stay action until
     * the director chooses Action, Speaker or Ignore (settings['cue_resolutions'][key]).
     */
    private const ACTION_VERBS = ['SLAMS', 'SLAM', 'OPENS', 'CLOSES', 'RINGS', 'RING', 'BANGS', 'CRASHES', 'EXPLODES', 'BEGINS', 'STOPS', 'FALLS',
        'BURSTS', 'SHATTERS', 'BUZZES', 'BEEPS', 'KNOCKS', 'CREAKS', 'THUDS', 'BOOMS', 'ROARS', 'SCREECHES', 'HOWLS', 'BLARES', 'FLICKERS',
        'GOES', 'DIES', 'ENDS', 'CONTINUES', 'SILENCE', 'BLACKOUT', 'BLACK', 'MONTAGE', 'LATER', 'SHOTS', 'GUNSHOT', 'GUNSHOTS', 'THUNDER',
        'LIGHTNING', 'EXPLOSION', 'ARRIVES', 'LEAVES', 'APPEARS', 'VANISHES', 'SHUTS', 'BREAKS', 'SPLASHES', 'HISSES', 'WHISTLES', 'DROPS'];

    /** V1.43 follow-up: single-line labelled metadata inside a scene ("Prop: Radio", "Camera: Close-up"). It ends a speech block. */
    public const META_LINE = '/^(Prop|Props|Camera|Sound|SFX|Music|Lighting|Weather)\s*:\s*(.+)$/i';

    /** @var array<int,array> uncertain cues of the last parse */
    private array $uncertain = [];

    public function __construct(private array $settings = [])
    {
        $this->settings += ['numbering' => 'script', 'caps_props' => true, 'keyword_props' => true, 'continuity' => true,
            'cue_resolutions' => [], 'known_characters' => []];
    }

    public static function hasExtension(string $t): bool
    {
        return (bool) preg_match('/\((V\.?O\.?|O\.?S\.?|O\.?C\.?|CONT(\'|’)?D|CONTINUING)\)/i', $t);
    }

    /** Stable key of a cue line: line number + content, so a resolution never applies to a different line after edits. */
    public static function cueKey(int $line, string $text): string
    {
        return 'L'.($line + 1).':'.substr(md5(trim($text)), 0, 8);
    }

    private function knownNames(array $lines): array
    {
        $known = [];
        foreach ((array) $this->settings['known_characters'] as $k) {
            $known[mb_strtoupper(trim((string) $k))] = true;
        }
        foreach ($lines as $l) {
            if (preg_match_all('/\b(\p{Lu}[\p{Lu}\'’\-]+(?: \p{Lu}[\p{Lu}\'’\-]+)?)\s*\((?!V\.?O|O\.?S|O\.?C|CONT)[^)]{1,20}\)/u', $l, $mm) && mb_strtoupper(trim($l)) !== trim($l)) {
                foreach ($mm[1] as $nm) {
                    $known[$nm] = true;
                }
            }
        }

        return $known;
    }

    /** 'speaker' | 'action' | 'ignore' for a line that is shaped like a character cue. */
    private function cueVerdict(string $t, string $name, string $next, int $line, array $known, array $lines): string
    {
        $key = self::cueKey($line, $t);
        $resolved = $this->settings['cue_resolutions'][$key] ?? null;
        if (in_array($resolved, ['speaker', 'action', 'ignore'], true)) {
            return $resolved;
        }
        $words = preg_split('/\s+/', trim($name, ' .!?'));
        $certain = self::hasExtension($t) || str_starts_with($next, '(') || isset($known[$name])
            || (! preg_match('/[.!?]$/', $name) && ! in_array(end($words), self::ACTION_VERBS, true)
                && ! array_intersect($words, ['SLAMS', 'RINGS', 'EXPLODES', 'CRASHES', 'BANGS']));
        if ($certain) {
            return 'speaker';
        }
        $this->uncertain[] = ['key' => $key, 'line' => $line + 1, 'text' => $t, 'next' => Str::limit($next, 160),
            'before' => Str::limit(trim($lines[$line - 1] ?? '') ?: trim($lines[$line - 2] ?? ''), 160),
            'reason' => preg_match('/[.!?]$/', $name) ? 'ends like a sentence' : 'reads like an action or sound cue',
            'choices' => ['action', 'speaker', 'ignore']];

        return 'action';
    }

    public static function isHeading(string $t): ?array
    {
        $t = trim($t);
        if (preg_match('/^\.(?!\.)\s*(.+)$/', $t, $m)) { // Fountain forced heading
            return ['forced' => true, 'body' => $m[1]];
        }
        if ($t === '' || mb_strtoupper($t) !== $t) {
            return null;
        }
        $t = preg_replace('/^\d+[A-Z]?\s+/', '', $t); // leading scene number
        if (preg_match('/^(INT\.?\s*\/\s*EXT|EXT\.?\s*\/\s*INT|I\/E|INT|EXT|EST)(\.|\s)/', $t)) {
            return ['forced' => false, 'body' => $t];
        }

        return null;
    }

    public static function isTransition(string $t): bool
    {
        $t = trim($t);
        if (str_starts_with($t, '>') && ! str_ends_with($t, '<')) {
            return true;
        }

        return $t !== '' && mb_strtoupper($t) === $t
            && (preg_match('/\bTO:$/', $t) || preg_match('/^(FADE (IN|OUT)|FADE TO BLACK|CUT TO BLACK|SMASH CUT|MATCH CUT|JUMP CUT|THE END)\b/', $t));
    }

    private function cueName(string $t): ?string
    {
        $t = trim($t);
        $forced = str_starts_with($t, '@');
        $t = ltrim($t, '@');
        $name = trim(preg_replace('/\s*\((V\.?O\.?|O\.?S\.?|O\.?C\.?|CONT(\'|’)?D|CONTINUING|ON PHONE|INTO PHONE|PRE-?LAP|FILTERED|SUBTITLED)[^)]*\)\s*/i', ' ', $t));
        $name = trim(preg_replace('/\s*\^$/', '', $name)); // dual dialogue marker
        if ($name === '' || mb_strlen($name) > 40 || ! preg_match('/\p{L}/u', $name)) {
            return null;
        }
        if (! $forced && (mb_strtoupper($name) !== $name || str_word_count($name) > 4 || preg_match('/[.!?:]$/', $name) && ! str_ends_with($name, '.'))) {
            return null;
        }
        if (preg_match('/[a-z]/', $name) && ! $forced) {
            return null;
        }

        return $name;
    }

    /**
     * @return array{title:?string, lines:array<int,string>, elements:array<int,array>, scenes:array<int,array>,
     *               characters:array<string,array>, locations:array<string,array>, props:array<string,array>, notes:array<int,array>, stats:array}
     */
    public function parse(string $text): array
    {
        $lines = explode("\n", str_replace("\r", '', $text));
        $hasIndent = collect($lines)->filter(fn ($l) => preg_match('/^ {8,}\S/', $l))->count() >= 3;
        $elements = [];
        $title = null;
        $synopsis = null;
        $i = 0;
        $n = count($lines);

        // Fountain title page: "Title: ..." key/value block before the first blank line.
        if ($n && preg_match('/^\s*(title|credit|author|authors|source|draft date|contact)\s*:/i', $lines[0])) {
            // The block ends at the first blank line or at a scene heading (a script may start a scene right after it).
            while ($i < $n && trim($lines[$i]) !== '' && ! self::isHeading($lines[$i])) {
                if (preg_match('/^\s*title\s*:\s*(.+)$/i', $lines[$i], $m)) {
                    $title = trim(strip_tags(str_replace(['_', '*'], '', $m[1])));
                } elseif (preg_match('/^\s*synopsis\s*:\s*(.+)$/i', $lines[$i], $m)) {
                    $synopsis = trim($m[1]);
                }
                $elements[] = ['type' => 'title_page', 'text' => trim($lines[$i]), 'line' => $i];
                $i++;
            }
        }

        $prevBlank = true;
        $seenHeading = false;
        $known = $this->knownNames($lines);
        $this->uncertain = [];
        while ($i < $n) {
            $raw = $lines[$i];
            $t = trim($raw);
            $indent = strlen($raw) - strlen(ltrim($raw, ' '));
            if ($t === '') {
                $prevBlank = true;
                $i++;

                continue;
            }
            if (self::isHeading($t)) {
                $elements[] = ['type' => 'heading', 'text' => $t, 'line' => $i];
                $seenHeading = true;
                $prevBlank = true;   // a cue may follow a heading directly
                $i++;

                continue;
            } elseif ($seenHeading && preg_match(self::META_LINE, $t, $mm)) {
                $elements[] = ['type' => 'action', 'text' => $t, 'line' => $i, 'meta' => [mb_strtolower($mm[1]), trim($mm[2])]];
                $prevBlank = true;   // labelled metadata ends a block; a cue may follow it directly
                $i++;

                continue;
            } elseif (self::isTransition($t)) {
                $elements[] = ['type' => 'transition', 'text' => ltrim($t, '> '), 'line' => $i];
            } elseif (($name = $this->cueName($t)) !== null && ($prevBlank || ($hasIndent && $indent >= 15) || self::hasExtension($t))
                && $i + 1 < $n && trim($lines[$i + 1]) !== '' && ! self::isHeading($lines[$i + 1])
                && ($verdict = $this->cueVerdict($t, $name, trim($lines[$i + 1]), $i, $known, $lines)) !== 'action') {
                if ($verdict === 'ignore') {
                    $i++;

                    continue;
                }
                $known[$name] = true;
                $elements[] = ['type' => 'character', 'text' => $t, 'name' => $name, 'line' => $i];
                $i++;
                while ($i < $n && trim($lines[$i]) !== '') {
                    $dl = $lines[$i];
                    $dt = trim($dl);
                    $dIndent = strlen($dl) - strlen(ltrim($dl, ' '));
                    if (self::isHeading($dt) || self::isTransition($dt) || ($hasIndent && $dIndent < 6) || preg_match(self::META_LINE, $dt)
                        || (! str_starts_with($dt, '(') && self::hasExtension($dt) && $this->cueName($dt) !== null)
                        || ($hasIndent && $dIndent >= 15 && $this->cueName($dt) !== null && ! str_starts_with($dt, '('))) {
                        break;
                    }
                    $elements[] = ['type' => str_starts_with($dt, '(') ? 'parenthetical' : 'dialogue', 'text' => $dt, 'line' => $i, 'speaker' => $name];
                    $i++;
                }
                $prevBlank = false;

                continue;
            } elseif (! $seenHeading && $title === null && mb_strtoupper($t) === $t && preg_match('/\p{L}{3}/u', $t) && ! preg_match('/^(WRITTEN|BY|DRAFT|FADE)/', $t)) {
                $title = Str::title(mb_strtolower($t));
                $elements[] = ['type' => 'title_page', 'text' => $t, 'line' => $i];
            } else {
                $elements[] = ['type' => $seenHeading ? 'action' : 'title_page', 'text' => $t, 'line' => $i];
            }
            $prevBlank = false;
            $i++;
        }

        return $this->breakdown($title, $lines, $elements) + ['synopsis' => $synopsis];
    }

    private function breakdown(?string $title, array $lines, array $elements): array
    {
        // ---- scenes
        $scenes = [];
        $current = null;
        foreach ($elements as $el) {
            if ($el['type'] === 'heading') {
                if ($current) {
                    $scenes[] = $current;
                }
                $current = $this->sceneFromHeading($el['text'], count($scenes) + 1) + [
                    'line_start' => $el['line'], 'line_end' => $el['line'], 'action' => [], 'speakers' => [], 'dialogue_lines' => 0, 'content_lines' => 1,
                ];

                continue;
            }
            if (! $current) {
                continue;
            }
            $current['line_end'] = $el['line'];
            $current['content_lines']++;
            if ($el['type'] === 'action') {
                $current['action'][] = $el['text'];
            } elseif ($el['type'] === 'character') {
                $current['speakers'][$el['name']] = true;
                $current['content_lines']++; // blank line before cue in standard layout
            } elseif ($el['type'] === 'dialogue') {
                $current['dialogue_lines']++;
            }
        }
        if ($current) {
            $scenes[] = $current;
        }

        // ---- characters (speakers + introductions in action, e.g. "MAYA (30s), in a blue coat")
        $characters = [];
        foreach ($elements as $el) {
            if ($el['type'] === 'character') {
                $characters[$el['name']] ??= ['name' => $el['name'], 'description' => null, 'dialogue_lines' => 0, 'scenes' => []];
            }
            if ($el['type'] === 'dialogue') {
                $characters[$el['speaker']]['dialogue_lines'] = ($characters[$el['speaker']]['dialogue_lines'] ?? 0) + 1;
            }
        }
        foreach ($scenes as $s) {
            foreach ($this->sentences(implode(' ', $s['action'])) as $sentence) {
                if (preg_match_all('/\b(\p{Lu}[\p{Lu}\'’\-]+(?: \p{Lu}[\p{Lu}\'’\-]+)?)\s*\(([^)]{1,20})\)/u', $sentence, $mm, PREG_SET_ORDER)) {
                    foreach ($mm as $m) {
                        $name = $m[1];
                        if (in_array($name, self::NOT_PROPS, true)) {
                            continue;
                        }
                        $characters[$name] ??= ['name' => $name, 'description' => null, 'dialogue_lines' => 0, 'scenes' => []];
                        $characters[$name]['description'] ??= Str::limit(trim(preg_replace('/\s+/', ' ', $sentence)), 300);
                    }
                }
            }
        }

        $names = array_keys($characters);
        foreach ($scenes as &$s) {
            $present = array_keys($s['speakers']);
            $actionText = implode(' ', $s['action']);
            foreach ($names as $name) {
                if (! in_array($name, $present, true) && mb_strlen($name) >= 3
                    && preg_match('/\b'.preg_quote($name, '/').'\b/iu', $actionText)) {
                    $present[] = $name;
                }
            }
            $s['characters'] = array_values($present);
            foreach ($present as $name) {
                $characters[$name]['scenes'][] = $s['number'];
            }
        }
        unset($s);

        // ---- props
        $propScenes = [];
        foreach ($scenes as $idx => &$s) {
            $found = [];
            foreach ($s['action'] as $line) {
                if (preg_match(self::META_LINE, $line, $mm)) {   // labelled metadata: only "Prop:" names props
                    if (in_array(mb_strtolower($mm[1]), ['prop', 'props'], true)) {
                        foreach (array_filter(array_map('trim', explode(',', $mm[2]))) as $pr) {
                            $found[Str::title(mb_strtolower($pr))] = true;
                        }
                    }

                    continue;
                }
                if ($this->settings['caps_props'] && mb_strtoupper($line) !== $line) {
                    preg_match_all('/\b(\p{Lu}[\p{Lu}\-]{2,}(?: \p{Lu}[\p{Lu}\-]{2,})?)\b(?!\s*\()/u', $line, $mm);
                    foreach ($mm[1] as $word) {
                        $clean = trim($word);
                        $isName = collect($names)->contains(fn ($n) => $n === $clean || str_contains($n, $clean) || str_contains($clean, $n));
                        if (! $isName && ! in_array($clean, self::NOT_PROPS, true) && ! in_array(explode(' ', $clean)[0], self::NOT_PROPS, true)) {
                            $found[Str::title(mb_strtolower($clean))] = true;
                        }
                    }
                }
                if ($this->settings['keyword_props']) {
                    foreach (self::COMMON_PROPS as $prop) {
                        if (preg_match('/\b'.$prop.'\b/i', $line)) {
                            $found[Str::title($prop)] = true;
                        }
                    }
                }
            }
            // Singular/plural duplicates such as "Key" and "Keys" collapse to the singular.
            foreach (array_keys($found) as $p) {
                if (str_ends_with($p, 's') && isset($found[substr($p, 0, -1)])) {
                    unset($found[$p]);
                }
            }
            $s['props'] = array_keys($found);
            foreach ($s['props'] as $p) {
                $propScenes[$p][] = $s['number'];
            }
        }
        unset($s);

        // ---- locations
        $locations = [];
        foreach ($scenes as $s) {
            $key = $s['location'] ?: 'UNKNOWN';
            $locations[$key] ??= ['name' => $key, 'setting' => $s['setting'], 'times' => [], 'scenes' => []];
            if ($s['time_of_day'] && ! in_array($s['time_of_day'], $locations[$key]['times'], true)) {
                $locations[$key]['times'][] = $s['time_of_day'];
            }
            $locations[$key]['scenes'][] = $s['number'];
            if ($locations[$key]['setting'] !== $s['setting'] && $s['setting']) {
                $locations[$key]['setting'] = 'INT/EXT';
            }
        }

        // ---- summaries, page estimates (standard 1/8-page convention, ~55 lines per page)
        foreach ($scenes as &$s) {
            $s['summary'] = Str::limit(implode(' ', array_slice($this->sentences(implode(' ', $s['action'])), 0, 2)), 280) ?: null;
            $s['est_pages'] = max(0.125, round(($s['content_lines'] + 2) / 55 * 8) / 8);
        }
        unset($s);

        $notes = $this->settings['continuity'] ? $this->continuity($scenes, $characters, $propScenes) : [];
        $props = collect($propScenes)->map(fn ($sc, $name) => ['name' => $name, 'scenes' => array_values(array_unique($sc))])->all();

        return [
            'title' => $title,
            'lines' => $lines,
            'elements' => $elements,
            'scenes' => $scenes,
            'characters' => $characters,
            'locations' => $locations,
            'props' => $props,
            'notes' => $notes,
            'uncertain' => $this->uncertain,
            'stats' => [
                'scenes' => count($scenes),
                'characters' => count($characters),
                'locations' => count($locations),
                'props' => count($props),
                'dialogue_lines' => array_sum(array_column($scenes, 'dialogue_lines')),
                'est_pages' => array_sum(array_column($scenes, 'est_pages')),
                'int' => count(array_filter($scenes, fn ($s) => $s['setting'] === 'INT')),
                'ext' => count(array_filter($scenes, fn ($s) => $s['setting'] === 'EXT')),
            ],
        ];
    }

    private function sceneFromHeading(string $heading, int $sequence): array
    {
        $h = trim($heading);
        $number = null;
        if (preg_match('/#([\w.\-]+)#\s*$/', $h, $m)) { // Fountain scene number
            $number = $m[1];
            $h = trim(preg_replace('/#[\w.\-]+#\s*$/', '', $h));
        }
        $h = ltrim($h, '.');
        if (preg_match('/^(\d+[A-Z]?)\s+(.+?)(?:\s+\1)?$/', $h, $m)) { // "12 INT. HOUSE - DAY 12"
            $number ??= $m[1];
            $h = $m[2];
        }
        $setting = null;
        $rest = $h;
        if (preg_match('/^(INT\.?\s*\/\s*EXT|EXT\.?\s*\/\s*INT|I\/E|INT|EXT|EST)\.?\s*(.*)$/i', $h, $m)) {
            $s = strtoupper(str_replace([' ', '.'], '', $m[1]));
            $setting = match (true) {
                str_contains($s, '/') => 'INT/EXT', $s === 'EST' => 'EXT', default => $s
            };
            $rest = $m[2];
        }
        $parts = preg_split('/\s+[-–—]+\s+/u', $rest);
        $time = null;
        if (count($parts) > 1) {
            $last = trim(end($parts));
            // Last " - " segment is the time of day (standard or custom, e.g. "FLASHBACK").
            $time = mb_strtoupper($last);
            array_pop($parts);
        }
        $location = trim(implode(' - ', $parts), ' .');

        return [
            'number' => $this->settings['numbering'] === 'script' && $number ? (string) $number : (string) $sequence,
            'heading' => mb_strtoupper(trim($heading, ' .')) === trim($heading, ' .') ? trim($h) : trim($heading),
            'setting' => $setting,
            'location' => $location !== '' ? mb_strtoupper($location) : null,
            'time_of_day' => $time,
        ];
    }

    private function sentences(string $text): array
    {
        $text = trim(preg_replace('/\s+/', ' ', $text));

        return $text === '' ? [] : preg_split('/(?<=[.!?])\s+(?=[\p{Lu}"“(])/u', $text);
    }

    private function continuity(array $scenes, array $characters, array $propScenes): array
    {
        $notes = [];
        $codes = fn (array $nums) => implode(', ', array_map(fn ($n) => 'SC'.(ctype_digit((string) $n) ? str_pad($n, 2, '0', STR_PAD_LEFT) : $n), array_unique($nums)));

        foreach ($scenes as $idx => $s) {
            // Wardrobe / look mentions tied to a character in the same sentence.
            foreach ($this->sentences(implode(' ', $s['action'])) as $sentence) {
                $hits = array_filter(self::WARDROBE, fn ($w) => preg_match('/\b'.$w.'\b/i', $sentence));
                if (! $hits) {
                    continue;
                }
                $who = collect($s['characters'])->first(fn ($n) => preg_match('/\b'.preg_quote($n, '/').'\b/iu', $sentence))
                    ?? (count($s['characters']) === 1 ? $s['characters'][0] : null);
                $later = $who ? array_values(array_filter($characters[$who]['scenes'] ?? [], fn ($n) => $n !== $s['number'])) : [];
                $notes[] = ['scene' => $idx, 'category' => 'wardrobe', 'subject' => $who,
                    'note' => Str::limit(($who ? "{$who}: " : '').'“'.trim($sentence).'”'.($later ? ' — keep consistent in '.$codes($later).'.' : ''), 480)];
            }
            // Continuous action: match look and lighting with the previous scene.
            if ($idx > 0 && in_array($s['time_of_day'], ['CONTINUOUS', 'SAME', 'SAME TIME', 'MOMENTS LATER'], true)) {
                $notes[] = ['scene' => $idx, 'category' => 'time', 'subject' => null,
                    'note' => "Follows directly from {$codes([$scenes[$idx - 1]['number']])} ({$s['time_of_day']}) — match wardrobe, props and lighting."];
            }
        }

        foreach ($propScenes as $prop => $nums) {
            $nums = array_unique($nums);
            if (count($nums) > 1) {
                $notes[] = ['scene' => null, 'category' => 'prop', 'subject' => $prop,
                    'note' => "{$prop} appears in {$codes($nums)} — use the same physical prop and track its state between scenes."];
            }
        }

        foreach ($characters as $name => $c) {
            $sc = array_unique($c['scenes']);
            if (count($sc) > 1) {
                $notes[] = ['scene' => null, 'category' => 'character', 'subject' => $name,
                    'note' => "{$name} appears in {$codes($sc)} — keep identity, hair, makeup and wardrobe consistent unless the script changes them."];
            }
        }

        $byLocation = [];
        foreach ($scenes as $s) {
            if ($s['location'] && $s['time_of_day'] && ! in_array($s['time_of_day'], ['CONTINUOUS', 'SAME', 'LATER', 'MOMENTS LATER'], true)) {
                $byLocation[$s['location']][$s['time_of_day']][] = $s['number'];
            }
        }
        foreach ($byLocation as $loc => $times) {
            if (count($times) > 1) {
                $parts = collect($times)->map(fn ($nums, $time) => "{$time} ({$codes($nums)})")->implode(', ');
                $notes[] = ['scene' => null, 'category' => 'time', 'subject' => $loc, 'note' => "{$loc} is used at {$parts} — plan lighting and set dressing for each time of day."];
            }
        }

        return $notes;
    }
}
