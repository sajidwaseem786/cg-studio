<?php

namespace App\Livewire\Admin;

use App\Models\AiGeneration;
use App\Services\Ai\FalClient;
use App\Services\Generation\GenerationService;
use App\Support\Admin\Audit;

class Jobs extends AdminPage
{
    protected string $page = 'jobs';

    /** Stop an in-progress job (never retried automatically; provider cost of a started job may still apply). */
    public function stop(): void
    {
        $this->authorizeWrite();
        $reason = $this->requireReason();
        $job = AiGeneration::findOrFail((int) $this->subject);
        if (! $job->isRunning()) {
            $this->addError('reason', 'This job is no longer in progress.');

            return;
        }
        app(GenerationService::class)->cancel($job, app(FalClient::class));
        $job->update(['error' => 'Stopped by administrator: '.$reason]);
        Audit::log('Generation job stopped', 'JOB-'.$job->id, $reason, ['status' => [$job->getOriginal('status'), 'cancelled']]);
        $this->done('JOB-'.$job->id.' stopped. Reconcile provider usage before any retry.');
    }

    protected function with(): array
    {
        $jobs = AiGeneration::with('project:id,title')->latest('id')->limit(300)->get()
            ->filter(fn ($j) => $this->matches('JOB-'.$j->id, (string) $j->project?->title, $j->purposeLabel(), (string) $j->model, $j->statusLabel()));

        return ['jobs' => $jobs, 'inspect' => $this->dialog === 'inspect' ? AiGeneration::with('project:id,title', 'user:id,name')->find((int) $this->subject) : null];
    }
}
