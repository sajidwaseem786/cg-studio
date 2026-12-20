<div @if ($active) wire:poll.5s @endif>
    <div class="pagehead">
        <div>
            <div class="eyebrow">PROJECT / {{ strtoupper($project->title) }}</div>
            <h1>Upscaling jobs</h1>
            <p class="muted">Each job is split into clips; {{ $concurrency }} clips are upscaled at a time in the background. A finished clip is saved immediately (checkpoint). Failed clips are retried automatically, then shown with their error — Resume sends only those again. This page updates by itself.</p>
        </div>
        <a class="btn primary" href="{{ route('post.upscale', $project) }}" wire:navigate>+ New upscale</a>
    </div>
    @include('partials.post-nav')
    @if ($notice)<p class="note" role="status">{{ $notice }}</p>@endif
    @error('jobs')<p class="error">{{ $message }}</p>@enderror

    @if ($jobs->isEmpty())
        <div class="empty-state panel"><h2>No upscaling yet</h2><p class="muted">Choose a beat, sequence, scene or the whole movie to upscale.</p><a class="btn primary" href="{{ route('post.upscale', $project) }}" wire:navigate>Choose scope →</a></div>
    @else
        <div class="upscale-jobs">
            <div class="panel job-list">
                @foreach ($jobs as $j)
                    <button type="button" wire:key="uj-{{ $j->id }}" @class(['job-row', 'on' => $current?->id === $j->id]) wire:click="$set('job', {{ $j->id }})">
                        <span class="row between"><b>#{{ $j->id }} · {{ $j->scope_label }}</b><span class="status up-{{ $j->status }}">{{ $j->statusLabel() }}</span></span>
                        <span class="meter"><i style="width: {{ $j->percent() }}%"></i></span>
                        <small class="muted">{{ $j->items_done }}/{{ $j->workTotal() }} done @if ($j->items_failed) · {{ $j->items_failed }} failed @endif · {{ $j->created_at->diffForHumans() }}</small>
                    </button>
                @endforeach
            </div>

            @if ($current)
                <div class="panel">
                    <div class="row between wrap">
                        <div>
                            <h3 style="margin:0">Upscale #{{ $current->id }} · {{ $current->scope_label }}</h3>
                            <small class="muted">{{ $current->scopeName() }} · {{ \App\Support\ProviderText::model($current->model) }} · {{ $current->settings['enhancer'] ?? '' }} → {{ $current->settings['target'] ?? '' }}p @if ($current->settings['fps'] ?? null)· {{ $current->settings['fps'] }} fps @endif · by {{ $current->user?->name }}</small>
                        </div>
                        <div class="row wrap">
                            @if ($current->isActive())<button type="button" wire:click="pause({{ $current->id }})">❚❚ Pause</button>@endif
                            @if ($current->status === 'paused' || ($current->isFinished() && $current->items_failed > 0))<button type="button" class="primary" wire:click="resume({{ $current->id }})">▶ {{ $current->status === 'paused' ? 'Resume' : 'Resume (send failed clips again)' }}</button>@endif
                            @if (! $current->isFinished())<button type="button" class="danger" wire:click="cancel({{ $current->id }})" wire:confirm="Cancel upscale #{{ $current->id }}? Finished clips are kept.">Cancel</button>
                                <button type="button" class="small" wire:click="nudge({{ $current->id }})" title="Check progress now">↻</button>@endif
                        </div>
                    </div>
                    @if ($current->settings['demo'] ?? false)<p class="note small-text"><span class="limited">DEMO</span> Simulated job from the demo data — nothing was sent for generation and nothing was charged. @if ($current->error){{ \App\Support\ProviderText::neutral($current->error) }}@endif</p>@endif
                    <div class="stat-row">
                        <div class="stat"><b>{{ $current->percent() }}%</b><small>processed · {{ $current->items_done }} of {{ $current->workTotal() }} clips upscaled</small></div>
                        <div class="stat"><b>{{ $current->items_failed }}</b><small>failed / cancelled</small></div>
                        <div class="stat"><b>{{ $current->items_skipped }}</b><small>skipped (no approved take…)</small></div>
                        <div class="stat"><b>{{ \App\Support\Coins::label($spent) }}</b><small>of est. {{ \App\Support\Coins::label($current->estimated_cost) }} · {{ gmdate($current->seconds_total >= 3600 ? 'H:i:s' : 'i:s', (int) $current->seconds_total) }} of video</small></div>
                    </div>
                    <div class="meter big"><i style="width: {{ $current->percent() }}%"></i></div>
                    <p class="small-text muted">Started {{ $current->started_at?->format('Y-m-d H:i') ?? '—' }} · last checkpoint {{ $current->heartbeat_at?->diffForHumans() ?? '—' }} @if ($current->finished_at)· finished {{ $current->finished_at->format('Y-m-d H:i') }}@endif</p>

                    <div class="row wrap">
                        <label class="field compact">Show<select wire:model.live="items"><option value="">All clips</option>@foreach (\App\Models\UpscaleItem::STATUSES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></label>
                    </div>
                    <div class="table-scroll">
                        <table class="table jobs">
                            <thead><tr><th>#</th><th>Clip</th><th>Take</th><th>Length</th><th>Factor</th><th>Status</th><th>Master</th><th>Est.</th></tr></thead>
                            <tbody>
                                @forelse ($itemRows as $it)
                                    <tr wire:key="ui-{{ $it->id }}">
                                        <td>{{ $it->position }}</td>
                                        <td>{{ $it->label }}</td>
                                        <td>{{ $it->sourceVersion ? 'v' . $it->sourceVersion->version : '—' }}</td>
                                        <td>{{ $it->duration_seconds ? number_format($it->duration_seconds, 1) . ' s' : '—' }}</td>
                                        <td>{{ $it->upscale_factor ? '×' . rtrim(rtrim(number_format($it->upscale_factor, 2), '0'), '.') : '—' }}</td>
                                        <td>
                                            <span class="status item-{{ $it->status }}">{{ $it->statusLabel() }}</span>
                                            @if ($it->status === 'running')<div class="meter indeterminate"><i></i></div><small class="muted">attempt {{ $it->attempts }} · {{ $it->generation?->status === 'submitted' ? 'in the AI queue' : 'upscaling' }}</small>@endif
                                            @if ($it->error)<p @class(['small-text', 'error' => $it->status === 'failed', 'muted' => $it->status !== 'failed'])>{{ \App\Support\ProviderText::neutral($it->error) }}</p>@endif
                                        </td>
                                        <td>@if ($it->resultVersion)<a href="{{ route('assets.show', [$project, $it->result_asset_id]) }}" wire:navigate>v{{ $it->resultVersion->version }}</a>@endif</td>
                                        <td class="nowrap">{{ $it->estimated_cost !== null ? \App\Support\Coins::label($it->estimated_cost) : '' }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="8" class="muted">No clips with this status.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        </div>
    @endif
</div>
