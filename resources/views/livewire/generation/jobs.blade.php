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
        <div class="panel stat"><b>{{ $totals['running'] }}</b><small>running or queued</small>@if ($totals['pending_cost'] > 0)<small class="muted">≈ {{ \App\Support\Coins::label($totals['pending_cost']) }} in progress</small>@endif</div>
        <div class="panel stat"><b>{{ $totals['completed'] }}</b><small>completed</small></div>
        <div class="panel stat"><b>{{ $totals['failed'] }}</b><small>failed</small></div>
        <div class="panel stat"><b>{{ \App\Support\Coins::label($totals['cost']) }}</b><small>estimated spend (completed)</small></div>
    </div>

    <div class="panel">
        <div class="row wrap">
            <label class="field">Status<select wire:model.live="status"><option value="">All</option>@foreach (\App\Models\AiGeneration::STATUSES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></label>
            <label class="field">Type<select wire:model.live="purpose"><option value="">All</option>@foreach (\App\Models\AiGeneration::PURPOSES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></label>
            <label class="field">Job ID<input type="search" wire:model.live.debounce.300ms="jobId" placeholder="JOB-202612-…"></label>
            <label class="field">Month<input type="month" wire:model.live="month"></label>
            <label class="field">Model<select wire:model.live="model"><option value="">All</option>@foreach ($models as $m)<option value="{{ $m }}">{{ \App\Support\ProviderText::model($m) }}</option>@endforeach</select></label>
        </div>
        @if ($canManage)
            <div class="row" style="gap:12px;flex-wrap:wrap;align-items:center">
                <label class="v141-toggle"><input type="checkbox" @checked($auto) wire:click="setAuto({{ $auto ? 'false' : 'true' }})"> Automatic deletion after 5 years (rolling, from creation)</label>
                <button type="button" wire:click="previewDeleteAll">Delete all project job history…</button>
            </div>
            @if ($deletePreview)
                <div class="resultcard" role="alertdialog" aria-label="Confirm delete all">
                    <b>Delete {{ $deletePreview['eligible'] }} history record(s) in {{ $project->title }}?</b>
                    <p class="muted">{{ $deletePreview['protected'] }} active or pending job(s) are protected and will be kept. Generated media, coin transactions and audit records are never deleted. Job IDs are not reused.</p>
                    <div class="toolbar"><button type="button" wire:click="$set('deletePreview', null)">Cancel</button><button type="button" class="primary" wire:click="deleteAll" @disabled(! $deletePreview['eligible'])>Delete {{ $deletePreview['eligible'] }} record(s)</button></div>
                </div>
            @endif
        @endif
        <p class="v141-muted">Grouped by creation month (UTC).</p>
        @forelse ($groups as $ym => $monthJobs)
            <h4 class="v141-month-head">{{ \Illuminate\Support\Carbon::createFromFormat('Y-m', $ym)->format('F Y') }} · {{ $monthJobs->count() }} job(s)</h4>
            @include('partials.ai-jobs', ['jobs' => $monthJobs, 'showSubject' => true])
        @empty
            @include('partials.ai-jobs', ['jobs' => collect(), 'showSubject' => true])
        @endforelse
        {{ $jobs->links() }}
    </div>
</div>
