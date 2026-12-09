<?php

namespace App\Http\Controllers;

use App\Models\LibraryPreset;
use Illuminate\Support\Facades\Storage;

/** Streams a preset's reference media to users who can see the preset. */
class PresetMediaController extends Controller
{
    public function show(LibraryPreset $preset, string $kind)
    {
        abort_unless(LibraryPreset::visibleTo(auth()->id())->whereKey($preset->id)->exists(), 404);
        $path = $preset->media[$kind] ?? null;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return response()->file(Storage::disk('local')->path($path));
    }
}
