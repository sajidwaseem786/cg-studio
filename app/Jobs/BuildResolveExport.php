<?php

namespace App\Jobs;

use App\Models\ResolveExport;
use App\Services\Post\ResolveExporter;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;
use Throwable;

/** Builds a DaVinci Resolve package in the background (large movies take a while to zip). */
class BuildResolveExport implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(public int $exportId) {}

    public function handle(ResolveExporter $exporter): void
    {
        $export = ResolveExport::find($this->exportId);
        if (! $export || $export->status === 'ready') {
            return;
        }
        try {
            $exporter->build($export);
        } catch (Throwable $e) {
            report($e);
            $export->update(['status' => 'failed', 'error' => Str::limit($e->getMessage(), 500, ''), 'finished_at' => now()]);
        }
    }
}
