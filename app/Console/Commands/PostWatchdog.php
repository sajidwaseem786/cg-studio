<?php

namespace App\Console\Commands;

use App\Services\Post\UpscaleService;
use Illuminate\Console\Command;

/** Resumes upscale jobs whose worker stopped (scheduled every minute; safe to run by hand). */
class PostWatchdog extends Command
{
    protected $signature = 'cgstudio:post-watchdog';

    protected $description = 'Resume stuck upscale jobs (no progress for cgstudio.upscale.stale_minutes)';

    public function handle(UpscaleService $s): int
    {
        $n = $s->watchdog();
        $this->line($n ? "Checked {$n} stale upscale job(s)." : 'No stuck upscale jobs.');

        return self::SUCCESS;
    }
}
