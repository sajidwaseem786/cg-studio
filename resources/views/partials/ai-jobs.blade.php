{{-- Job list with progress, cost and retry / cancel. Expects $jobs; the component must have retry($id) and cancel($id). --}}
<div class="table-scroll">
    <table class="table jobs">
        <thead><tr><th>Job</th><th>What</th><th>Model</th><th>Status</th><th>Coins</th><th>Started</th><th></th></tr></thead>
        <tbody>
            @forelse ($jobs as $j)
                <tr wire:key="job-{{ $j->id }}">
                    <td class="nowrap"><b class="v141-mono">{{ $j->display_id ?? '#'.$j->id }}</b>@if ($j->attempt > 1)<br><small class="muted">attempt {{ $j->attempt }} · retry of {{ $j->retryOf?->display_id ?? '#'.$j->retry_of_id }}</small>@endif</td>
                    <td>{{ $j->purposeLabel() }}@if (! empty($showSubject))<br><small class="muted">{{ $j->subjectLabel ?? '' }}</small>@endif</td>
                    <td class="small-text mono">{{ \App\Support\ProviderText::model($j->model) }}</td>
                    <td>
                        <span class="status gen-{{ $j->status }}">{{ $j->statusLabel() }}</span>
                        @if ($j->isRunning())
                            <div class="meter indeterminate"><i></i></div>
                            <small class="muted">{{ ($j->params['queue_position'] ?? null) !== null ? 'In queue, position ' . $j->params['queue_position'] : ($j->status === 'running' ? 'Generating… ' . $j->polls . ' checks' : 'Waiting to start') }}</small>
                        @endif
                        @if ($j->error)<p class="error small-text">{{ \App\Support\ProviderText::neutral($j->error) }}</p>@endif
                    </td>
                    <td class="nowrap">{{ $j->coins !== null ? \App\Support\Coins::labelCoins((int) $j->coins) : ($j->estimated_cost === null ? '—' : \App\Support\Coins::label($j->estimated_cost)) }}</td>
                    <td class="small-text muted nowrap">{{ $j->created_at->diffForHumans() }}@if ($j->finished_at)<br>took {{ $j->created_at->diffInSeconds($j->finished_at) }} s @endif</td>
                    <td class="nowrap">
                        @if ($j->canRetry())<button type="button" class="small" wire:click="retry({{ $j->id }})">↻ Retry</button>@endif
                        @if ($j->isRunning())<button type="button" class="small danger" wire:click="cancel({{ $j->id }})" wire:confirm="Cancel job #{{ $j->id }}?">Cancel</button>@endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="muted">No generation jobs yet.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@error('jobs')<p class="error">{{ $message }}</p>@enderror
