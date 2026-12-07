<?php

namespace App\Jobs;

use App\Models\ScreenplayAnalysis;
use App\Services\Screenplay\ScreenplayAnalysisService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class AnalyzeScreenplay implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(public int $analysisId) {}

    public function handle(ScreenplayAnalysisService $service): void
    {
        if ($analysis = ScreenplayAnalysis::find($this->analysisId)) {
            $service->run($analysis);
        }
    }

    public function failed(?\Throwable $e): void
    {
        ScreenplayAnalysis::whereKey($this->analysisId)->whereIn('status', ['queued', 'processing'])
            ->update(['status' => 'failed', 'progress' => 100, 'error' => 'The background job stopped unexpectedly. Please retry.']);
    }
}
