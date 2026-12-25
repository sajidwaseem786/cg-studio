<?php

namespace App\Services\Writing;

/**
 * V1.43 AM-045I: the one managed instruction block inside the director's composer.
 * Insert adds it (keeping everything the director wrote); a second insert replaces the same block; switching modes
 * replaces only the block. If the director edited the block since it was inserted, nothing is replaced until they
 * confirm — the caller shows diff() first. Pure string functions: never send, charge, import or approve anything.
 */
class ManagedBlock
{
    public const START = '⟦CG STUDIO MANAGED INSTRUCTIONS';

    public const END = '⟦END CG STUDIO INSTRUCTIONS⟧';

    public static function wrap(string $mode, int $version, string $body): string
    {
        return self::START.' · '.($mode === 'create' ? 'CREATE WRITING' : 'ANALYSE WRITING')." · template v{$version}⟧\n".trim($body)."\n".self::END;
    }

    /** The current managed block (including markers), or null. */
    public static function find(string $composer): ?string
    {
        $s = mb_strpos($composer, self::START);
        if ($s === false) {
            return null;
        }
        $e = mb_strpos($composer, self::END, $s);

        return $e === false ? mb_substr($composer, $s) : mb_substr($composer, $s, $e - $s + mb_strlen(self::END));
    }

    public static function hash(string $block): string
    {
        return hash('sha256', str_replace("\r\n", "\n", trim($block)));
    }

    /**
     * @return array{text:string, replaced:bool, needs_confirm:bool, current:?string}
     */
    public static function insert(string $composer, string $block, ?string $lastHash, bool $confirmed = false): array
    {
        $composer = str_replace("\r\n", "\n", $composer);
        $current = self::find($composer);
        if ($current === null) {
            $rest = trim($composer);

            return ['text' => $block.($rest !== '' ? "\n\n".$rest : ''), 'replaced' => false, 'needs_confirm' => false, 'current' => null];
        }
        $edited = $lastHash !== null && ! hash_equals($lastHash, self::hash($current)) || ($lastHash === null && ! str_contains($current, self::END));
        if ($edited && ! $confirmed) {
            return ['text' => $composer, 'replaced' => false, 'needs_confirm' => true, 'current' => $current];
        }
        $pos = mb_strpos($composer, $current);

        return ['text' => mb_substr($composer, 0, $pos).$block.mb_substr($composer, $pos + mb_strlen($current)), 'replaced' => true, 'needs_confirm' => false, 'current' => $current];
    }

    /** Line diff (LCS) between the edited block and the replacement: [['=', line] | ['-', line] | ['+', line]]. */
    public static function diff(string $old, string $new): array
    {
        $a = explode("\n", str_replace("\r\n", "\n", $old));
        $b = explode("\n", str_replace("\r\n", "\n", $new));
        $n = count($a);
        $m = count($b);
        if ($n * $m > 4_000_000) {
            return [['-', '(block too long to compare line by line)'], ['+', '(replacement)']];
        }
        $l = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
        for ($i = $n - 1; $i >= 0; $i--) {
            for ($j = $m - 1; $j >= 0; $j--) {
                $l[$i][$j] = $a[$i] === $b[$j] ? $l[$i + 1][$j + 1] + 1 : max($l[$i + 1][$j], $l[$i][$j + 1]);
            }
        }
        $out = [];
        $i = $j = 0;
        while ($i < $n && $j < $m) {
            if ($a[$i] === $b[$j]) {
                $out[] = ['=', $a[$i]];
                $i++;
                $j++;
            } elseif ($l[$i + 1][$j] >= $l[$i][$j + 1]) {
                $out[] = ['-', $a[$i++]];
            } else {
                $out[] = ['+', $b[$j++]];
            }
        }
        while ($i < $n) {
            $out[] = ['-', $a[$i++]];
        }
        while ($j < $m) {
            $out[] = ['+', $b[$j++]];
        }

        return $out;
    }
}
