<?php

namespace Database\Seeders;

/**
 * Generates illustrative demo media (no AI, no external assets):
 * schematic PNG/JPG references, screenplay PDFs, synthesized WAV audio and text files.
 */
class DemoMedia
{
    private ?string $font;

    public function __construct(private string $dir)
    {
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $this->font = collect([
            'C:/Windows/Fonts/segoeui.ttf', 'C:/Windows/Fonts/arial.ttf',
            '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf', '/usr/share/fonts/dejavu/DejaVuSans.ttf',
            '/System/Library/Fonts/Supplemental/Arial.ttf',
        ])->first(fn ($f) => is_file($f));
    }

    public function path(string $name): string
    {
        return $this->dir.DIRECTORY_SEPARATOR.$name;
    }

    // ------------------------------------------------------------------ images

    public function image(string $name, string $kind, string $title, array $opt = []): string
    {
        [$w, $h] = in_array($kind, ['portrait', 'profile', 'wardrobe'], true) ? [900, 1100] : [1280, 720];
        $im = imagecreatetruecolor($w, $h);
        imageantialias($im, true);
        $c = fn ($hex, $a = 0) => imagecolorallocatealpha($im, hexdec(substr($hex, 1, 2)), hexdec(substr($hex, 3, 2)), hexdec(substr($hex, 5, 2)), $a);

        $skin = $opt['skin'] ?? '#d9b08c';
        $coat = $opt['coat'] ?? '#2b4c7e';
        $hair = $opt['hair'] ?? '#1a1410';

        switch ($kind) {
            case 'portrait':
                $this->gradient($im, $opt['bg'] ?? ['#3b2f4a', '#16121c']);
                imagefilledellipse($im, 450, 1180, 860, 700, $c($coat));
                imagefilledrectangle($im, 405, 640, 495, 780, $c($skin));
                imagefilledellipse($im, 450, 520, 330, 410, $c($skin));
                imagefilledarc($im, 450, 470, 360, 340, 180, 360, $c($hair), IMG_ARC_PIE);
                if (! empty($opt['longHair'])) {
                    imagefilledrectangle($im, 275, 470, 315, 760, $c($hair));
                    imagefilledrectangle($im, 585, 470, 625, 760, $c($hair));
                }
                imagefilledellipse($im, 390, 540, 34, 22, $c('#22303a'));
                imagefilledellipse($im, 510, 540, 34, 22, $c('#22303a'));
                imagesetthickness($im, 6);
                imagearc($im, 450, 620, 90, 40, 20, 160, $c('#7a4b3c'));
                $this->light($im, $w, $h, $opt['light'] ?? 'left');
                break;

            case 'profile':
                $this->gradient($im, ['#24384a', '#0f1820']);
                imagefilledellipse($im, 450, 1180, 760, 700, $c($coat));
                imagefilledrectangle($im, 410, 640, 490, 780, $c($skin));
                imagefilledellipse($im, 440, 520, 300, 400, $c($skin));
                imagefilledpolygon($im, [585, 500, 640, 575, 580, 585], $c($skin));
                imagefilledarc($im, 410, 470, 360, 340, 160, 360, $c($hair), IMG_ARC_PIE);
                imagefilledellipse($im, 540, 535, 26, 18, $c('#22303a'));
                $this->light($im, $w, $h, 'right');
                break;

            case 'wardrobe':
                $this->gradient($im, ['#dcd6cc', '#a9a196']);
                imagefilledellipse($im, 450, 1050, 420, 50, $c('#000000', 90));
                imagefilledrectangle($im, 370, 330, 530, 760, $c($coat));
                imagefilledpolygon($im, [370, 760, 530, 760, 560, 830, 340, 830], $c($coat));
                imagefilledrectangle($im, 395, 830, 440, 1030, $c('#2b2f36'));
                imagefilledrectangle($im, 460, 830, 505, 1030, $c('#2b2f36'));
                imagefilledrectangle($im, 330, 340, 368, 700, $c($coat));
                imagefilledrectangle($im, 532, 340, 570, 700, $c($coat));
                imagefilledellipse($im, 450, 250, 150, 180, $c($skin));
                imagefilledarc($im, 450, 225, 170, 150, 180, 360, $c($hair), IMG_ARC_PIE);
                for ($y = 400; $y <= 640; $y += 60) {
                    imagefilledellipse($im, 450, $y, 16, 16, $c('#d8c48a'));
                }
                $this->label($im, 40, 80, 22, $c('#2a2a2a'), $opt['note'] ?? 'Blue wool coat · knee length · brass buttons');
                break;

            case 'expressions':
                $this->gradient($im, ['#2a2433', '#15121b']);
                $moods = ['Neutral', 'Hopeful', 'Sad', 'Angry', 'Surprised', 'Reflective'];
                foreach ($moods as $i => $mood) {
                    $x = 150 + ($i % 3) * 400;
                    $y = 190 + intdiv($i, 3) * 290;
                    imagefilledellipse($im, $x + 60, $y, 170, 210, $c($skin));
                    imagefilledarc($im, $x + 60, $y - 25, 185, 170, 180, 360, $c($hair), IMG_ARC_PIE);
                    imagefilledellipse($im, $x + 30, $y, 18, $mood === 'Surprised' ? 22 : 12, $c('#22303a'));
                    imagefilledellipse($im, $x + 90, $y, 18, $mood === 'Surprised' ? 22 : 12, $c('#22303a'));
                    imagesetthickness($im, 5);
                    match ($mood) {
                        'Hopeful' => imagearc($im, $x + 60, $y + 45, 60, 30, 20, 160, $c('#7a4b3c')),
                        'Sad' => imagearc($im, $x + 60, $y + 65, 60, 30, 200, 340, $c('#7a4b3c')),
                        'Angry' => imageline($im, $x + 35, $y + 55, $x + 85, $y + 55, $c('#7a4b3c')),
                        'Surprised' => imageellipse($im, $x + 60, $y + 55, 26, 30, $c('#7a4b3c')),
                        default => imageline($im, $x + 40, $y + 55, $x + 80, $y + 58, $c('#7a4b3c')),
                    };
                    if ($mood === 'Angry') {
                        imageline($im, $x + 15, $y - 25, $x + 45, $y - 12, $c($hair));
                        imageline($im, $x + 105, $y - 25, $x + 75, $y - 12, $c($hair));
                    }
                    $this->label($im, $x + 15, $y + 135, 20, $c('#c9d6de'), $mood);
                }
                break;

            case 'storyboard':
                imagefill($im, 0, 0, $c('#efede6'));
                $ink = $c('#3c3f44');
                imagesetthickness($im, 4);
                imagerectangle($im, 60, 60, 1220, 600, $ink);
                imagesetthickness($im, 2);
                imageline($im, 60, 360, 1220, 330, $c('#8a8d92'));
                imagearc($im, 900, 220, 90, 90, 0, 360, $c('#8a8d92'));
                $fx = $opt['figureX'] ?? 420;
                $fs = $opt['figureScale'] ?? 1.0;
                imagesetthickness($im, 5);
                imageellipse($im, $fx, (int) (330 - 120 * $fs), (int) (44 * $fs), (int) (52 * $fs), $ink);
                imageline($im, $fx, (int) (330 - 94 * $fs), $fx, (int) (330 + 20 * $fs), $ink);
                imageline($im, $fx, (int) (330 + 20 * $fs), $fx - (int) (30 * $fs), (int) (330 + 110 * $fs), $ink);
                imageline($im, $fx, (int) (330 + 20 * $fs), $fx + (int) (30 * $fs), (int) (330 + 110 * $fs), $ink);
                imageline($im, $fx, (int) (330 - 70 * $fs), $fx + (int) (45 * $fs), (int) (330 - 10 * $fs), $ink);
                if (! empty($opt['arrow'])) {
                    imagesetthickness($im, 6);
                    imageline($im, 160, 520, 420, 520, $c('#c0392b'));
                    imagefilledpolygon($im, [420, 505, 450, 520, 420, 535], $c('#c0392b'));
                    $this->label($im, 160, 505, 20, $c('#c0392b'), $opt['arrow']);
                }
                $this->label($im, 80, 115, 40, $ink, $opt['panel'] ?? 'SH01');
                $this->label($im, 60, 660, 22, $ink, $opt['note'] ?? $title);
                break;

            case 'environment':
            case 'frame':
                $this->gradient($im, ['#1f2f52', '#c98a6b'], 0, 400);
                imagefilledrectangle($im, 0, 400, $w, $h, $c('#2d5266'));
                imagefilledellipse($im, 960, 360, 110, 110, $c('#f3c27f'));
                imagefilledpolygon($im, [0, 400, 200, 260, 420, 380, 700, 300, 1000, 390, 1280, 330, 1280, 410, 0, 410], $c('#172a3a'));
                for ($i = 0; $i < 12; $i++) {
                    imageline($im, 880 - $i * 6, 420 + $i * 14, 1040 + $i * 6, 420 + $i * 14, $c('#f3c27f', 70));
                }
                imagefilledrectangle($im, 0, 560, $w, $h, $c('#3a2a22'));
                for ($x = 40; $x < $w; $x += 140) {
                    imagefilledrectangle($im, $x, 530, $x + 14, 600, $c('#24170f'));
                }
                imagefilledrectangle($im, 60, 330, 170, 410, $c('#0c141c'));
                if ($kind === 'frame') {
                    $fx = $opt['figureX'] ?? 520;
                    $s = $opt['figureScale'] ?? 1.0;
                    imagefilledrectangle($im, (int) ($fx - 26 * $s), (int) (610 - 150 * $s), (int) ($fx + 26 * $s), (int) (610 - 60 * $s), $c($coat));
                    imagefilledellipse($im, $fx, (int) (610 - 170 * $s), (int) (40 * $s), (int) (44 * $s), $c($skin));
                    imagefilledrectangle($im, (int) ($fx - 20 * $s), (int) (610 - 60 * $s), (int) ($fx - 6 * $s), 610, $c('#1c2a3a'));
                    imagefilledrectangle($im, (int) ($fx + 6 * $s), (int) (610 - 60 * $s), (int) ($fx + 20 * $s), 610, $c('#1c2a3a'));
                    imagefilledrectangle($im, 0, 0, $w, 88, $c('#000000'));
                    imagefilledrectangle($im, 0, $h - 88, $w, $h, $c('#000000'));
                }
                break;

            case 'night':
                $this->gradient($im, ['#1b1410', '#0b0807']);
                imagefilledrectangle($im, 760, 120, 1140, 420, $c('#f0b66a', 30));
                imageline($im, 950, 120, 950, 420, $c('#2a1d14'));
                imageline($im, 760, 270, 1140, 270, $c('#2a1d14'));
                imagefilledrectangle($im, 220, 470, 760, 500, $c('#5a3b26'));
                imagefilledrectangle($im, 250, 500, 280, 700, $c('#3d281b'));
                imagefilledrectangle($im, 700, 500, 730, 700, $c('#3d281b'));
                imagefilledellipse($im, 470, 460, 70, 24, $c('#e9e1d0'));
                imagefilledellipse($im, 1000, 560, 600, 300, $c('#f0b66a', 115));
                break;

            case 'lighting':
                $this->gradient($im, ['#141c26', '#0b1017']);
                imagefilledellipse($im, 640, 400, 900, 520, $c('#f3c27f', 105));
                imagefilledellipse($im, 640, 400, 140, 140, $c('#d9b08c'));
                foreach ([[260, 200, 'KEY · 3200K'], [1020, 230, 'FILL · -2 stops'], [640, 640, 'BACK · rim']] as [$x, $y, $label]) {
                    imagefilledrectangle($im, $x - 40, $y - 25, $x + 40, $y + 25, $c('#79dfc2'));
                    imageline($im, $x, $y, 640, 400, $c('#79dfc2', 60));
                    $this->label($im, $x - 70, $y + 55, 18, $c('#c9d6de'), $label);
                }
                break;

            case 'prop':
                $this->gradient($im, ['#3a2a1e', '#1f160f']);
                $paper = $c('#efe4cc');
                imagefilledpolygon($im, [380, 160, 930, 130, 960, 560, 360, 590], $paper);
                for ($i = 0; $i < 9; $i++) {
                    imageline($im, 430, 220 + $i * 34, 860 - ($i % 3) * 40, 210 + $i * 34, $c('#6b5a45'));
                }
                $this->label($im, 450, 540, 30, $c('#4b3a2a'), 'Come home, Maya.');
                break;

            case 'concept':
                $this->gradient($im, ['#251a3a', '#0e0a18']);
                foreach ([[300, 260], [520, 180], [760, 300], [980, 200], [640, 420], [420, 470], [900, 470]] as $i => [$x, $y]) {
                    imagefilledellipse($im, $x, $y, 150, 150, $c('#ffb347', 100));
                    imagefilledellipse($im, $x, $y, 70, 90, $c(['#f4a259', '#e76f51', '#f6bd60'][$i % 3]));
                    imageline($im, $x, $y - 45, $x, $y - 120, $c('#6b5a45'));
                }
                break;

            default: // location photo
                $this->gradient($im, ['#8fb3c9', '#e7e2d6'], 0, 380);
                imagefilledrectangle($im, 0, 380, $w, $h, $c('#6d6a63'));
                foreach ([[80, 140, 260], [360, 90, 300], [700, 160, 280], [1000, 110, 260]] as [$x, $y, $bw]) {
                    imagefilledrectangle($im, $x, $y, $x + $bw, 380, $c('#a89f8f'));
                    for ($wy = $y + 30; $wy < 360; $wy += 60) {
                        for ($wx = $x + 25; $wx < $x + $bw - 30; $wx += 60) {
                            imagefilledrectangle($im, $wx, $wy, $wx + 30, $wy + 35, $c('#4a5563'));
                        }
                    }
                }
        }

        // Demo labelling so nobody mistakes these for real production media.
        imagefilledrectangle($im, 0, 0, $w, 46, $c('#0b1119', 30));
        $this->label($im, 18, 31, 18, $c('#79dfc2'), 'CG STUDIO · DEMO REFERENCE');
        imagefilledrectangle($im, 0, $h - 52, $w, $h, $c('#0b1119', 25));
        $this->label($im, 18, $h - 18, 22, $c('#f2ead8'), $title);

        $path = $this->path($name);
        str_ends_with(strtolower($name), '.jpg') ? imagejpeg($im, $path, 86) : imagepng($im, $path, 6);
        imagedestroy($im);

        return $path;
    }

    private function gradient($im, array $colors, int $from = 0, ?int $to = null): void
    {
        $w = imagesx($im);
        $to ??= imagesy($im);
        [$a, $b] = array_map(fn ($hex) => sscanf($hex, '#%02x%02x%02x'), $colors);
        for ($y = $from; $y < $to; $y++) {
            $t = ($y - $from) / max(1, $to - $from);
            $col = imagecolorallocate($im, ...array_map(fn ($i) => (int) ($a[$i] + ($b[$i] - $a[$i]) * $t), [0, 1, 2]));
            imageline($im, 0, $y, $w, $y, $col);
        }
    }

    private function light($im, int $w, int $h, string $side): void
    {
        $x = $side === 'left' ? 0 : $w;
        for ($r = 700; $r > 0; $r -= 70) {
            imagefilledellipse($im, $x, (int) ($h * .35), $r * 2, $r * 2, imagecolorallocatealpha($im, 255, 214, 160, 124));
        }
    }

    private function label($im, int $x, int $y, int $size, int $color, string $text): void
    {
        if ($this->font) {
            imagettftext($im, $size * .75, 0, $x, $y, $color, $this->font, $text);
        } else {
            imagestring($im, 5, $x, $y - 14, $text, $color);
        }
    }

    // ------------------------------------------------------------------ PDF

    /** @param array<int, array<int, array{0:string,1:string}>> $pages lines as [style, text] */
    public function pdf(string $name, array $pages): string
    {
        $objs = [];
        $objs[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objs[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Courier >>';
        $objs[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Courier-Bold >>';
        $kids = [];
        $n = 5;
        foreach ($pages as $lines) {
            $stream = '';
            $y = 740;
            foreach ($lines as [$style, $text]) {
                $text = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
                $x = match ($style) {
                    'char' => 252, 'dlg' => 180, 'paren' => 216, 'center', 'title' => 306 - strlen($text) * 3.6, 'trans' => 432, default => 108
                };
                $font = in_array($style, ['scene', 'title', 'char'], true) ? 'F2' : 'F1';
                if ($style !== 'gap') {
                    $stream .= sprintf("BT /%s 12 Tf %.1f %d Td (%s) Tj ET\n", $font, $x, $y, $text);
                }
                $y -= $style === 'scene' ? 24 : 14;
            }
            $objs[$n] = '<< /Length '.strlen($stream)." >>\nstream\n{$stream}endstream";
            $objs[$n + 1] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents {$n} 0 R /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> >>";
            $kids[] = ($n + 1).' 0 R';
            $n += 2;
        }
        $objs[2] = '<< /Type /Pages /Kids ['.implode(' ', $kids).'] /Count '.count($kids).' >>';
        ksort($objs);

        $out = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objs as $i => $body) {
            $offsets[$i] = strlen($out);
            $out .= "{$i} 0 obj\n{$body}\nendobj\n";
        }
        $xref = strlen($out);
        $out .= 'xref'."\n0 ".(count($objs) + 1)."\n0000000000 65535 f \n";
        foreach ($offsets as $o) {
            $out .= sprintf("%010d 00000 n \n", $o);
        }
        $out .= 'trailer << /Size '.(count($objs) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF";

        file_put_contents($path = $this->path($name), $out);

        return $path;
    }

    // ------------------------------------------------------------------ audio

    public function wav(string $name, string $kind, float $seconds, int $seed = 1): string
    {
        mt_srand($seed);
        $rate = 22050;
        $n = (int) ($rate * $seconds);
        $samples = [];
        $brown = 0.0;
        $f0 = $kind === 'voice-low' ? 115 : 190;
        $chords = [[220, 261.6, 329.6], [174.6, 220, 261.6], [261.6, 329.6, 392], [196, 246.9, 293.7]];
        $syll = 0.0;
        $sylDur = 0.2;
        $vowel = 0;

        for ($i = 0; $i < $n; $i++) {
            $t = $i / $rate;
            $fade = min(1, $t / 0.05, ($seconds - $t) / 0.15);
            switch ($kind) {
                case 'voice-high':
                case 'voice-low':
                    if ($t >= $syll + $sylDur) {
                        $syll = $t;
                        $sylDur = mt_rand(14, 28) / 100;
                        $vowel = mt_rand(0, 3);
                    }
                    $p = ($t - $syll) / $sylDur;
                    $pause = fmod($t, 1.6) > 1.35 ? 0 : 1;
                    $env = sin(M_PI * min(1, $p)) * $pause;
                    $pitch = $f0 * (1 + 0.06 * sin($t * 3));
                    $formants = [[700, 1200], [400, 2000], [300, 900], [600, 1700]][$vowel];
                    $v = 0.0;
                    for ($k = 1; $k <= 12; $k++) {
                        $f = $pitch * $k;
                        $g = exp(-(($f - $formants[0]) ** 2) / 90000) + 0.6 * exp(-(($f - $formants[1]) ** 2) / 120000) + 0.05;
                        $v += $g * sin(2 * M_PI * $f * $t) / $k;
                    }
                    $s = 0.45 * $env * $v;
                    break;
                case 'ambience':
                    $brown = ($brown + (mt_rand() / mt_getrandmax() - 0.5) * 0.08) * 0.995;
                    $swell = 0.55 + 0.45 * sin(2 * M_PI * $t / 3.2);
                    $gull = fmod($t, 4.3) < 0.35 ? 0.15 * sin(2 * M_PI * (1800 - 1500 * fmod($t, 4.3)) * $t) : 0;
                    $s = $brown * 3 * $swell + $gull;
                    break;
                case 'music':
                    $chord = $chords[(int) ($t / 2) % 4];
                    $local = fmod($t, 2);
                    $env = min(1, $local / 0.6) * (0.75 + 0.25 * cos(M_PI * $local));
                    $s = 0;
                    foreach ($chord as $f) {
                        $s += 0.12 * $env * (sin(2 * M_PI * $f * $t) + 0.3 * sin(4 * M_PI * $f * $t));
                    }
                    $s += 0.08 * sin(2 * M_PI * $chord[0] / 2 * $t);
                    break;
                case 'footsteps':
                    $phase = fmod($t, 0.55);
                    $s = $phase < 0.06 ? (mt_rand() / mt_getrandmax() - 0.5) * 1.4 * (1 - $phase / 0.06) : 0;
                    break;
                default:
                    $s = 0.3 * sin(2 * M_PI * 440 * $t);
            }
            $samples[] = (int) max(-32767, min(32767, $s * $fade * 26000));
        }

        $data = pack('v*', ...$samples);
        $wav = 'RIFF'.pack('V', 36 + strlen($data)).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, $rate, $rate * 2, 2, 16).'data'.pack('V', strlen($data)).$data;
        file_put_contents($path = $this->path($name), $wav);

        return $path;
    }

    public function text(string $name, string $content): string
    {
        file_put_contents($path = $this->path($name), $content);

        return $path;
    }

    public function copy(string $source, string $name): string
    {
        copy($source, $path = $this->path($name));

        return $path;
    }
}
