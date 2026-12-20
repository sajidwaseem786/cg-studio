<?php

namespace App\Services\Presets;

/**
 * V1.41.2 §07 / AM-029: pure, independently testable conflict policy (proposed, configurable, pending owner approval).
 * Layer = ['level' => manual|shot|scene|sequence|project|user|system, 'source' => 'preset:12@v3', 'values' => [prop => value], 'locked' => bool]
 *  1. Protected values (approved / locked) always win; nothing at any level can bypass them.
 *  2. Manual overrides count only when the person is authorized; otherwise they are refused and reported.
 *  3. Exclusive properties: the highest level that sets the property wins.
 *     Two different values at that same level are a conflict: the value is left unresolved, never last-write-wins,
 *     unless a resolution names the chosen source.
 *  4. Additive properties combine (unique) across all layers.
 */
class PresetResolver
{
    public function __construct(private ?array $precedence = null, private ?array $additive = null)
    {
        $this->precedence ??= config('v1412.preset_precedence');
        $this->additive ??= config('v1412.additive_properties');
    }

    public function isAdditive(string $property): bool
    {
        return in_array($property, $this->additive, true);
    }

    /**
     * @param  array<int,array>  $layers
     * @param  array<string,mixed>  $protected  property => protected value
     * @param  array<string,string>  $resolutions  property => chosen source (same-level conflicts)
     * @return array{values:array, provenance:array, conflicts:array, refused:array, blocked:array}
     */
    public function resolve(array $layers, array $protected = [], bool $manualAuthorized = true, array $resolutions = []): array
    {
        $rank = array_flip($this->precedence);
        $refused = [];
        $blocked = [];
        foreach ($layers as $i => $l) {
            if (! isset($rank[$l['level']])) {
                throw new \InvalidArgumentException("Unknown preset level {$l['level']}.");
            }
            if ($l['level'] === 'manual' && ! $manualAuthorized) {
                $refused[] = $l['source'];
                unset($layers[$i]);
            } elseif (! empty($l['locked'])) {
                $protected += $l['values'];   // a locked assignment protects its values
            }
        }
        usort($layers, fn ($a, $b) => $rank[$a['level']] <=> $rank[$b['level']]);

        $values = [];
        $provenance = [];
        $conflicts = [];
        $props = array_unique(array_merge(array_keys($protected), ...array_map(fn ($l) => array_keys($l['values']), $layers ?: [['values' => []]])));
        foreach ($props as $prop) {
            if (array_key_exists($prop, $protected)) {
                $values[$prop] = $protected[$prop];
                $provenance[$prop] = 'protected';
                foreach ($layers as $l) {
                    if (array_key_exists($prop, $l['values']) && $l['values'][$prop] !== $protected[$prop] && empty($l['locked'])) {
                        $blocked[] = ['property' => $prop, 'source' => $l['source'], 'value' => $l['values'][$prop]];
                    }
                }

                continue;
            }
            $setters = array_values(array_filter($layers, fn ($l) => array_key_exists($prop, $l['values'])));
            if (! $setters) {
                continue;
            }
            if ($this->isAdditive($prop)) {
                $merged = [];
                foreach ($setters as $l) {
                    foreach ((array) $l['values'][$prop] as $v) {
                        if (! in_array($v, $merged, true)) {
                            $merged[] = $v;
                        }
                    }
                }
                $values[$prop] = $merged;
                $provenance[$prop] = implode(' + ', array_unique(array_column($setters, 'source')));

                continue;
            }
            $top = $setters[0]['level'];
            $same = array_values(array_filter($setters, fn ($l) => $l['level'] === $top));
            $distinct = array_unique(array_map(fn ($l) => json_encode($l['values'][$prop]), $same));
            if (count($distinct) > 1) {
                $chosen = isset($resolutions[$prop]) ? collect($same)->firstWhere('source', $resolutions[$prop]) : null;
                if ($chosen) {
                    $values[$prop] = $chosen['values'][$prop];
                    $provenance[$prop] = $chosen['source'];
                } else {
                    $conflicts[] = ['property' => $prop, 'level' => $top,
                        'options' => array_map(fn ($l) => ['source' => $l['source'], 'value' => $l['values'][$prop]], $same)];
                }

                continue;
            }
            $values[$prop] = $same[0]['values'][$prop];
            $provenance[$prop] = $same[0]['source'];
        }
        ksort($values);

        return compact('values', 'provenance', 'conflicts', 'refused', 'blocked');
    }

    /** Property-level conflicts between an incoming preset and the presets already at the same level. */
    public function conflictsWith(array $existingValuesBySource, array $incoming): array
    {
        $out = [];
        foreach ($incoming as $prop => $value) {
            if ($this->isAdditive($prop)) {
                continue;
            }
            foreach ($existingValuesBySource as $source => $values) {
                if (array_key_exists($prop, $values) && $values[$prop] !== $value) {
                    $out[] = ['property' => $prop, 'current' => $values[$prop], 'current_source' => $source, 'incoming' => $value];
                }
            }
        }

        return $out;
    }

    /** Readable compiled instruction ("Camera movement: Slow dolly-in · Lighting temperature: 3200K"). */
    public static function compile(array $values): string
    {
        return collect($values)->map(fn ($v, $k) => ucfirst(str_replace(['.', '_'], [' ', ' '], $k)).': '.(is_array($v) ? implode(', ', $v) : $v))->implode(' · ');
    }
}
