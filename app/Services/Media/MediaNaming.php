<?php

namespace App\Services\Media;

use App\Models\Asset;
use App\Models\AssetVersion;
use App\Models\User;
use App\Support\MediaDuration;
use Illuminate\Support\Facades\Storage;

/**
 * V1.41 AM-012 naming and AM-006 metadata.
 *  - Project media: automatic name from the applicable production hierarchy, e.g. TLH_SC03_SH005_V01.mp4 (prefix = initials of the project title)
 *    (only levels that exist are used; the model has no episodes or sequences yet, so those tokens are omitted).
 *  - Quick Creation media: user-defined personal prefix (Account → pre-name), e.g. HARBOUR_CHAR_0003_V01.png.
 *  - Asset-type tokens CHAR / LOC / OBJ / SB / SF / EF / DLG / SFX / MUSIC / WORLD where applicable.
 * The original file name and the stable asset id are always kept; an approved asset is never renamed.
 */
class MediaNaming
{
    public const TOKENS = ['CHAR', 'LOC', 'OBJ', 'SB', 'SF', 'EF', 'DLG', 'SFX', 'MUSIC', 'WORLD'];

    public static function token(Asset $a): ?string
    {
        $hay = strtolower(implode(' ', array_filter([(string) $a->context, implode(' ', (array) $a->tags), (string) $a->title])));
        foreach ([
            'start frame' => 'SF', 'start_frame' => 'SF', 'end frame' => 'EF', 'end_frame' => 'EF', 'character' => 'CHAR', 'environment' => 'LOC',
            'location' => 'LOC', 'prop' => 'OBJ', 'object' => 'OBJ', 'storyboard' => 'SB', 'dialogue' => 'DLG', 'voice' => 'DLG', 'sfx' => 'SFX',
            'music' => 'MUSIC', 'world' => 'WORLD',
        ] as $needle => $token) {
            if (str_contains($hay, $needle)) {
                return $token;
            }
        }

        return null;
    }

    public static function clean(?string $s, int $max = 24): string
    {
        return mb_substr(strtoupper(trim(preg_replace('/[^A-Za-z0-9]+/', '_', (string) $s), '_')), 0, $max);
    }

    /** Names a new asset once (never an approved one, never a second time). */
    public function nameNew(Asset $asset, ?User $user = null): void
    {
        if ($asset->display_name || $asset->approved_version_id) {
            return;
        }
        $asset->loadMissing('project');
        $p = $asset->project;
        if (! $p) {
            return;
        }
        $token = self::token($asset);
        if ($p->isQuick()) {
            $owner = $user ?? $p->user;
            $prefix = self::clean($owner?->quick_prefix) ?: 'QC';
            $seq = Asset::where('project_id', $p->id)->whereNotNull('display_name')->count() + 1;
            $base = implode('_', array_filter([$prefix, $token, str_pad((string) $seq, 4, '0', STR_PAD_LEFT)]));
        } else {
            $parts = array_filter([$p->productionCode(), $token,
                $asset->scene_ref ? self::ref($asset->scene_ref, 'SC') : null, $asset->shot_ref ? self::ref($asset->shot_ref, 'SH') : null]);
            if (! $asset->scene_ref && ! $asset->shot_ref) {
                $parts[] = config("cgstudio.asset_types.{$asset->type}.code", 'FILE').str_pad((string) (Asset::where('project_id', $p->id)->whereNotNull('display_name')->count() + 1), 4, '0', STR_PAD_LEFT);
            }
            $base = implode('_', $parts);
        }
        $name = $base;
        for ($n = 2; Asset::where('project_id', $p->id)->where('display_name', $name)->exists(); $n++) {
            $name = $base.'-'.$n;
        }
        $asset->forceFill(['display_name' => mb_substr($name, 0, 180)])->saveQuietly();
    }

    private static function ref(string $ref, string $prefix): string
    {
        $r = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $ref));

        return str_starts_with($r, $prefix) ? $r : $prefix.$r;
    }

    /** "TLH_SC03_SH005_V02.mp4" for a version; falls back to the generated file name. */
    public static function display(Asset $asset, ?AssetVersion $v = null): string
    {
        $v ??= $asset->currentVersion;
        if (! $asset->display_name) {
            return $v ? $v->generatedFilename() : ($asset->base_name ?: $asset->title);
        }

        return $asset->display_name.($v ? '_V'.str_pad((string) $v->version, 2, '0', STR_PAD_LEFT).'.'.$v->extension : '');
    }

    /** Measures what can be measured; unknown values stay null (never invented). */
    public static function probe(AssetVersion $v): void
    {
        try {
            $path = Storage::disk($v->disk)->path($v->path);
        } catch (\Throwable) {
            return;
        }
        if (! is_file($path)) {
            return;
        }
        $meta = [];
        if (str_starts_with((string) $v->mime_type, 'image/') && ($size = @getimagesize($path))) {
            $meta = ['width' => $size[0], 'height' => $size[1]];
        } elseif (str_starts_with((string) $v->mime_type, 'video/') || str_starts_with((string) $v->mime_type, 'audio/')) {
            $sec = MediaDuration::seconds($path, (string) $v->extension);
            if ($sec !== null) {
                $meta['duration_seconds'] = round($sec, 3);
            }
        }
        if ($meta) {
            $v->forceFill($meta)->saveQuietly();
        }
    }
}
