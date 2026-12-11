<?php

namespace App\Services\Review;

use App\Models\FrameAnnotation;

/**
 * I10 Intelligent Visual Annotation (ports the V1.40 prototype's vdTools / vdDraft / vdPrompt / vdMaskSpec).
 * Marks live in a 1000x600 viewBox; the removal mask is derived ONLY from Square X ("erase") marks:
 * white 255 = remove, black 0 = preserve, rendered at the exact source image size.
 */
class Annotations
{
    public const W = 1000;

    public const H = 600;

    public const MAX_MARKS = 50;

    public const TOOLS = [
        'camera' => 'Camera viewpoint (circle X + arrow)',
        'perspective' => 'Perspective / depth arrow',
        'light' => 'Lighting direction arrow',
        'highlight' => 'Highlight error region',
        'erase' => '☒ Square X — Erase / Remove Object',
        'movement' => 'Movement direction',
        'alignment' => 'Alignment guide',
        'region' => 'Region instruction',
        'freehand' => 'Freehand sketch',
        'note' => 'Point note',
        'eraser' => 'Annotation eraser',
    ];

    private const PHRASES = [
        'camera' => 'Move the camera viewpoint from the circle-X position toward the arrow direction; adjust geometry, depth and background visibility',
        'perspective' => 'Adjust perspective, geometry, depth and background visibility in the indicated direction',
        'light' => 'Adjust the lighting direction following the arrow; maintain physically coherent shadows',
        'highlight' => 'Correct the highlighted error region',
        'erase' => 'Remove the object or element inside the Square X region and reconstruct the missing background naturally, preserving perspective, geometry, textures, lighting and shadows',
        'movement' => 'Move the marked subject along the indicated direction',
        'alignment' => 'Align the marked elements along the indicated guide',
        'region' => 'Apply the instruction only within the marked region',
        'freehand' => 'Interpret the sketched correction path',
        'note' => 'Apply the point-specific correction',
    ];

    public const PRESERVE = 'Preserve approved character identity, wardrobe and environmental continuity, and all unaffected approved elements. Omit all annotation symbols, arrows, circles, crosses, highlights and labels from the generated image.';

    /** Validate and clamp marks coming from the browser. Drops anything malformed. */
    public static function clean(array $marks): array
    {
        $out = [];
        foreach (array_slice($marks, 0, self::MAX_MARKS) as $m) {
            $kind = $m['kind'] ?? null;
            if (! is_array($m) || ! isset(self::PHRASES[$kind])) {
                continue;
            }
            $c = fn ($v, $max) => (int) round(max(0, min($max, (float) ($v ?? 0))));
            $mark = ['kind' => $kind, 'x' => $c($m['x'] ?? 0, self::W), 'y' => $c($m['y'] ?? 0, self::H), 'x2' => $c($m['x2'] ?? 0, self::W), 'y2' => $c($m['y2'] ?? 0, self::H),
                'note' => mb_substr(trim((string) ($m['note'] ?? '')), 0, 300)];
            if (in_array($kind, ['erase', 'highlight', 'region'], true) && (abs($mark['x2'] - $mark['x']) < 6 || abs($mark['y2'] - $mark['y']) < 6)) {
                continue; // empty regions are rejected
            }
            if ($kind === 'freehand') {
                $mark['points'] = collect(array_slice((array) ($m['points'] ?? []), 0, 500))
                    ->map(fn ($p) => ['x' => $c($p['x'] ?? 0, self::W), 'y' => $c($p['y'] ?? 0, self::H)])->values()->all();
            }
            $out[] = $mark;
        }

        return $out;
    }

    private static function pos(array $m): string
    {
        return sprintf('(%.1f%%, %.1f%%) to (%.1f%%, %.1f%%)', $m['x'] / 10, $m['y'] / 6, $m['x2'] / 10, $m['y2'] / 6);
    }

    public static function eraseText(array $marks): string
    {
        return collect($marks)->where('kind', 'erase')->map(fn ($m) => sprintf(
            'Remove the object inside the Square X region (%.1f%%, %.1f%%) to (%.1f%%, %.1f%%). Reconstruct the background naturally with consistent perspective, geometry, textures, lighting and shadows. Preserve unaffected elements; omit the Square X and all annotation symbols.',
            min($m['x'], $m['x2']) / 10, min($m['y'], $m['y2']) / 6, max($m['x'], $m['x2']) / 10, max($m['y'], $m['y2']) / 6))->implode("\n");
    }

    /** Automatic correction instructions (preview / restore). */
    public static function draft(array $marks, array $findings = [], string $notes = ''): string
    {
        $phrases = collect($marks)->map(fn ($m) => self::PHRASES[$m['kind']].' '.self::pos($m).($m['note'] ? ': '.$m['note'] : '').'.');
        $rejects = collect($findings)->filter(fn ($f) => ($f['status'] ?? '') === 'Reject')
            ->map(fn ($f, $k) => 'Correct '.mb_strtolower($k).': '.(($f['reason'] ?? '') ?: 'match the approved instructions').'.');

        return collect(['Use the released Director Vision and approved reference assets as the highest priority.'])
            ->merge($phrases)->merge($rejects->values())->push(trim($notes))->push(self::PRESERVE)
            ->filter(fn ($x) => $x !== '')->implode("\n");
    }

    /** Submitted prompt: an edited prose keeps the mandatory Square X and preservation instructions. */
    public static function prompt(FrameAnnotation $a): string
    {
        if ($a->prompt_edit === null) {
            return self::draft($a->marks, $a->findings ?? [], (string) $a->notes);
        }
        $erase = self::eraseText($a->marks);

        return trim($a->prompt_edit.($erase !== '' ? "\n".$erase : '')."\nPreserve approved character identity, wardrobe and environmental continuity. Approved references take priority. Omit all annotation symbols from the output.");
    }

    /** cg-removal-mask-v1 spec, or null when there is no Square X. */
    public static function maskSpec(FrameAnnotation $a): ?array
    {
        $regions = collect($a->marks)->where('kind', 'erase')->map(fn ($m) => [
            'x' => min($m['x'], $m['x2']) / self::W, 'y' => min($m['y'], $m['y2']) / self::H,
            'width' => abs($m['x2'] - $m['x']) / self::W, 'height' => abs($m['y2'] - $m['y']) / self::H,
        ])->values()->all();
        if (! $regions) {
            return null;
        }

        return ['schema' => 'cg-removal-mask-v1', 'sourceAssetId' => $a->asset_id, 'sourceVersionId' => $a->asset_version_id,
            'coordinateSpace' => 'normalized-source', 'polarity' => 'white-remove-black-preserve',
            'width' => $a->source_width, 'height' => $a->source_height, 'demo' => false, 'regions' => $regions];
    }

    /** Rasterise the removal mask PNG at source resolution (floor left/top, ceil right/bottom, clamp). */
    public static function maskPng(FrameAnnotation $a): string
    {
        $spec = self::maskSpec($a);
        $w = (int) ($spec['width'] ?? 0);
        $h = (int) ($spec['height'] ?? 0);
        if (! $spec || $w < 1 || $h < 1) {
            throw new \RuntimeException('Source dimensions unavailable.');
        }
        if ($w > 8192 || $h > 8192 || $w * $h > 32000000) {
            throw new \RuntimeException('Mask is too large (8192 px per side / 32 MP maximum).');
        }
        $img = imagecreatetruecolor($w, $h);
        imagefill($img, 0, 0, imagecolorallocate($img, 0, 0, 0));
        $white = imagecolorallocate($img, 255, 255, 255);
        foreach ($spec['regions'] as $r) {
            $x = (int) floor($r['x'] * $w);
            $y = (int) floor($r['y'] * $h);
            $x2 = min($w, (int) ceil(($r['x'] + $r['width']) * $w));
            $y2 = min($h, (int) ceil(($r['y'] + $r['height']) * $h));
            if ($x2 > $x && $y2 > $y) {
                imagefilledrectangle($img, $x, $y, $x2 - 1, $y2 - 1, $white);
            }
        }
        ob_start();
        imagepng($img);
        imagedestroy($img);

        return (string) ob_get_clean();
    }

    /** Which review finding a mark sets to Reject (prototype rule). */
    public static function findingFor(string $kind): string
    {
        return match ($kind) {
            'light' => 'Lighting',
            'camera', 'perspective', 'alignment' => 'Camera',
            default => 'Quality',
        };
    }
}
