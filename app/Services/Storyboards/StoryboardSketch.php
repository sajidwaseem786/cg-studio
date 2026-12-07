<?php

namespace App\Services\Storyboards;

use App\Models\StoryboardPanel;

/**
 * Draws a free, instant placeholder panel (no AI): frame in the project's aspect
 * ratio, figures sized by shot size, camera-move arrow and the shot details.
 */
class StoryboardSketch
{
    private ?string $font;

    public function __construct()
    {
        $this->font = collect(['C:/Windows/Fonts/segoeui.ttf', 'C:/Windows/Fonts/arial.ttf', '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf',
            '/usr/share/fonts/dejavu/DejaVuSans.ttf', '/System/Library/Fonts/Supplemental/Arial.ttf'])->first(fn ($f) => is_file($f));
    }

    public function render(StoryboardPanel $panel, string $aspect = '16:9'): string
    {
        [$w, $h] = match ($aspect) {
            '2.39:1' => [1434, 600], '9:16' => [608, 1080], default => [1280, 720]
        };
        $im = imagecreatetruecolor($w, $h + 150);
        $c = fn ($hex) => imagecolorallocate($im, ...sscanf($hex, '#%02x%02x%02x'));
        imagefill($im, 0, 0, $c('#efede6'));
        $ink = $c('#3c3f44');
        $soft = $c('#9a9da2');
        imagesetthickness($im, 4);
        imagerectangle($im, 20, 20, $w - 20, $h - 20, $ink);

        // Horizon and environment hint
        imagesetthickness($im, 2);
        $horizon = (int) ($h * ($panel->angle === 'low' ? 0.72 : ($panel->angle === 'high' || $panel->angle === 'overhead' ? 0.3 : 0.55)));
        if ($panel->angle === 'dutch') {
            imageline($im, 20, $horizon - 60, $w - 20, $horizon + 60, $soft);
        } else {
            imageline($im, 20, $horizon, $w - 20, $horizon, $soft);
        }

        // Figures scaled by shot size
        // Wide shots stand on the horizon; close shots are anchored at the head and cropped by the frame.
        // ms ≈ waist up, mcu ≈ chest up, cu ≈ head and neck, ecu ≈ eyes (figure is 300 units tall).
        $scale = match ($panel->framing) {
            'ews' => 0.18, 'ws', 'two' => 0.42, 'ms', 'ots' => 3.3, 'mcu' => 4.6, 'cu', 'pov' => 6.4, 'ecu' => 12.0, default => 0.6
        };
        $k = $h / 720;
        $close = $scale >= 1;
        imagesetclip($im, 22, 22, $w - 22, $h - 22);
        $names = array_slice($panel->characters ?? [], 0, $panel->framing === 'two' || $panel->framing === 'ots' ? 2 : ($scale < 0.5 ? 3 : 1));
        if ($panel->framing === 'insert') {
            imagerectangle($im, (int) ($w * .3), (int) ($h * .35), (int) ($w * .7), (int) ($h * .75), $ink);
            for ($i = 0; $i < 5; $i++) {
                imageline($im, (int) ($w * .34), (int) ($h * .42) + $i * 22, (int) ($w * .64), (int) ($h * .42) + $i * 22, $soft);
            }
        } else {
            $n = max(1, count($names));
            foreach (array_values($names ?: ['']) as $i => $name) {
                $cx = (int) ($w * ($n === 1 ? 0.5 : 0.35 + 0.3 * $i / max(1, $n - 1)));
                $headTop = $panel->framing === 'ecu' ? -0.55 * $h : 0.08 * $h;
                $feet = $close ? (int) ($headTop + 300 * $scale * $k) : $horizon + (int) (120 * $scale);
                $this->figure($im, $cx, $feet, $scale * $k, $ink);
                if ($name !== '') {
                    $this->text($im, $cx + ($close ? 30 : -40), $close ? $h - 40 : min($h - 40, $horizon + (int) (160 * $scale) + 30), 16, $ink, $name);
                }
            }
            if ($panel->framing === 'ots') {
                imagefilledellipse($im, 120, $h - 40, 420, 460, $c('#c9c7bf'));
            }
        }
        imagesetclip($im, 0, 0, $w - 1, $h + 149);

        // Camera movement arrow
        if ($panel->movement !== 'static') {
            $red = $c('#c0392b');
            imagesetthickness($im, 6);
            [$x1, $y1, $x2, $y2] = match ($panel->movement) {
                'tilt', 'crane' => [$w - 80, $h - 90, $w - 80, 90],
                'dolly_in', 'zoom' => [(int) ($w * .2), (int) ($h * .8), (int) ($w * .4), (int) ($h * .6)],
                'dolly_out' => [(int) ($w * .4), (int) ($h * .6), (int) ($w * .2), (int) ($h * .8)],
                default => [80, $h - 60, (int) ($w * .4), $h - 60],
            };
            imageline($im, $x1, $y1, $x2, $y2, $red);
            $a = atan2($y2 - $y1, $x2 - $x1);
            imagefilledpolygon($im, [$x2, $y2, (int) ($x2 - 24 * cos($a - .45)), (int) ($y2 - 24 * sin($a - .45)), (int) ($x2 - 24 * cos($a + .45)), (int) ($y2 - 24 * sin($a + .45))], $red);
            $this->text($im, min($x1, $x2), min($y1, $y2) - 12, 18, $red, mb_strtoupper(StoryboardPanel::MOVEMENTS[$panel->movement] ?? ''));
        }

        // Labels
        $this->text($im, 40, 64, 30, $ink, $panel->shotCode());
        $this->text($im, 40, 98, 16, $soft, $panel->sceneCode().' · '.(StoryboardPanel::FRAMINGS[$panel->framing][1] ?? '').' · '.(StoryboardPanel::ANGLES[$panel->angle] ?? ''));
        $this->text($im, $w - 300, 52, 14, $soft, 'QUICK SKETCH · NOT AI');
        $caption = trim(($panel->location ? mb_strtoupper($panel->location).' — ' : '').(string) $panel->action);
        foreach (array_slice($this->wrap($caption, (int) ($w / 11)), 0, 4) as $i => $line) {
            $this->text($im, 30, $h + 30 + $i * 28, 18, $ink, $line);
        }

        $path = tempnam(sys_get_temp_dir(), 'sbk').'.png';
        imagepng($im, $path, 6);
        imagedestroy($im);

        return $path;
    }

    private function figure($im, int $cx, int $feetY, float $s, int $ink): void
    {
        imagesetthickness($im, max(2, (int) (5 * min($s, 1.5))));
        $head = (int) (44 * $s);
        $top = $feetY - (int) (300 * $s);
        imageellipse($im, $cx, $top + $head, (int) (70 * $s), (int) (84 * $s), $ink);
        if ($s >= 3) { // readable face for close shots
            imagefilledellipse($im, $cx - (int) (13 * $s), $top + $head - (int) (4 * $s), (int) (6 * $s), (int) (4 * $s), $ink);
            imagefilledellipse($im, $cx + (int) (13 * $s), $top + $head - (int) (4 * $s), (int) (6 * $s), (int) (4 * $s), $ink);
            imagearc($im, $cx, $top + $head + (int) (18 * $s), (int) (22 * $s), (int) (8 * $s), 20, 160, $ink);
        }
        imageline($im, $cx, $top + $head * 2, $cx, $feetY - (int) (130 * $s), $ink);
        imageline($im, $cx, $feetY - (int) (130 * $s), $cx - (int) (40 * $s), $feetY, $ink);
        imageline($im, $cx, $feetY - (int) (130 * $s), $cx + (int) (40 * $s), $feetY, $ink);
        imageline($im, $cx, $top + (int) (120 * $s), $cx - (int) (60 * $s), $top + (int) (200 * $s), $ink);
        imageline($im, $cx, $top + (int) (120 * $s), $cx + (int) (60 * $s), $top + (int) (200 * $s), $ink);
    }

    private function wrap(string $text, int $chars): array
    {
        return $text === '' ? [] : explode("\n", wordwrap($text, max(20, $chars), "\n", true));
    }

    private function text($im, int $x, int $y, int $size, int $color, string $text): void
    {
        $this->font ? imagettftext($im, $size * .75, 0, $x, $y, $color, $this->font, $text) : imagestring($im, 5, $x, $y - 14, $text, $color);
    }
}
