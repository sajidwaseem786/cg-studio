<?php

namespace App\Support;

/**
 * Reads the duration of a media file without FFmpeg (not installed on every server):
 * MP4/MOV/M4V/M4A (mvhd box), WebM/MKV (EBML Segment Info), WAV (data size / byte rate) and MP3.
 * Returns null when the format is not supported or the file cannot be read.
 */
class MediaDuration
{
    public static function seconds(string $path, ?string $extension = null): ?float
    {
        if (! is_readable($path)) {
            return null;
        }
        $fh = fopen($path, 'rb');
        if (! $fh) {
            return null;
        }
        try {
            $head = fread($fh, 16);
            rewind($fh);
            if (strlen($head) < 12) {
                return null;
            }
            if (substr($head, 0, 4) === "\x1A\x45\xDF\xA3") {
                return self::ebml($fh, filesize($path));
            }
            if (substr($head, 0, 4) === 'RIFF' && substr($head, 8, 4) === 'WAVE') {
                return self::wav($fh);
            }
            if (in_array(substr($head, 4, 4), ['ftyp', 'moov', 'mdat', 'free', 'wide', 'skip'], true)) {
                return self::mp4($fh, filesize($path));
            }
            if (substr($head, 0, 3) === 'ID3' || (ord($head[0]) === 0xFF && (ord($head[1]) & 0xE0) === 0xE0)) {
                return self::mp3($fh, filesize($path));
            }

            return null;
        } catch (\Throwable) {
            return null;
        } finally {
            fclose($fh);
        }
    }

    /** Short side of the picture in pixels (720 for 1280×720 and for 720×1280), or null when unknown. */
    public static function height(string $path): ?int
    {
        if (! is_readable($path) || ! ($fh = fopen($path, 'rb'))) {
            return null;
        }
        try {
            $head = fread($fh, 16);
            if (substr($head, 0, 4) === "\x1A\x45\xDF\xA3") {
                rewind($fh);

                return self::ebmlPixels(fread($fh, 262144));
            }

            return in_array(substr($head, 4, 4), ['ftyp', 'moov', 'mdat', 'free', 'wide', 'skip'], true)
                ? self::mp4Height($fh, 0, filesize($path)) : null;
        } catch (\Throwable) {
            return null;
        } finally {
            fclose($fh);
        }
    }

    /** WebM/MKV Video element: PixelWidth (B0) and PixelHeight (BA), unsigned ints of 1–4 bytes. */
    private static function ebmlPixels(string $buf): ?int
    {
        $video = strpos($buf, "\xE0", (int) strpos($buf, "\x16\x54\xAE\x6B")); // Tracks → first Video element
        if ($video === false) {
            return null;
        }
        $part = substr($buf, $video, 64);
        $w = self::ebmlUint($part, "\xB0");
        $h = self::ebmlUint($part, "\xBA");

        return $w && $h ? min($w, $h) : ($h ?: null);
    }

    private static function ebmlUint(string $buf, string $id): ?int
    {
        $from = 0;
        while (($at = strpos($buf, $id, $from)) !== false) {
            $size = ord($buf[$at + 1] ?? "\0");
            if ($size >= 0x81 && $size <= 0x84) {
                $v = 0;
                for ($i = 0; $i < $size - 0x80; $i++) {
                    $v = $v * 256 + ord($buf[$at + 2 + $i] ?? "\0");
                }
                if ($v >= 16 && $v <= 16384) {
                    return $v;
                }
            }
            $from = $at + 1;
        }

        return null;
    }

    /** moov → trak → tkhd: width / height are the last 8 bytes (16.16 fixed point); audio tracks have 0. */
    private static function mp4Height($fh, int $start, int $end): ?int
    {
        $pos = $start;
        while ($pos + 8 <= $end) {
            fseek($fh, $pos);
            $hdr = fread($fh, 8);
            if (strlen($hdr) < 8) {
                return null;
            }
            $len = unpack('N', substr($hdr, 0, 4))[1];
            $type = substr($hdr, 4, 4);
            $headerLen = 8;
            if ($len === 1) {
                $len = unpack('J', fread($fh, 8))[1];
                $headerLen = 16;
            } elseif ($len === 0) {
                $len = $end - $pos;
            }
            if ($len < $headerLen) {
                return null;
            }
            if (in_array($type, ['moov', 'trak'], true)) {
                if ($h = self::mp4Height($fh, $pos + $headerLen, $pos + $len)) {
                    return $h;
                }
            } elseif ($type === 'tkhd' && $len >= 92) {
                fseek($fh, $pos + $len - 8);
                $wh = unpack('Nw/Nh', fread($fh, 8));
                $w = (int) round($wh['w'] / 65536);
                $h = (int) round($wh['h'] / 65536);
                if ($h > 0 && $w > 0) {
                    return min($w, $h);
                }
            }
            $pos += $len;
        }

        return null;
    }

    /** Walks top-level boxes to moov → mvhd. */
    private static function mp4($fh, int $size, int $start = 0, ?int $end = null): ?float
    {
        $end ??= $size;
        $pos = $start;
        while ($pos + 8 <= $end) {
            fseek($fh, $pos);
            $hdr = fread($fh, 8);
            if (strlen($hdr) < 8) {
                return null;
            }
            $len = unpack('N', substr($hdr, 0, 4))[1];
            $type = substr($hdr, 4, 4);
            $headerLen = 8;
            if ($len === 1) {
                $big = unpack('J', fread($fh, 8))[1];
                $len = $big;
                $headerLen = 16;
            } elseif ($len === 0) {
                $len = $end - $pos;
            }
            if ($len < $headerLen) {
                return null;
            }
            if ($type === 'moov') {
                return self::mp4($fh, $size, $pos + $headerLen, $pos + $len);
            }
            if ($type === 'mvhd') {
                $data = fread($fh, 32);
                $version = ord($data[0]);
                if ($version === 1) {
                    $timescale = unpack('N', substr($data, 20, 4))[1];
                    $duration = unpack('J', substr($data, 24, 8))[1];
                } else {
                    $timescale = unpack('N', substr($data, 12, 4))[1];
                    $duration = unpack('N', substr($data, 16, 4))[1];
                }

                return $timescale ? round($duration / $timescale, 3) : null;
            }
            $pos += $len;
        }

        return null;
    }

    /** MP3: Xing/Info frame count when present (VBR), else size ÷ bitrate of the first frame (CBR). */
    private static function mp3($fh, int $size): ?float
    {
        $start = 0;
        $id3 = fread($fh, 10);
        if (substr($id3, 0, 3) === 'ID3') {
            $b = array_map('ord', str_split(substr($id3, 6, 4)));
            $start = 10 + (($b[0] << 21) | ($b[1] << 14) | ($b[2] << 7) | $b[3]);
        }
        fseek($fh, $start);
        $buf = fread($fh, 4096);
        $i = 0;
        while ($i < strlen($buf) - 4 && ! (ord($buf[$i]) === 0xFF && (ord($buf[$i + 1]) & 0xE0) === 0xE0)) {
            $i++;
        }
        if ($i >= strlen($buf) - 4) {
            return null;
        }
        [$h1, $h2, $h3] = [ord($buf[$i + 1]), ord($buf[$i + 2]), ord($buf[$i + 3])];
        $version = ($h1 >> 3) & 3;            // 3 = MPEG1, 2 = MPEG2, 0 = MPEG2.5
        $layer = ($h1 >> 1) & 3;              // 1 = Layer III
        $mpeg1 = $version === 3;
        $rates = $mpeg1
            ? [0, 32, 40, 48, 56, 64, 80, 96, 112, 128, 160, 192, 224, 256, 320]
            : [0, 8, 16, 24, 32, 40, 48, 56, 64, 80, 96, 112, 128, 144, 160];
        $bitrate = ($rates[($h2 >> 4) & 15] ?? 0) * 1000;
        $sampleRates = [3 => [44100, 48000, 32000], 2 => [22050, 24000, 16000], 0 => [11025, 12000, 8000]];
        $sr = $sampleRates[$version][($h2 >> 2) & 3] ?? 0;
        if ($layer !== 1 || ! $bitrate || ! $sr) {
            return null;
        }
        $samplesPerFrame = $mpeg1 ? 1152 : 576;
        $mono = (($h3 >> 6) & 3) === 3;
        $side = $mpeg1 ? ($mono ? 17 : 32) : ($mono ? 9 : 17);
        $tag = substr($buf, $i + 4 + $side, 12);
        if (in_array(substr($tag, 0, 4), ['Xing', 'Info'], true) && (unpack('N', substr($tag, 4, 4))[1] & 1)) {
            return round(unpack('N', substr($tag, 8, 4))[1] * $samplesPerFrame / $sr, 3);
        }

        return round(($size - $start - $i) * 8 / $bitrate, 3);
    }

    private static function wav($fh): ?float
    {
        fseek($fh, 12);
        $byteRate = null;
        while (! feof($fh)) {
            $hdr = fread($fh, 8);
            if (strlen($hdr) < 8) {
                break;
            }
            $id = substr($hdr, 0, 4);
            $len = unpack('V', substr($hdr, 4, 4))[1];
            if ($id === 'fmt ') {
                $fmt = fread($fh, $len);
                $byteRate = unpack('V', substr($fmt, 8, 4))[1];
                continue;
            }
            if ($id === 'data') {
                return $byteRate ? round($len / $byteRate, 3) : null;
            }
            fseek($fh, $len + ($len % 2), SEEK_CUR);
        }

        return null;
    }

    /** EBML: walk EBML header → Segment children → Info → TimecodeScale (2AD7B1) and Duration (4489). */
    private static function ebml($fh, int $size): ?float
    {
        $buf = fread($fh, min($size, 2 * 1024 * 1024)); // Info is near the start
        $len = strlen($buf);
        $i = 0;
        [$id, $n] = self::elementId($buf, $i);       // EBML header
        $i += $n;
        [$sz, $n] = self::vint($buf, $i);
        $i += $n + $sz;
        [$id, $n] = self::elementId($buf, $i);       // Segment
        if ($id !== 0x18538067) {
            return null;
        }
        $i += $n;
        [, $n] = self::vint($buf, $i);
        $i += $n;
        while ($i < $len - 8) {
            [$id, $n] = self::elementId($buf, $i);
            $i += $n;
            [$sz, $n] = self::vint($buf, $i);
            $i += $n;
            if ($id === 0x1549A966) {
                return self::ebmlInfo(substr($buf, $i, $sz));
            }
            if ($id === 0x1F43B675) {
                return null; // reached clusters without Info
            }
            $i += $sz;
        }

        return null;
    }

    private static function ebmlInfo(string $info): ?float
    {
        $scale = 1000000;
        $duration = null;
        $i = 0;
        while ($i < strlen($info) - 2) {
            [$id, $n] = self::elementId($info, $i);
            $i += $n;
            [$len, $n] = self::vint($info, $i);
            $i += $n;
            $data = substr($info, $i, $len);
            if ($id === 0x2AD7B1) {
                $scale = 0;
                foreach (str_split($data) as $c) {
                    $scale = ($scale << 8) | ord($c);
                }
            } elseif ($id === 0x4489) {
                $duration = $len === 4 ? unpack('G', $data)[1] : ($len === 8 ? unpack('E', $data)[1] : null);
            }
            $i += $len;
        }

        return $duration !== null ? round($duration * $scale / 1e9, 3) : null;
    }

    private static function elementId(string $b, int $i): array
    {
        $first = ord($b[$i]);
        $len = $first >= 0x80 ? 1 : ($first >= 0x40 ? 2 : ($first >= 0x20 ? 3 : 4));
        $id = 0;
        for ($k = 0; $k < $len; $k++) {
            $id = ($id << 8) | ord($b[$i + $k]);
        }

        return [$id, $len];
    }

    private static function vint(string $b, int $i): array
    {
        $first = ord($b[$i]);
        $len = 1;
        $mask = 0x80;
        while ($len <= 8 && ! ($first & $mask)) {
            $mask >>= 1;
            $len++;
        }
        $value = $first & ($mask - 1);
        for ($k = 1; $k < $len; $k++) {
            $value = ($value << 8) | ord($b[$i + $k]);
        }

        return [$value, $len];
    }
}
