<?php

namespace App\Support\Admin;

use App\Models\ModelOverride;
use App\Models\PriceRevision;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

/**
 * Applies the Admin Panel's model availability and versioned prices to the Studio's model configuration,
 * once per request (AppServiceProvider::boot). Every generator reads config('cgstudio...'), so a disabled
 * model disappears from the Studio and a price revision is used by every quote from its effective date.
 * A revision with no price ("unknown") removes the price, which blocks paid generation (no free fallback).
 * Internal provider prices are only shown in the Admin Panel.
 */
class PriceBook
{
    /** group => [config path, admin category] */
    public const GROUPS = [
        'models' => ['cgstudio.ai.models', 'Images'],
        'fill_models' => ['cgstudio.ai.fill_models', 'Images'],
        'video_models' => ['cgstudio.ai.video_models', 'Videos'],
        'reference_video_models' => ['cgstudio.ai.reference_video_models', 'Videos'],
        'title_models' => ['cgstudio.ai.title_models', 'Videos'],
        'performance_models' => ['cgstudio.ai.performance_models', 'Videos'],
        'lipsync_models' => ['cgstudio.ai.lipsync_models', 'Voice & Dialogue'],
        'voice_models' => ['cgstudio.ai.voice_models', 'Voice & Dialogue'],
        'voice_providers' => ['cgstudio.voice_studio.providers', 'Voice & Dialogue'],
        'sts_models' => ['cgstudio.voice_studio.sts_models', 'Voice & Dialogue'],
        'sound_models' => ['cgstudio.ai.sound_models', 'Sound & Audio'],
        'upscale_models' => ['cgstudio.ai.upscale_models', 'Other Tools'],
        'text_models' => ['cgstudio.ai.text_models', 'Other Tools'], // V1.43 writing assistant
    ];

    private static ?array $original = null;

    private static string $fingerprint = '';

    /** Every configured model as the admin sees it: key => [group, id, cfg (original), category]. */
    public static function catalogue(): array
    {
        $out = [];
        foreach (self::GROUPS as $group => [$path, $category]) {
            foreach ((array) (self::$original[$group] ?? config($path, [])) as $id => $cfg) {
                if (is_array($cfg)) {
                    $out[$group.'|'.$id] = ['group' => $group, 'id' => $id, 'cfg' => $cfg, 'category' => $category];
                }
            }
        }

        return $out;
    }

    /** Called once per application boot: remembers the configured values, then applies admin changes. */
    public static function boot(): void
    {
        self::reset();
        self::apply();
    }

    public static function apply(): void
    {
        try {
            if (! Schema::hasTable('price_revisions')) {
                return;
            }
        } catch (\Throwable) {
            return;
        }
        // Keep the configured (code / .env) values so the admin can always see and restore them.
        if (self::$original === null) {
            self::$original = [];
            foreach (self::GROUPS as $group => [$path]) {
                self::$original[$group] = (array) config($path, []);
            }
        }
        $disabled = ModelOverride::where('status', 'disabled')->pluck('model_key')->all();
        $revisions = self::effective();
        $all = [];
        foreach (self::GROUPS as $group => [$path]) {
            $models = self::$original[$group];
            foreach ($models as $id => $cfg) {
                $key = $group.'|'.$id;
                if (in_array($key, $disabled, true)) {
                    unset($models[$id]);

                    continue;
                }
                foreach ($revisions[$key] ?? [] as $variant => $rev) {
                    if ($variant !== '' && isset($cfg['prices'])) {
                        $models[$id]['prices'][$variant] = $rev->new_price;
                    } elseif (isset($cfg['prices']) && $variant === '') {
                        $models[$id]['prices'] = array_map(fn () => $rev->new_price, $cfg['prices']);
                    } else {
                        $models[$id]['price'] = $rev->new_price;
                    }
                }
            }
            $all[$group] = $models;
        }
        $catalogue = ModelCatalogue::apply($all); // V1.41 AM-004
        foreach (self::GROUPS as $group => [$path]) {
            config([$path => $all[$group]]);
        }
        self::$fingerprint = md5(json_encode([$disabled, collect($revisions)->map(fn ($v) => collect($v)->map->id)->all(), $catalogue]));
    }

    /** Latest revision in effect now, per model and variant: key => [variant => PriceRevision]. */
    public static function effective(?Carbon $at = null): array
    {
        $out = [];
        foreach (PriceRevision::where('effective_at', '<=', $at ?? now())->orderBy('effective_at')->orderBy('id')->get() as $r) {
            $out[$r->model_key][(string) $r->variant] = $r;
        }

        return $out;
    }

    /** Changes when an admin price or availability change takes effect (stale quote detection). */
    public static function fingerprint(): string
    {
        return self::$fingerprint;
    }

    /** The configured price of a model before admin revisions (for the revision log's "previous"). */
    public static function current(string $key, ?string $variant = null): ?float
    {
        [$group, $id] = explode('|', $key, 2) + [1 => ''];
        $path = self::GROUPS[$group][0] ?? null;
        $cfg = $path ? (config($path)[$id] ?? (self::$original[$group][$id] ?? null)) : null;
        if (! $cfg) {
            return null;
        }
        $p = isset($cfg['prices']) ? ($cfg['prices'][$variant ?? ''] ?? reset($cfg['prices'])) : ($cfg['price'] ?? null);

        return is_numeric($p) ? (float) $p : null;
    }

    /** Admin-only price text of a model configuration (USD provider price), e.g. "0.15 / second". */
    public static function describe(array $cfg): string
    {
        $unit = $cfg['price_unit'] ?? 'request';
        if (isset($cfg['prices']) && is_array($cfg['prices'])) {
            return collect($cfg['prices'])->map(fn ($v, $k) => $k.': '.($v === null ? 'unknown' : $v))->implode(' · ').' / '.$unit;
        }
        if (! array_key_exists('price', $cfg)) {
            return 'Not set';
        }

        return $cfg['price'] === null ? 'Unknown' : $cfg['price'].' / '.$unit;
    }

    /** Variants a revision may target ('' = whole model). */
    public static function variants(array $cfg): array
    {
        return isset($cfg['prices']) && is_array($cfg['prices']) ? array_map('strval', array_keys($cfg['prices'])) : [];
    }

    public static function reset(): void
    {
        self::$original = null;
        self::$fingerprint = '';
    }
}
