<?php

namespace App\Support;

use App\Models\LibraryPreset;
use App\Models\Shot;
use App\Models\StoryboardPanel;

/**
 * Turns a creative camera preset into Director Vision shot settings.
 * Shot size / angle / movement / lens map onto the shot's own controls; anything the shot has no
 * control for yet (height, position, composition, focus, rig…) is added to the director notes.
 */
class CameraPresetMap
{
    private const SIZE = [
        'extreme wide' => 'ews', 'wide / full' => 'ws', 'medium wide / cowboy' => 'ws', 'medium' => 'ms',
        'medium close-up' => 'mcu', 'close-up' => 'cu', 'big close-up' => 'cu', 'extreme close-up' => 'ecu',
    ];

    private const ANGLE = [
        'eye level' => 'eye', 'high angle' => 'high', 'low angle' => 'low', 'bird’s-eye / overhead' => 'overhead',
        'worm’s-eye' => 'low', 'dutch left' => 'dutch', 'dutch right' => 'dutch',
    ];

    private const FRAMING_FROM = [
        'over shoulder' => 'ots', 'two-shot' => 'two', 'insert' => 'insert', 'first-person pov' => 'pov',
    ];

    private const LENS = [
        'fisheye' => 8, 'ultra wide' => 14, 'wide' => 24, 'normal' => 50, 'anamorphic' => 40, 'tilt-shift' => 45,
        'macro' => 100, 'telephoto' => 135, 'super telephoto' => 300,
    ];

    /** Movement keyword => shot movement key (first match wins). */
    private const MOVE = [
        'static' => 'static', 'dolly zoom' => 'zoom', 'zoom' => 'zoom', 'pan' => 'pan', 'tilt' => 'tilt',
        'dolly in' => 'dolly_in', 'push in' => 'dolly_in', 'dolly out' => 'dolly_out', 'pull back' => 'dolly_out',
        'handheld' => 'handheld', 'shoulder' => 'handheld', 'crane' => 'crane', 'drone' => 'crane', 'pedestal' => 'crane', 'jib' => 'crane',
        'truck' => 'tracking', 'slider' => 'tracking', 'follow' => 'tracking', 'lead' => 'tracking', 'tracking' => 'tracking',
        'arc' => 'tracking', 'orbit' => 'tracking', 'overtake' => 'tracking', 'steadicam' => 'tracking', 'pov' => 'tracking',
        'body mounted' => 'tracking', 'reveal' => 'tracking',
    ];

    /** Shot detail changes for a preset: ['details' => [...], 'lighting' => ?array, 'exposure' => ?array, 'summary' => string]. */
    public static function changes(LibraryPreset $p, ?Shot $shot = null): array
    {
        if ($p->field === 'camera|profile') {
            $m = $p->meta ?? [];

            return [
                'details' => array_filter([
                    'framing' => isset(StoryboardPanel::FRAMINGS[$m['framing'] ?? '']) ? $m['framing'] : null,
                    'angle' => isset(StoryboardPanel::ANGLES[$m['angle'] ?? '']) ? $m['angle'] : null,
                    'movement' => isset(StoryboardPanel::MOVEMENTS[$m['movement'] ?? '']) ? $m['movement'] : null,
                    'lens_mm' => $m['lens_mm'] ?? null,
                ], fn ($v) => $v !== null),
                'lighting' => $m['lighting'] ?? null,
                'exposure' => $m['exposure'] ?? null,
                'summary' => 'Director Vision profile “'.$p->name.'”',
            ];
        }

        $name = mb_strtolower($p->isStandard() ? $p->name : $p->value);
        $key = explode('|', $p->field)[1] ?? '';
        $d = [];
        if ($p->isStandard()) {
            $value = match ($key) {
                'size' => ['framing', self::SIZE[$name] ?? null],
                'angle' => ['angle', self::ANGLE[$name] ?? null],
                'configuration', 'perspective' => ['framing', self::FRAMING_FROM[$name] ?? null],
                'optics' => ['lens_mm', self::LENS[$name] ?? null],
                'movement', 'rig' => ['movement', self::movement($name)],
                default => [null, null],
            };
            if ($value[1] !== null) {
                $d[$value[0]] = $value[1];
            }
        }
        if (! $d) {
            // No matching shot control: keep the choice as a director note.
            $line = $p->field_label.': '.($p->isStandard() ? $p->name : $p->name.' — '.$p->value);
            $notes = (string) $shot?->director_notes;
            if (! str_contains($notes, $line)) {
                $d['director_notes'] = trim($notes."\n".$line);
            }
        }

        return ['details' => $d, 'lighting' => null, 'exposure' => null, 'summary' => $p->field_label.' “'.$p->name.'”'];
    }

    /**
     * Camera library "Use movement": coarse shot movement key plus the exact movement kept as a
     * "Camera movement:" line in the director notes (the shot has only nine movement keys).
     */
    public static function movementChanges(string $name, Shot $shot): array
    {
        $d = [];
        if ($key = self::movement(mb_strtolower($name))) {
            $d['movement'] = $key;
        }
        $lines = collect(preg_split('/\R/', (string) $shot->director_notes))->reject(fn ($l) => str_starts_with($l, 'Camera movement: '));
        $d['director_notes'] = trim($lines->push('Camera movement: '.$name)->filter(fn ($l) => trim($l) !== '')->implode("\n"));

        return $d;
    }

    private static function movement(string $name): ?string
    {
        foreach (self::MOVE as $kw => $key) {
            if (str_contains($name, $kw)) {
                return $key;
            }
        }

        return null;
    }

    /** Short description of a shot's current camera set-up, saved as a profile's text. */
    public static function describe(Shot $shot): string
    {
        $l = $shot->lighting ?? [];

        return collect([
            StoryboardPanel::FRAMINGS[$shot->framing][0] ?? null,
            StoryboardPanel::ANGLES[$shot->angle] ?? null,
            StoryboardPanel::MOVEMENTS[$shot->movement] ?? null,
            $shot->lens_mm ? rtrim(rtrim(number_format((float) $shot->lens_mm, 1), '0'), '.').' mm' : null,
            isset($l['foreground']['key_kelvin']) ? 'key '.$l['foreground']['key_kelvin'].' K' : null,
        ])->filter()->implode(' · ');
    }
}
