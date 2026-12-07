<?php

namespace App\Services\Ai;

use App\Models\Asset;
use App\Models\AssetVersion;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use RuntimeException;

/**
 * Turns a stored file into something fal.ai can read. Stored files are private, so (config cgstudio.ai.media_input):
 * - fal_storage (default): uploaded once to fal.ai file storage with the company key; the URL is reused for a day;
 * - data_uri: embedded in the request (small files only);
 * - signed_url: a temporary signed link to this app (requires the app to be reachable from the internet).
 */
class MediaInputs
{
    public function __construct(private FalClient $fal) {}

    public function for(Asset|AssetVersion $file): string
    {
        $v = $file instanceof Asset ? $file->currentVersion : $file;
        if (! $v) {
            throw new RuntimeException('A referenced file has no stored version.');
        }

        return match (config('cgstudio.ai.media_input')) {
            'signed_url' => URL::temporarySignedRoute('assets.signed', now()->addHours(6), ['version' => $v->id]),
            'data_uri' => $this->dataUri($v),
            default => Cache::remember("fal-file:{$v->id}:".($v->checksum_sha256 ?: $v->size_bytes), now()->addDay(),
                fn () => $this->fal->upload(Storage::disk($v->disk)->get($v->path), $v->mime_type ?: 'application/octet-stream', $this->fileName($v))),
        };
    }

    private function dataUri(AssetVersion $v): string
    {
        $limit = (int) config('cgstudio.ai.max_inline_mb', 20) * 1024 * 1024;
        if ($v->size_bytes > $limit) {
            throw new RuntimeException("“{$v->original_filename}” is too large to send inline (over ".config('cgstudio.ai.max_inline_mb').' MB). Use CGSTUDIO_AI_MEDIA_INPUT=fal_storage.');
        }

        return 'data:'.($v->mime_type ?: 'application/octet-stream').';base64,'.base64_encode(Storage::disk($v->disk)->get($v->path));
    }

    /** A neutral file name (no project or person names leave this app). */
    private function fileName(AssetVersion $v): string
    {
        return 'cgstudio-'.$v->id.'.'.($v->extension ?: pathinfo((string) $v->original_filename, PATHINFO_EXTENSION) ?: 'bin');
    }
}
