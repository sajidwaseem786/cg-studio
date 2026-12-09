<div @if ($running) wire:poll.5s @endif>
    <div class="pagehead">
        <div>
            <div class="eyebrow">PROJECT / {{ strtoupper($project->title) }}</div>
            <h1>Job queue</h1>
            <p class="muted">Every AI job in this project — images, frames, video, voices and performance takes. Jobs run in the background; this page updates by itself while anything is running. Failed jobs keep their error and can be retried.</p>
        </div>
        <span class="pagebadge">Project workspace</span>
    </div>
    @include('partials.generation-nav')
    @if ($notice)<p class="note" role="status">{{ $notice }}</p>@endif

    <div class="stat-row">
        <div class="panel stat"><b>{{ $totals['running'] }}</b><small>running or queued</small>@if ($totals['pending_cost'] > 0)<small class="muted">≈ ${{ number_format($totals['pending_cost'], 2) }} in progress</small>@endif</div>
        <div class="panel stat"><b>{{ $totals['completed'] }}</b><small>completed</small></div>
        <div class="panel stat"><b>{{ $totals['failed'] }}</b><small>failed</small></div>
        <div class="panel stat"><b>${{ number_format($totals['cost'], 2) }}</b><small>estimated spend (completed)</small></div>
    </div>

    <div class="panel">
        <div class="row wrap">
            <label class="field">Status<select wire:model.live="status"><option value="">All</option>@foreach (\App\Models\AiGeneration::STATUSES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></label>
            <label class="field">Type<select wire:model.live="purpose"><option value="">All</option>@foreach (\App\Models\AiGeneration::PURPOSES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></label>
        </div>
        @include('partials.ai-jobs', ['jobs' => $jobs, 'showSubject' => true])
        {{ $jobs->links() }}
    </div>
</div>
