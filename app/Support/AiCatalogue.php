<?php

namespace App\Support;

use App\Services\Generation\GenerationService;

/**
 * AI Generation Presets catalogue: the prototype's groups and tasks (V1.23 "ai21/cg23"),
 * each listing the fal.ai models CG Studio is actually connected to (config/cgstudio.php).
 * Tasks with no connected model are shown as not connected yet.
 */
class AiCatalogue
{
    // group => [icon, label, [task => [icon, label, config group|null, recommended model|null, where it is used]]]
    public const GROUPS = [
        'image' => ['▧', 'Images', [
            'image' => ['▧', 'Image creation', 'models', 'fal-ai/flux-2-pro', 'Character design from text'],
            'character' => ['♙', 'Character identity', 'models', 'fal-ai/flux-2-pro/edit', 'Assignments & Assets → character → Generate'],
            'environment' => ['◇', 'Environment & props', 'models', 'fal-ai/flux-2-pro/edit', 'Production assets (to confirm)'],
            'prop' => ['◇', 'Prop creation', 'models', 'fal-ai/flux-2-pro/edit', 'Production assets (to confirm)'],
            'board' => ['▦', 'Storyboard', 'models', 'fal-ai/flux-2-pro/edit', 'Storyboard & Animatic → panel → AI sketch'],
            'frame' => ['▧', 'Start / end frames', 'models', 'fal-ai/flux-2-pro/edit', 'Final Shot Image'],
            'imageup' => ['⬈', 'Image upscaling', null, null, null],
            'remove' => ['◐', 'Background removal', null, null, null],
        ]],
        'video' => ['▶', 'Videos', [
            'video' => ['▷', 'Video creation', 'title_models', 'fal-ai/veo3.1/fast', 'Finishing → animated titles'],
            'final' => ['🎬', 'Final video', 'video_models', null, 'Final Video → shot video'],
            'bridge' => ['⇄', 'Bridge & cutaway', 'video_models', null, 'Sequence Continuity → bridge video'],
            'performance' => ['♟', 'Motion transfer', 'performance_models', null, 'Final Video → performance'],
            'lip' => ['◉', 'Lip synchronization', null, null, null],
            'videoup' => ['⬈', 'Video upscaling', 'upscale_models', null, 'Delivery → upscale'],
        ]],
        'voice' => ['🎙', 'Voice & dialogue', [
            'voice' => ['♫', 'Voice design', 'voice_models', null, 'Dialogue & Performance → character voices'],
            'dialogue' => ['🎙', 'Dialogue voice', 'voice_models', null, 'Final Video → dialogue lines'],
        ]],
        'sound' => ['≋', 'Sound & audio', [
            'sound' => ['♬', 'Sound effects / ambience', null, null, null],
            'refine' => ['≈', 'AI audio refinement', null, null, null],
        ]],
        'music' => ['♫', 'Music', ['music' => ['♪', 'Music', null, null, null]]],
        '3d' => ['◇', '3D & worlds', []],
        'analysis' => ['⌕', 'Analysis & text', []],
        'training' => ['⚙', 'Model training', []],
        'other' => ['⋯', 'Other tools', []],
    ];

    public static function task(string $task): ?array
    {
        foreach (self::GROUPS as $g) {
            if (isset($g[2][$task])) {
                return $g[2][$task];
            }
        }

        return null;
    }

    /** Connected models for a task: id => config. */
    public static function models(string $task): array
    {
        $t = self::task($task);

        return $t && $t[2] ? GenerationService::models($t[2]) : [];
    }

    public static function recommended(string $task): ?string
    {
        $models = self::models($task);
        // Admin Panel "Recommendations" can set a different default per task.
        $rec = \App\Support\Admin\Platform::get('recommendations')[$task] ?? (self::task($task)[3] ?? null);

        return $rec && isset($models[$rec]) ? $rec : array_key_first($models);
    }

    /** "4 coins / megapixel" or "from 2 coins / second". V1.41 AM-013: filmmakers see CG Coins only, never provider USD. */
    public static function price(array $m): string
    {
        $unit = ['megapixel' => 'megapixel', 'second' => 'second', '1k_chars' => '1,000 characters'][$m['price_unit'] ?? ''] ?? ($m['price_unit'] ?? 'run');
        if (isset($m['coins_per_unit'])) {
            return \App\Support\Coins::labelCoins((int) $m['coins_per_unit']).' / '.$unit;
        }
        if (isset($m['price'])) {
            return \App\Support\Coins::label((float) $m['price']).' / '.$unit;
        }
        if (! empty($m['prices'])) {
            return 'from '.\App\Support\Coins::label(min(array_map('floatval', $m['prices']))).' / '.$unit;
        }

        return 'Quote required';
    }

    /** Company behind a model id, for the card caption. */
    public static function maker(string $id): string
    {
        return match (true) {
            str_contains($id, 'flux') => 'Black Forest Labs',
            str_contains($id, 'kling') => 'Kuaishou',
            str_contains($id, 'veo') => 'Google',
            str_contains($id, 'minimax') => 'MiniMax',
            str_contains($id, 'elevenlabs') => 'ElevenLabs',
            str_contains($id, 'topaz') => 'Topaz Labs',
            str_contains($id, 'wan') => 'Alibaba',
            default => 'fal.ai',
        };
    }
}
