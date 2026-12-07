<?php

namespace App\Services\Screenplay;

use App\Models\AssetVersion;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Smalot\PdfParser\Parser as PdfParser;
use Throwable;
use ZipArchive;

/**
 * Turns an uploaded screenplay file into plain text lines.
 * Indentation is kept where the format provides it (PDF positions, FDX
 * paragraph types) because the parser uses it to tell dialogue from action.
 */
class ScreenplayTextExtractor
{
    public const SUPPORTED = ['pdf', 'docx', 'fdx', 'fountain', 'txt', 'md'];

    public function extract(AssetVersion $version): string
    {
        $ext = strtolower($version->extension);
        if (! in_array($ext, self::SUPPORTED, true)) {
            throw new RuntimeException("“.{$ext}” files cannot be analysed. Please upload the screenplay as PDF, DOCX, FDX (Final Draft), Fountain or TXT.");
        }

        $bytes = Storage::disk($version->disk)->get($version->path);
        if ($bytes === null || $bytes === '') {
            throw new RuntimeException('The screenplay file is empty or missing from storage.');
        }

        $text = match ($ext) {
            'pdf' => $this->pdf($bytes),
            'docx' => $this->docx($bytes),
            'fdx' => $this->fdx($bytes),
            default => $this->plain($bytes),
        };

        $text = $this->normalize($text);
        if (mb_strlen(preg_replace('/\s+/', '', $text)) < 20) {
            throw new RuntimeException($ext === 'pdf'
                ? 'No readable text was found. This looks like a scanned (image-only) PDF, which needs OCR. OCR is not connected yet — upload a text-based PDF, DOCX, FDX or Fountain file.'
                : 'No readable screenplay text was found in this file.');
        }

        return $text;
    }

    private function plain(string $bytes): string
    {
        if (str_starts_with($bytes, "\xEF\xBB\xBF")) {
            $bytes = substr($bytes, 3);
        }
        if (! mb_check_encoding($bytes, 'UTF-8')) {
            $bytes = mb_convert_encoding($bytes, 'UTF-8', 'Windows-1252');
        }

        return $bytes;
    }

    /** Rebuild lines from text positions so indentation (dialogue vs action) survives. */
    private function pdf(string $bytes): string
    {
        try {
            $pdf = (new PdfParser)->parseContent($bytes);
        } catch (Throwable $e) {
            throw new RuntimeException('The PDF could not be read (it may be encrypted or damaged).');
        }

        $out = [];
        foreach ($pdf->getPages() as $page) {
            $items = [];
            foreach ($page->getDataTm() as [$tm, $text]) {
                if (trim($text) === '') {
                    continue;
                }
                $items[] = ['x' => (float) $tm[4], 'y' => (float) $tm[5], 't' => $text];
            }
            if (! $items) {
                continue;
            }
            // Group fragments into visual lines (same baseline), top to bottom.
            usort($items, fn ($a, $b) => [$b['y'], $a['x']] <=> [$a['y'], $b['x']]);
            $lines = [];
            foreach ($items as $it) {
                $last = $lines ? count($lines) - 1 : null;
                if ($last !== null && abs($lines[$last]['y'] - $it['y']) < 2.5) {
                    $lines[$last]['t'] .= (str_ends_with($lines[$last]['t'], ' ') ? '' : ' ').$it['t'];
                } else {
                    $lines[] = $it;
                }
            }
            $left = min(array_column($lines, 'x'));
            $gaps = [];
            for ($i = 1; $i < count($lines); $i++) {
                $gaps[] = $lines[$i - 1]['y'] - $lines[$i]['y'];
            }
            $gaps = array_filter($gaps, fn ($g) => $g > 3);
            $lineHeight = $gaps ? max(8, min($gaps)) : 12; // single line spacing = smallest baseline gap
            foreach ($lines as $i => $l) {
                if ($i > 0 && ($lines[$i - 1]['y'] - $l['y']) > $lineHeight * 1.5) {
                    $out[] = '';
                }
                $indent = (int) max(0, round(($l['x'] - $left) / 7.2)); // Courier 12pt ≈ 7.2pt per character
                $out[] = str_repeat(' ', $indent).trim($l['t']);
            }
            $out[] = '';
        }

        return implode("\n", $out);
    }

    private function docx(string $bytes): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'cgdocx');
        file_put_contents($tmp, $bytes);
        try {
            $zip = new ZipArchive;
            if ($zip->open($tmp) !== true || ($xml = $zip->getFromName('word/document.xml')) === false) {
                throw new RuntimeException('The Word document could not be opened.');
            }
            $zip->close();
        } finally {
            @unlink($tmp);
        }

        $dom = new \DOMDocument;
        @$dom->loadXML($xml, LIBXML_NONET);
        $xp = new \DOMXPath($dom);
        $xp->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
        $paragraphs = $xp->query('//w:body//w:p');
        $empty = 0;
        foreach ($paragraphs as $p) {
            $empty += trim($p->textContent) === '' ? 1 : 0;
        }
        // Writers who press Enter between blocks already have blank paragraphs; otherwise add separation ourselves.
        $synthBlanks = $empty === 0;
        $lines = [];
        foreach ($paragraphs as $p) {
            $text = '';
            foreach ($xp->query('.//w:t|.//w:tab|.//w:br', $p) as $node) {
                $text .= match ($node->localName) {
                    'tab' => "\t", 'br' => "\n", default => $node->textContent
                };
            }
            $indent = 0;
            if ($ind = $xp->query('./w:pPr/w:ind', $p)->item(0)) {
                $twips = (int) ($ind->getAttribute('w:left') ?: $ind->getAttribute('w:start'));
                $indent = (int) round($twips / 144); // 1440 twips per inch, ~10 chars per inch
            }
            $style = strtolower((string) $xp->evaluate('string(./w:pPr/w:pStyle/@w:val)', $p));
            $text = rtrim($text);
            if (str_contains($style, 'character') && $indent < 15) {
                $indent = 22;
            } elseif (str_contains($style, 'dialog') && $indent < 8) {
                $indent = 10;
            }
            $lines[] = $text === '' ? '' : str_repeat(' ', $indent).$text;
            $cueLike = $text !== '' && mb_strtoupper($text) === $text && str_word_count($text) <= 4 && ! preg_match('/^(INT|EXT)[\.\s]|TO:$/', trim($text));
            $parenLike = str_starts_with(trim($text), '(');
            if ($synthBlanks && ! $cueLike && ! $parenLike && ! str_contains($style, 'dialog') && ! str_contains($style, 'character') && ! str_contains($style, 'parenth')) {
                $lines[] = '';
            }
        }

        return implode("\n", $lines);
    }

    private function fdx(string $bytes): string
    {
        $xml = @simplexml_load_string($bytes, 'SimpleXMLElement', LIBXML_NONET);
        if (! $xml || ! isset($xml->Content)) {
            throw new RuntimeException('The Final Draft (.fdx) file could not be read.');
        }
        $lines = [];
        foreach ($xml->Content->Paragraph as $p) {
            $text = '';
            foreach ($p->Text as $t) {
                $text .= (string) $t;
            }
            $text = trim($text);
            switch ((string) $p['Type']) {
                case 'Scene Heading': $lines[] = '';
                    $lines[] = mb_strtoupper($text);
                    $lines[] = '';
                    break;
                case 'Character': $lines[] = '';
                    $lines[] = str_repeat(' ', 22).mb_strtoupper($text);
                    break;
                case 'Parenthetical': $lines[] = str_repeat(' ', 16).$text;
                    break;
                case 'Dialogue': $lines[] = str_repeat(' ', 10).$text;
                    break;
                case 'Transition': $lines[] = '';
                    $lines[] = str_repeat(' ', 40).mb_strtoupper($text);
                    $lines[] = '';
                    break;
                default: $lines[] = '';
                    $lines[] = $text;
            }
        }

        return implode("\n", $lines);
    }

    private function normalize(string $text): string
    {
        $text = str_replace(["\r\n", "\r", "\t", "\u{00A0}"], ["\n", "\n", '    ', ' '], $text);
        $lines = array_map('rtrim', explode("\n", $text));
        $out = [];
        foreach ($lines as $line) {
            $t = trim($line);
            // Drop page furniture: page numbers, (MORE), (CONT'D) continuation lines.
            if (preg_match('/^(\d{1,3}\.?|page \d+( of \d+)?|\(more\)|\(cont(\'|’)?d\)|cont(\'|’)?d)$/i', $t)) {
                continue;
            }
            if ($t === '' && end($out) === '') {
                continue;
            }
            $out[] = $line;
        }

        return trim(implode("\n", $out), "\n");
    }
}
