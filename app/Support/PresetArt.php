<?php

namespace App\Support;

/**
 * Schematic preset illustrations, ported from the prototype's art() helper (V1.23 p20).
 * Standard camera presets carry their own drawing; everything else is drawn from its category.
 */
class PresetArt
{
    public static function svg(string $group, string $value): string
    {
        $lo = mb_strtolower($value);
        $body = match (true) {
            in_array($group, ['character', 'voice'], true) => self::face($group, $lo),
            $group === 'audio' => self::wave($lo),
            in_array($group, ['continuity', 'editorial'], true) => self::frames($group),
            in_array($group, ['story', 'labels'], true) => self::page(),
            $group === 'action' => '<circle cx="69" cy="19" r="9" fill="#d8b79d"/><path d="M69 30l10 26M72 37l-24 12M72 37l25-8M79 56l-24 23M79 56l27 22" stroke="#a8cad3" stroke-width="7" stroke-linecap="round" fill="none"/><path d="M106 45h36m-8-7 8 7-8 7" stroke="#79dfc2" fill="none" stroke-width="3"/>',
            $group === 'camera' => '<path d="M8 74h145" stroke="#546b79"/><circle cx="119" cy="34" r="10" fill="#d8b79d"/><path d="M111 46h16l5 24h-26z" fill="#9aabb6"/><rect x="22" y="32" width="32" height="25" rx="4" fill="#79dfc2"/><path d="M54 38l16-10v33L54 52z" fill="#79dfc2"/><path d="M70 42l39-10m-39 16 39 18" stroke="#79dfc2" opacity=".6" stroke-dasharray="4 3"/>',
            default => self::landscape($lo),
        };

        return '<svg viewBox="0 0 160 90" role="img" aria-label="'.e($value).' reference illustration"><rect width="160" height="90" rx="6" fill="#243c4b"/>'.$body.'</svg>';
    }

    private static function face(string $group, string $lo): string
    {
        $color = str_contains($lo, 'dark') ? '#88634e' : (str_contains($lo, 'light') ? '#e2bca0' : '#cba588');
        $mouth = preg_match('/sad|fear|angry/', $lo) ? 41 : 52;
        $wave = $group === 'voice' ? '<path d="M8 45h10l4-13 6 26 6-17 7 4M119 45h8l4-17 7 30 5-14h9" stroke="#79dfc2" stroke-width="2" fill="none"/>' : '';

        return '<path d="M40 83Q45 57 80 57Q115 57 120 83Z" fill="#7da9ae"/><circle cx="80" cy="38" r="23" fill="'.$color.'"/><path d="M58 35Q55 9 80 11Q105 11 103 35" fill="#20313f"/><circle cx="72" cy="36" r="2" fill="#182532"/><circle cx="88" cy="36" r="2" fill="#182532"/><path d="M73 47Q80 '.$mouth.' 87 47" stroke="#5b3f39" stroke-width="2" fill="none"/>'.$wave;
    }

    private static function wave(string $lo): string
    {
        $k = mb_strlen($lo) % 6 + 1;
        $out = '';
        for ($i = 0; $i < 25; $i++) {
            $s = abs(sin($i * $k * .65));
            $out .= sprintf('<rect x="%s" y="%s" width="3" height="%s" fill="#79dfc2" rx="1"/>', round(10 + $i * 5.7, 2), round(45 - (6 + $s * 28), 2), round(12 + $s * 56, 2));
        }

        return $out;
    }

    private static function frames(string $group): string
    {
        return '<rect x="9" y="17" width="60" height="49" rx="4" fill="#3e6375"/><rect x="91" y="17" width="60" height="49" rx="4" fill="#5c637c"/><path d="M13 57l18-20 17 15 16-22v32H13zM95 57l18-20 17 15 16-22v32H95z" fill="#233944"/><path d="M70 42h19m-6-6 6 6-6 6" stroke="#79dfc2" fill="none" stroke-width="2"/>'
            .($group === 'editorial' ? '<rect x="18" y="71" width="124" height="8" rx="3" fill="#9ab5bf"/>' : '');
    }

    private static function page(): string
    {
        $out = '<rect x="47" y="8" width="66" height="73" rx="4" fill="#c6d4d3"/>';
        foreach ([19, 29, 39, 49, 59, 69] as $i => $y) {
            $out .= '<rect x="55" y="'.$y.'" width="'.($i % 2 ? 39 : 49).'" height="3" fill="#536b72"/>';
        }

        return $out;
    }

    private static function landscape(string $lo): string
    {
        $bg = preg_match('/night|dark|low key/', $lo) ? '#182735' : (preg_match('/gold|warm|dawn/', $lo) ? '#8f6854' : '#527585');
        $sun = str_contains($lo, 'night') ? '#c2d5df' : '#e1bd8b';
        $rain = preg_match('/rain|storm/', $lo) ? '<path d="M20 10l-12 20m44-20-12 20m44-20-12 20m44-20-12 20m44-20-12 20" stroke="#c4d8e4"/>' : '';

        return '<rect width="160" height="90" fill="'.$bg.'"/><circle cx="118" cy="24" r="12" fill="'.$sun.'"/><path d="M0 67L38 27L76 66L113 41L160 70V90H0Z" fill="#304d56"/><path d="M0 75L45 57L83 74L124 61L160 78V90H0Z" fill="#20343e"/>'.$rain;
    }
}
