<?php

namespace App\Http\Controllers;

use App\Models\AssetVersion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use League\Flysystem\Local\LocalFilesystemAdapter;

class AssetFileController extends Controller
{
    /** Streams a stored asset version inline (preview) or as a download with its generated filename. */
    public function __invoke(Request $request, AssetVersion $version)
    {
        $version->load('asset.project');
        abort_unless($request->user()->can('view', $version->asset->project), 404);
        // I12: original voice-training recordings are confidential — only the uploader and the project owner may open them.
        if ($version->asset->context === 'voice_training') {
            abort_unless(in_array($request->user()->id, [$version->asset->user_id, $version->asset->project->user_id], true), 403);
        }

        $disk = Storage::disk($version->disk);
        abort_unless($disk->exists($version->path), 404);

        return $this->send($version, $request->boolean('download') ? 'attachment' : 'inline');
    }

    /** Temporary signed link used only to hand a file to the AI provider (no login; expires). */
    public function signed(AssetVersion $version)
    {
        $disk = Storage::disk($version->disk);
        abort_unless($disk->exists($version->path), 404);

        return $this->send($version, 'inline');
    }

    /**
     * Local files go out as a BinaryFileResponse, which answers HTTP Range requests (206):
     * browsers need that to seek in video/audio previews. Other disks fall back to a stream.
     */
    private function send(AssetVersion $version, string $disposition)
    {
        $disk = Storage::disk($version->disk);
        $headers = ['Content-Type' => $version->mime_type ?: 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff'];

        if ($disk->getAdapter() instanceof LocalFilesystemAdapter) {
            return response()->file($disk->path($version->path), $headers)
                ->setContentDisposition($disposition, $version->generatedFilename(), Str::ascii($version->generatedFilename()) ?: 'file');
        }

        return $disk->response($version->path, $version->generatedFilename(), $headers, $disposition);
    }
}
