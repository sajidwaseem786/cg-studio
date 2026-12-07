<?php

namespace App\Support;

use App\Models\Project;

/**
 * Prompt wording for the project's "Visual approach" (Module 1 preset), so AI images and
 * videos follow it instead of always being photorealistic. No preset = cinematic realism.
 */
class VisualStyle
{
    /** key => [still frame lead, video lead, character reference finish] */
    private const STYLES = [
        'cinematic realism' => [
            'Photorealistic cinematic film still',
            'Cinematic live-action shot.',
            'photorealistic, sharp focus',
        ],
        'stylized illustration' => [
            'Stylized illustrated film frame, painterly shapes and a bold limited palette',
            'Stylized illustrated animation shot, painterly look, consistent art style throughout.',
            'stylized illustration, clean shapes, consistent art style',
        ],
        'film noir' => [
            'Black-and-white film noir still, hard shadows and high contrast',
            'Black-and-white film noir shot, hard low-key light, high contrast.',
            'black-and-white film noir look, high contrast, sharp focus',
        ],
        'handheld documentary' => [
            'Natural handheld documentary still, available light, realistic',
            'Handheld documentary shot, natural light, subtle camera shake, realistic.',
            'natural documentary photograph, realistic',
        ],
        'animated' => [
            'Frame from a high-quality 3D animated family feature film, soft rounded shapes, bright cheerful colours, expressive cartoon characters',
            '3D animated family feature film shot, soft rounded cartoon characters with expressive faces, bright cheerful colours, smooth animation.',
            '3D animated cartoon character design, soft rounded shapes, expressive face, bright colours, clean render',
        ],
    ];

    public static function key(Project $project): string
    {
        $name = mb_strtolower(trim((string) $project->visualApproach?->name));

        return $name === '' ? 'cinematic realism' : $name;
    }

    private static function pick(Project $project, int $i): ?string
    {
        return self::STYLES[self::key($project)][$i] ?? null;
    }

    /** Lead for a still frame, e.g. "Photorealistic cinematic film still". */
    public static function still(Project $project): string
    {
        return self::pick($project, 0) ?? 'Cinematic film still in the style "'.$project->visualApproach->name.'"';
    }

    /** Opening sentence of a video prompt. */
    public static function video(Project $project): string
    {
        return self::pick($project, 1) ?? 'Cinematic shot in the style "'.$project->visualApproach->name.'".';
    }

    /** Finish words for a character reference image. */
    public static function reference(Project $project): string
    {
        return self::pick($project, 2) ?? 'in the style "'.$project->visualApproach->name.'", sharp focus';
    }

    public static function isRealistic(Project $project): bool
    {
        return in_array(self::key($project), ['cinematic realism', 'handheld documentary'], true);
    }
}
