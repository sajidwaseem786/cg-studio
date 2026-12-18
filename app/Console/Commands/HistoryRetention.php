<?php

namespace App\Console\Commands;

use App\Models\HistoryPreference;
use App\Models\Project;
use App\Models\User;
use App\Services\History\HistoryService;
use Illuminate\Console\Command;

/** V1.41 AM-017 rolling retention worker (scheduled daily). --dry-run reports counts without deleting. */
class HistoryRetention extends Command
{
    protected $signature = 'cgstudio:history-retention {--dry-run}';

    protected $description = 'Delete job history records older than five calendar years where automatic deletion is ON';

    public function handle(HistoryService $h): int
    {
        $total = 0;
        $cutoff = now()->utc()->subYearsNoOverflow((int) config('cgstudio.history.retention_years', 5));
        foreach (User::whereNull('suspended_at')->cursor() as $user) {
            $scopes = [null];
            foreach (Project::where('user_id', $user->id)->where('kind', '!=', 'quick')->pluck('id') as $pid) {
                $scopes[] = Project::find($pid);
            }
            foreach ($scopes as $project) {
                if ($this->option('dry-run')) {
                    $total += $h->autoDelete($user, $project)
                        ? $h->query($user, $project)->where('created_at', '<', $cutoff)->whereIn('status', HistoryService::TERMINAL)->get()->reject(fn ($g) => HistoryService::protected($g))->count()
                        : 0;
                } else {
                    $total += $h->retain($user, $project);
                }
            }
        }
        $this->info(($this->option('dry-run') ? 'Eligible' : 'Deleted').": {$total} history record(s). Media, coin transactions and audit records are never deleted.");

        return self::SUCCESS;
    }
}
