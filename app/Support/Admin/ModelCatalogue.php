<?php

namespace App\Support\Admin;

use App\Models\AiCatalogueModel;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * V1.41 AM-004 central model catalogue. Every configured model gets a catalogue entry (canonical id, routes,
 * inputs, constraints, eligibility, cost and coins). Admin changes are applied over the Studio configuration by
 * PriceBook::apply(), so an enabled compatible model appears in the relevant tools automatically and a disabled,
 * draft or retired model disappears. A model added in the catalogue (e.g. a Runware-only model) is injected
 * into its configuration group once it is enabled, active and its capabilities were verified.
 */
class ModelCatalogue
{
    public const CATEGORY = [
        'models' => 'image', 'fill_models' => 'image', 'video_models' => 'video', 'reference_video_models' => 'video', 'title_models' => 'video',
        'performance_models' => 'video', 'lipsync_models' => 'voice', 'voice_models' => 'voice', 'voice_providers' => 'voice', 'sts_models' => 'voice',
        'sound_models' => 'audio', 'upscale_models' => 'tool',
    ];

    public const CATEGORY_LABELS = ['image' => 'Images', 'video' => 'Videos', 'voice' => 'Voice & Dialogue', 'audio' => 'Sound & Audio', 'tool' => 'Other Tools'];

    public static function ready(): bool
    {
        try {
            return Schema::hasTable('ai_catalogue_models');
        } catch (\Throwable) {
            return false;
        }
    }

    /** Creates missing entries from the configuration (never overwrites admin edits). */
    public static function sync(): int
    {
        if (! self::ready()) {
            return 0;
        }
        $have = AiCatalogueModel::pluck('model_key')->all();
        $n = 0;
        foreach (PriceBook::catalogue() as $key => $m) {
            if (in_array($key, $have, true)) {
                continue;
            }
            AiCatalogueModel::create(self::fromConfig($key, $m['group'], $m['id'], $m['cfg']));
            $n++;
        }

        return $n;
    }

    public static function fromConfig(string $key, string $group, string $id, array $cfg): array
    {
        $category = self::CATEGORY[$group] ?? 'tool';
        $inputs = match ($group) {
            'models' => ! empty($cfg['needs_references']) ? ['text', 'reference_images'] : ['text'],
            'video_models' => ['text', 'start_frame', 'end_frame'],
            'fill_models' => ['text', 'mask'],
            'performance_models', 'lipsync_models', 'upscale_models', 'reference_video_models' => ['video'],
            'sts_models' => ['audio'],
            default => ['text'],
        };
        $outputs = match ($category) {
            'image' => ['image'], 'video' => ['video'], 'voice', 'audio' => ['audio'], default => ['video'],
        };
        $constraints = array_filter([
            'durations' => $cfg['durations'] ?? null,
            'requires_end_frame' => ($cfg['adapter'] ?? '') === 'veo' ? true : null,
            'max_references' => ! empty($cfg['needs_references']) ? (int) config('cgstudio.quick.max_references', 3) : null,
            'camera_motion' => $group === 'video_models' ? true : null,
            'max_seconds' => $cfg['max_seconds'] ?? null,
        ], fn ($v) => $v !== null);
        $price = isset($cfg['prices']) ? (is_numeric($p = reset($cfg['prices'])) ? (float) $p : null) : (is_numeric($cfg['price'] ?? null) ? (float) $cfg['price'] : null);

        return [
            'canonical_id' => 'cg.'.$category.'.'.Str::slug(str_replace(['/', '.'], '-', $id)),
            'model_key' => $key, 'label' => mb_substr((string) ($cfg['label'] ?? $id), 0, 150), 'category' => $category, 'lifecycle' => 'active',
            'enabled' => true, 'is_default' => false, 'primary_provider' => 'fal', 'primary_endpoint' => $id,
            'inputs' => $inputs, 'outputs' => $outputs, 'constraints' => $constraints ?: null,
            'preview' => mb_substr((string) ($cfg['help'] ?? ''), 0, 300) ?: null,
            'unit_cost' => $price, 'cost_unit' => $cfg['price_unit'] ?? null,
            // verified_at records the Runware route capability check (fal.ai routes come from the verified V1.40 configuration).
            'verified_at' => null, 'verified_note' => 'fal.ai route: model page (configuration, V1.40). Runware route: not verified.',
        ];
    }

    /** Applies catalogue state to the configured groups. Returns a fingerprint part for stale-quote detection. */
    public static function apply(array &$groups): string
    {
        if (! self::ready()) {
            return '';
        }
        $rows = AiCatalogueModel::all()->keyBy('model_key');
        foreach ($rows as $key => $row) {
            [$group, $id] = explode('|', $key, 2) + [1 => ''];
            if (! isset($groups[$group])) {
                continue;
            }
            if (! $row->usable()) {
                unset($groups[$group][$id]);

                continue;
            }
            $cfg = $groups[$group][$id] ?? self::injected($row);
            if (! empty($row->constraints['durations'])) {
                $cfg['durations'] = array_values(array_map('intval', $row->constraints['durations']));
            }
            if ($row->coins !== null) {
                $cfg['coins_per_unit'] = $row->coins;
            }
            $cfg['canonical_id'] = $row->canonical_id;
            $cfg['category'] = $row->category;
            $cfg['eligibility'] = $row->eligibility;
            $cfg['camera_motion'] = (bool) ($row->constraints['camera_motion'] ?? false);
            $cfg['requires_end_frame'] = (bool) ($row->constraints['requires_end_frame'] ?? false);
            $cfg['providers'] = array_column($row->routes(), 0);
            $groups[$group][$id] = $cfg;
        }

        return md5($rows->count().'|'.$rows->max('updated_at'));
    }

    /** Configuration for a model that exists only in the catalogue. */
    private static function injected(AiCatalogueModel $row): array
    {
        return array_filter([
            'label' => $row->label, 'help' => $row->preview, 'adapter' => $row->primary_provider === 'runware' ? 'runware' : 'kling',
            'needs_references' => in_array('reference_images', (array) $row->inputs, true),
            'durations' => $row->constraints['durations'] ?? null,
            'price' => $row->unit_cost, 'price_unit' => $row->cost_unit ?: 'request',
        ], fn ($v) => $v !== null);
    }

    /**
     * Models of a configuration group that the project tools can run. Runware only runs Quick Creation image and
     * video jobs (RunwareAdapter::supports), so a Runware-only model is left out of Characters, Shots and Storyboards.
     */
    public static function studio(string $group): array
    {
        return array_filter((array) config("cgstudio.ai.{$group}"), fn ($m) => empty($m['providers']) || in_array('fal', (array) $m['providers'], true));
    }

    /** Subscription eligibility (null / empty = every plan). */
    public static function eligible(?array $cfg, ?\App\Models\User $user): bool
    {
        $plans = $cfg['eligibility'] ?? null;
        if (! $plans || ! $user) {
            return true;
        }

        return in_array((string) $user->plan, array_map('strval', $plans), true);
    }
}
