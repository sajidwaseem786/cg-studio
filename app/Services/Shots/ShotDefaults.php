<?php

namespace App\Services\Shots;

use App\Models\Shot;

/**
 * Starting values and vocabularies for the cinematography tools. Everything here is a
 * planning aid that the director edits; nothing is sent to a camera or AI model yet.
 *
 * Camera path coordinates are a top-down plan in metres: the subject stands at (0, 0),
 * +y is towards the camera side, heights are above the floor.
 */
class ShotDefaults
{
    public const PATH_PRESETS = [
        'static' => 'Static', 'dolly_in' => 'Dolly in', 'dolly_out' => 'Dolly out', 'tracking' => 'Track left → right',
        'pan' => 'Pan', 'tilt' => 'Tilt up', 'crane' => 'Crane up', 'orbit' => 'Orbit (arc)', 'handheld' => 'Handheld drift', 'zoom' => 'Zoom (lens only)',
    ];

    public const EASES = ['linear' => 'Linear', 'ease_in' => 'Ease in', 'ease_out' => 'Ease out', 'ease_in_out' => 'Ease in / out'];

    public const AIMS = ['subject' => 'Look at subject', 'fixed' => 'Fixed heading'];

    public const LIMIT_XY = 30.0;   // metres from the subject

    public const MAX_POINTS = 20;

    public const KEY_DIRECTIONS = [
        'front' => 'Front', 'left45' => '45° left', 'right45' => '45° right', 'left90' => 'Side left', 'right90' => 'Side right',
        'top' => 'Top', 'back' => 'Behind (silhouette)',
    ];

    public const SOFTNESS = ['hard' => 'Hard (sharp shadows)', 'medium' => 'Medium', 'soft' => 'Soft (diffused)'];

    public const FILL_RATIOS = ['1:1' => '1:1 flat', '2:1' => '2:1 bright', '4:1' => '4:1 natural', '8:1' => '8:1 moody', '16:1' => '16:1 very dark'];

    public const PRACTICALS = ['window' => 'Window light', 'lamps' => 'Lamps', 'street' => 'Street lights', 'neon' => 'Neon / signs', 'fire' => 'Fire / candles', 'screens' => 'Screens'];

    public const ATMOSPHERE = ['none' => 'None', 'haze' => 'Light haze', 'fog' => 'Fog', 'rain' => 'Rain', 'dust' => 'Dust'];

    public const LIGHTING_PRESETS = [
        'daylight' => ['Soft daylight', ['key_intensity' => 75, 'key_kelvin' => 5600, 'key_direction' => 'left45', 'softness' => 'soft', 'fill_ratio' => '2:1', 'rim' => false, 'rim_intensity' => 30, 'rim_kelvin' => 5600],
            ['intensity' => 70, 'kelvin' => 6000, 'practicals' => [], 'atmosphere' => 'none']],
        'golden' => ['Golden hour / dusk', ['key_intensity' => 60, 'key_kelvin' => 3200, 'key_direction' => 'right45', 'softness' => 'soft', 'fill_ratio' => '4:1', 'rim' => true, 'rim_intensity' => 55, 'rim_kelvin' => 2800],
            ['intensity' => 45, 'kelvin' => 4200, 'practicals' => [], 'atmosphere' => 'haze']],
        'overcast' => ['Overcast', ['key_intensity' => 55, 'key_kelvin' => 6500, 'key_direction' => 'front', 'softness' => 'soft', 'fill_ratio' => '1:1', 'rim' => false, 'rim_intensity' => 20, 'rim_kelvin' => 6500],
            ['intensity' => 55, 'kelvin' => 6800, 'practicals' => [], 'atmosphere' => 'none']],
        'night_practical' => ['Night interior — practicals', ['key_intensity' => 45, 'key_kelvin' => 3000, 'key_direction' => 'left90', 'softness' => 'medium', 'fill_ratio' => '8:1', 'rim' => true, 'rim_intensity' => 30, 'rim_kelvin' => 4300],
            ['intensity' => 20, 'kelvin' => 2700, 'practicals' => ['lamps'], 'atmosphere' => 'none']],
        'night_exterior' => ['Night exterior — moonlight', ['key_intensity' => 35, 'key_kelvin' => 6500, 'key_direction' => 'back', 'softness' => 'medium', 'fill_ratio' => '8:1', 'rim' => true, 'rim_intensity' => 50, 'rim_kelvin' => 7000],
            ['intensity' => 15, 'kelvin' => 7500, 'practicals' => ['street'], 'atmosphere' => 'haze']],
        'noir' => ['High-contrast noir', ['key_intensity' => 80, 'key_kelvin' => 4300, 'key_direction' => 'left90', 'softness' => 'hard', 'fill_ratio' => '16:1', 'rim' => false, 'rim_intensity' => 20, 'rim_kelvin' => 4300],
            ['intensity' => 10, 'kelvin' => 4300, 'practicals' => ['window'], 'atmosphere' => 'haze']],
    ];

    /**
     * Camera sensor sizes used only to estimate field of view (width × height in mm, 16:9 area).
     * Approximate; the reference video's real camera may differ.
     */
    public const SENSORS = [
        's35' => ['Super 35', 24.89, 14.0],
        'ff' => ['Full frame (or phone “equivalent” mm)', 36.0, 20.25],
        'm43' => ['Micro Four Thirds', 17.3, 9.73],
        'phone' => ['Phone sensor — real focal length (≈ 5–7 mm)', 9.8, 5.5],
    ];

    public const ACCURACY = ['measured' => 'Measured (tape / laser)', 'estimated' => 'Estimated', 'unknown' => 'Unknown'];

    /** False colour bands (ARRI-style, a widely used reference). IRE ≈ % of the video signal. */
    public const FALSE_COLOR = [
        [0, 2.5, '#7b2cbf', 'Purple', 'Crushed black — no detail left.'],
        [2.5, 4, '#2f6fde', 'Blue', 'Just above black — almost no detail.'],
        [38, 42, '#2fbf5b', 'Green', '18% middle grey. A good check that the exposure is “normal”.'],
        [52, 56, '#ff7eb6', 'Pink', 'About one stop over grey — typical for lighter skin tones.'],
        [97, 99, '#ffd400', 'Yellow', 'Very bright — highlights about to clip.'],
        [99, 101, '#ff2d2d', 'Red', 'Clipped — pure white, detail is lost.'],
    ];

    /** Readable IRE guide shown next to the false colour view. */
    public const IRE_GUIDE = [
        ['0–5', 'Black', 'Deep shadows. Keep only what should read as pure black here.'],
        ['10–30', 'Shadows', 'Dark areas that still show texture: dark clothes, night backgrounds.'],
        ['40', 'Middle grey', 'An 18% grey card. Average scene brightness sits around here.'],
        ['40–50', 'Darker skin', 'Typical range for deep skin tones.'],
        ['55–70', 'Lighter skin', 'Typical range for light skin tones.'],
        ['70–85', 'Bright', 'Bright walls, sky, white shirts with detail.'],
        ['95–100', 'Highlights', 'Lamps, sun, specular reflections. Clipping above 100.'],
    ];

    public static function lensFor(string $framing): float
    {
        return (float) (Shot::FRAMING_DEFAULTS[$framing][0] ?? 35);
    }

    public static function distanceFor(string $framing): float
    {
        return (float) (Shot::FRAMING_DEFAULTS[$framing][1] ?? 3.2);
    }

    public static function point(float $x, float $y, float $t, float $h = 1.6, string $ease = 'ease_in_out', string $aim = 'subject', float $heading = 0, float $tilt = 0): array
    {
        return ['x' => round($x, 2), 'y' => round($y, 2), 'h' => round($h, 2), 't' => round($t, 2), 'ease' => $ease, 'aim' => $aim, 'heading' => round($heading, 1), 'tilt' => round($tilt, 1)];
    }

    /** Builds a camera path for a preset around a subject at (0,0). */
    public static function cameraPath(string $preset, float $distance, float $duration, float $height = 1.6): array
    {
        $d = max(0.3, $distance);
        $T = max(0.5, $duration);
        $p = fn ($x, $y, $t, $h = null, $aim = 'subject', $heading = 0, $tilt = 0) => self::point($x, $y, $t, $h ?? $height, $t == 0 ? 'linear' : 'ease_in_out', $aim, $heading, $tilt);
        $points = match ($preset) {
            'dolly_in' => [$p(0, $d, 0), $p(0, $d * 0.6, $T)],
            'dolly_out' => [$p(0, $d * 0.6, 0), $p(0, $d, $T)],
            'tracking' => [$p(-$d * 0.6, $d, 0), $p($d * 0.6, $d, $T)],
            'pan' => [$p(0, $d, 0, null, 'fixed', -25), $p(0, $d, $T, null, 'fixed', 25)],
            'tilt' => [$p(0, $d, 0, null, 'subject', 0, -15), $p(0, $d, $T, null, 'subject', 0, 15)],
            'crane' => [$p(0, $d, 0, $height), $p(0, $d * 1.2, $T, $height + 2.5, 'subject', 0, -20)],
            'orbit' => collect(range(0, 3))->map(fn ($i) => $p($d * sin(deg2rad(-45 + 30 * $i)), $d * cos(deg2rad(-45 + 30 * $i)), $T * $i / 3))->all(),
            'handheld' => [$p(0, $d, 0), $p(0.15, $d - 0.1, $T * 0.35, $height + 0.05), $p(-0.1, $d - 0.2, $T * 0.7, $height - 0.04), $p(0.05, $d - 0.25, $T)],
            default => [$p(0, $d, 0)], // static and zoom: the camera does not move
        };

        return [
            'preset' => array_key_exists($preset, self::PATH_PRESETS) ? $preset : 'static',
            'subject' => ['x' => 0, 'y' => 0, 'h' => 1.7],
            'points' => array_values($points),
            'notes' => $preset === 'zoom' ? 'Zoom: the lens changes focal length, the camera stays in place.' : '',
        ];
    }

    public static function lightingFor(?string $timeOfDay, ?string $setting = null): array
    {
        $t = mb_strtoupper((string) $timeOfDay);
        $key = match (true) {
            str_contains($t, 'NIGHT') => str_starts_with(mb_strtoupper((string) $setting), 'INT') ? 'night_practical' : 'night_exterior',
            str_contains($t, 'DUSK') || str_contains($t, 'SUNSET') || str_contains($t, 'DAWN') || str_contains($t, 'EVENING') => 'golden',
            default => 'daylight',
        };

        return self::lightingPreset($key);
    }

    public static function lightingPreset(string $key): array
    {
        [$label, $fg, $bg] = self::LIGHTING_PRESETS[$key] ?? self::LIGHTING_PRESETS['daylight'];

        return ['preset' => $key, 'foreground' => $fg, 'background' => $bg + ['notes' => ''], 'notes' => ''];
    }

    public static function exposure(): array
    {
        return ['subject_ire' => 55, 'background_ire' => 35, 'highlight_limit' => 97, 'notes' => ''];
    }

    public static function calibration(string $framing): array
    {
        return ['lens_mm' => self::lensFor($framing), 'camera_height_m' => 1.6, 'subject_distance_m' => self::distanceFor($framing),
            'accuracy' => 'estimated', 'tolerance_m' => 0.25, 'sensor' => 's35', 'notes' => ''];
    }

    /** Field of view and frame size at the subject for the calibration inputs. */
    public static function fieldOfView(array $c): array
    {
        [, $sw, $sh] = self::SENSORS[$c['sensor'] ?? 's35'] ?? self::SENSORS['s35'];
        $f = max(1, (float) ($c['lens_mm'] ?? 35));
        $d = max(0.01, (float) ($c['subject_distance_m'] ?? 3));
        $hfov = rad2deg(2 * atan($sw / (2 * $f)));
        $vfov = rad2deg(2 * atan($sh / (2 * $f)));
        $w = 2 * $d * tan(deg2rad($hfov / 2));
        $h = 2 * $d * tan(deg2rad($vfov / 2));
        // Rough shot size from how much of a 1.7 m person fits in the frame height.
        $ratio = $h / 1.7;
        $size = match (true) {
            $ratio > 4 => 'ews', $ratio > 1.15 => 'ws', $ratio > 0.62 => 'ms', $ratio > 0.42 => 'mcu', $ratio > 0.2 => 'cu', default => 'ecu',
        };
        $camH = (float) ($c['camera_height_m'] ?? 1.6);
        $angle = match (true) {
            $camH > 2.2 => 'high', $camH < 1.1 => 'low', default => 'eye',
        };

        return ['hfov' => round($hfov, 1), 'vfov' => round($vfov, 1), 'width_m' => round($w, 2), 'height_m' => round($h, 2), 'size' => $size, 'angle' => $angle];
    }

    public static function lightingSummary(?array $l): string
    {
        if (! $l) {
            return '';
        }
        $fg = $l['foreground'] ?? [];
        $bg = $l['background'] ?? [];
        $parts = [
            'Foreground: '.(self::SOFTNESS[$fg['softness'] ?? 'soft'] ?? '').' key from '.mb_strtolower(self::KEY_DIRECTIONS[$fg['key_direction'] ?? 'front'] ?? '')
                .' at '.($fg['key_kelvin'] ?? 5600).'K, '.($fg['key_intensity'] ?? 0).'% intensity, fill '.($fg['fill_ratio'] ?? '4:1')
                .(! empty($fg['rim']) ? ', rim light '.($fg['rim_kelvin'] ?? 5600).'K' : ''),
            'Background: '.($bg['intensity'] ?? 0).'% at '.($bg['kelvin'] ?? 5600).'K'
                .(! empty($bg['practicals']) ? ', practicals: '.implode(', ', array_map(fn ($p) => mb_strtolower(self::PRACTICALS[$p] ?? $p), $bg['practicals'])) : '')
                .(($bg['atmosphere'] ?? 'none') !== 'none' ? ', '.mb_strtolower(self::ATMOSPHERE[$bg['atmosphere']]) : ''),
        ];

        return implode('. ', $parts).'.';
    }

    /** Approximate RGB for a colour temperature (Tanner Helland). */
    public static function kelvinToRgb(int $k): array
    {
        $t = max(1000, min(40000, $k)) / 100;
        if ($t <= 66) {
            $r = 255;
            $g = 99.4708025861 * log($t) - 161.1195681661;
            $b = $t <= 19 ? 0 : 138.5177312231 * log($t - 10) - 305.0447927307;
        } else {
            $r = 329.698727446 * pow($t - 60, -0.1332047592);
            $g = 288.1221695283 * pow($t - 60, -0.0755148492);
            $b = 255;
        }

        return array_map(fn ($v) => max(0, min(255, $v)), [$r, $g, $b]);
    }

    private static function rgb(array $c, float $f = 1): string
    {
        return 'rgb('.implode(',', array_map(fn ($v) => (int) round(max(0, min(255, $v * $f))), $c)).')';
    }

    /** Colours for the schematic lighting preview (foreground subject vs background set). */
    public static function lightingPreview(array $l): array
    {
        $fg = $l['foreground'] ?? [];
        $bg = $l['background'] ?? [];
        $i = ((int) ($fg['key_intensity'] ?? 0)) / 100;
        $ratio = (float) explode(':', (string) ($fg['fill_ratio'] ?? '4:1'))[0] ?: 4;
        $key = self::kelvinToRgb((int) ($fg['key_kelvin'] ?? 5600));
        $back = ($fg['key_direction'] ?? '') === 'back';
        $dir = $fg['key_direction'] ?? 'front';
        $grad = match ($dir) {
            'left45', 'left90' => ['0%', '30%', '100%', '70%'], 'right45', 'right90' => ['100%', '30%', '0%', '70%'],
            'top' => ['50%', '0%', '50%', '100%'], default => ['50%', '20%', '50%', '100%'],
        };
        $fgI = max(1, (int) ($fg['key_intensity'] ?? 0));
        $bgI = max(1, (int) ($bg['intensity'] ?? 0));

        return [
            'lit' => self::rgb($key, $back ? 0.18 : 0.25 + $i * 0.85),
            'shadow' => self::rgb($key, 0.1 + ($back ? 0.12 : $i / $ratio) * 0.8),
            'grad' => $grad,
            'bg' => self::rgb(self::kelvinToRgb((int) ($bg['kelvin'] ?? 5600)), 0.08 + $bgI / 100 * 0.8),
            'rim' => ! empty($fg['rim']) ? self::rgb(self::kelvinToRgb((int) ($fg['rim_kelvin'] ?? 5600)), 0.4 + ((int) ($fg['rim_intensity'] ?? 0)) / 100 * 0.6) : 'none',
            'haze' => ['none' => 0, 'haze' => 0.12, 'fog' => 0.3, 'rain' => 0.08, 'dust' => 0.15][$bg['atmosphere'] ?? 'none'] ?? 0,
            'practicals' => $bg['practicals'] ?? [],
            'separation' => round(log($fgI / $bgI, 2), 1),
        ];
    }
}
