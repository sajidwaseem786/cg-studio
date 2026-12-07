<?php

namespace App\Jobs;

use App\Models\UpscaleJob;
use App\Services\Post\UpscaleService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Short step that moves an upscale job forward (send next clips, settle finished ones, finish the job). */
class AdvanceUpscaleJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public int $jobId) {}

    public function handle(UpscaleService $s): void
    {
        if ($job = UpscaleJob::find($this->jobId)) {
            $s->advance($job);
        }
    }
}
