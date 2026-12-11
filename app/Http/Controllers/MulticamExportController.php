<?php

namespace App\Http\Controllers;

use App\Models\AssetVersion;
use App\Models\MulticamSetup;
use App\Models\Project;
use Illuminate\Support\Facades\Gate;

/** Multi-camera manifest (JSON) or edit decision list (CSV) for manual relinking in DaVinci Resolve. */
class MulticamExportController extends Controller
{
    public function __invoke(Project $project, MulticamSetup $setup, string $format)
    {
        Gate::authorize('view', $project);
        abort_unless($setup->project_id === $project->id, 404);
        $shot = $setup->shot_id ? \App\Models\Shot::find($setup->shot_id) : null;
        $files = collect($setup->cameras)->map(function ($c, $i) use ($setup) {
            $v = $i === 0 ? AssetVersion::find($setup->master_version_id) : ($c['take_asset_id'] ? AssetVersion::where('asset_id', $c['take_asset_id'])->orderByDesc('version')->first() : null);

            return ['camera' => chr(65 + $i), 'name' => $c['name'], 'file' => $v?->generatedFilename(), 'version' => $v?->version, 'angle' => $c['angle'], 'lens_mm' => $c['lens'],
                'size' => $c['size'], 'movement' => $c['movement'], 'master_revision' => $i === 0 ? $setup->master_revision : $c['master_revision']];
        });
        $tc = fn ($t) => sprintf('%02d:%02d:%02d:%02d', 0, intdiv((int) $t, 60), (int) $t % 60, (int) round(($t - floor($t)) * $setup->fps) % $setup->fps);
        $base = 'CG_Studio_Multicam_'.preg_replace('/\W+/', '_', $shot?->code() ?? 'shot');
        if ($format === 'csv') {
            $rows = [['cut', 'record_in', 'record_out', 'camera', 'file']];
            $cuts = $setup->cuts ?: [['t' => 0, 'camera' => 0]];
            foreach ($cuts as $i => $c) {
                $out = $cuts[$i + 1]['t'] ?? $setup->duration;
                $rows[] = [$i + 1, $tc($c['t']), $tc($out), chr(65 + $c['camera']), $files[$c['camera']]['file'] ?? ''];
            }
            $csv = collect($rows)->map(fn ($r) => implode(',', array_map(fn ($v) => '"'.str_replace('"', '""', (string) $v).'"', $r)))->implode("\n");

            return response($csv, 200, ['Content-Type' => 'text/csv', 'Content-Disposition' => "attachment; filename=\"{$base}.csv\""]);
        }

        return response()->json([
            'schema' => 'cgstudio.multicam.v1', 'project' => $project->title, 'shot' => $shot?->code(), 'fps' => $setup->fps, 'duration' => $setup->duration,
            'start_timecode' => '00:00:00:00', 'master_locked' => $setup->master_locked, 'master_revision' => $setup->master_revision,
            'cuts_reviewed' => $setup->cuts_reviewed, 'cameras' => $files, 'cuts' => $setup->cuts ?? [],
            'note' => 'Manual relink manifest; not a native Resolve multicam clip or a rendered film.',
        ], 200, ['Content-Disposition' => "attachment; filename=\"{$base}.json\""], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
