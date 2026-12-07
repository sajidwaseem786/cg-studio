<div @if ($running) wire:poll.10s @endif>
    <p class="eyebrow">PROJECT / {{ strtoupper($project->title) }}</p>
    <div class="pagehead">
        <div>
            <h1>Generation</h1>
            <p class="muted">Turn approved shots into video: start &amp; end frames, camera path and lighting go in; video takes, dialogue audio and performance-driven takes come out — each saved to the right folder with its prompt, model, settings and references.</p>
        </div>
    </div>
    @include('partials.generation-nav')

    <div class="stat-row">
        <div class="panel stat"><b>{{ $shots->filter->readyForVideo()->count() }} / {{ $shots->count() }}</b><small>shots ready for video</small></div>
        <div class="panel stat"><b>{{ $shots->filter(fn ($s) => $s->videoAsset)->count() }}</b><small>shots with a video take</small></div>
        <div class="panel stat"><b>{{ $running }}</b><small>jobs running</small>@if ($failed)<small class="error">{{ $failed }} failed — <a href="{{ route('generation.jobs', [$project, 'status' => 'failed']) }}" wire:navigate>see</a></small>@endif</div>
        <div class="panel stat"><b>${{ number_format($spent, 2) }}</b><small>estimated spend (finished jobs)</small></div>
    </div>

    <div class="panel">
        <h4 style="margin-top:0">Shots</h4>
        <p class="muted small-text">A shot can be sent to video generation when the shot is <b>approved</b> and both its <b>start and end frames are approved</b> (Scenes &amp; Shots). Audio and performance capture can be prepared at any time.</p>
        <div class="table-scroll">
            <table class="table gen-shots">
                <thead><tr><th>Shot</th><th class="col-frames">Frames</th><th>Ready</th><th>Video take</th><th>Audio tracks</th><th></th></tr></thead>
                <tbody>
                    @forelse ($shots as $s)
                        @php($tracks = $s->audioTracks)
                        <tr wire:key="gs-{{ $s->id }}">
                            <td><b>{{ $s->code() }}</b><br><small class="muted">{{ $s->storyboard?->name }} · {{ \Illuminate\Support\Str::limit($s->purpose ?: $s->action, 50) }}</small></td>
                            <td class="nowrap col-frames">
                                <div class="row tight">
                                    @foreach (['start' => $s->startFrame, 'end' => $s->endFrame] as $which => $f)
                                        <span class="frame-card mini" title="{{ ucfirst($which) }} frame: {{ $f ? \App\Models\Asset::STATUSES[$f->status] : 'missing' }}">
                                            @if ($f?->currentVersion)<img src="{{ route('assets.file', $f->currentVersion) }}" alt="" loading="lazy">@else<i>—</i>@endif
                                            <small class="status-dot status-{{ $f?->status ?? 'none' }}"></small>
                                        </span>
                                    @endforeach
                                </div>
                            </td>
                            <td>
                                @if ($s->readyForVideo())<span class="status status-approved">Ready</span>
                                @elseif ($s->status !== 'approved')<span class="muted small-text">Shot {{ strtolower($s->statusLabel()) }}</span>
                                @else<span class="muted small-text">Frames not approved</span>@endif
                            </td>
                            <td>
                                @if ($s->videoAsset)
                                    <span class="status status-{{ $s->videoAsset->status }}">{{ \App\Models\Asset::STATUSES[$s->videoAsset->status] }}</span>
                                    <small class="muted">v{{ $s->videoAsset->currentVersion?->version }}</small>
                                @else<span class="muted small-text">None yet</span>@endif
                            </td>
                            <td class="small-text">
                                @if ($tracks->isEmpty())<span class="muted">—</span>
                                @else {{ $tracks->filter(fn ($t) => $t->asset)->count() }} / {{ $tracks->count() }} with audio
                                    <br><small class="muted">{{ $tracks->pluck('character_name')->implode(', ') }}</small>@endif
                            </td>
                            <td class="nowrap"><a class="btn small {{ $s->readyForVideo() ? 'primary' : '' }}" href="{{ route('generation.shot', [$project, $s]) }}" wire:navigate>Open →</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="6">
                            <p class="muted" style="margin-top:0">Nothing to generate yet: this project has no shots. Generation works on approved shots, which come from the earlier steps:</p>
                            @php($steps = [
                                ['Screenplay analysed and approved', (bool) $project->approvedAnalysis, route('screenplay.index', $project)],
                                ['Characters created', $project->characters()->exists(), route('characters.index', $project)],
                                ['Storyboard made', $project->storyboards()->exists(), route('storyboards.index', $project)],
                                ['Shots planned, with start & end frames approved', false, route('shots.index', $project)],
                            ])
                            @php($next = collect($steps)->search(fn ($st) => ! $st[1]))
                            <ol class="checklist vertical">
                                @foreach ($steps as $i => [$label, $done, $url])
                                    <li class="{{ $done ? 'ok' : '' }}">{{ $done ? '✓' : ($i === $next ? '→' : '○') }}
                                        @if ($i === $next)<a href="{{ $url }}" wire:navigate><b>{{ $label }}</b></a> <span class="muted small-text">— next step</span>@else{{ $label }}@endif</li>
                                @endforeach
                            </ol>
                        </td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <details class="panel">
        <summary><b>AI models &amp; prices</b> <span class="muted small-text">— {{ $prices->where('priced', true)->count() }} of {{ $prices->count() }} models have a price</span></summary>
        <p class="muted small-text">Cost is shown before every generation. A model without a confirmed price can’t be run until the company sets it (environment variables <code>FAL_PRICE_*</code>).</p>
        <ul class="checklist vertical">
            @foreach ($prices as $p)
                <li class="{{ $p['priced'] ? 'ok' : '' }}">{{ $p['priced'] ? '✓' : '○' }} {{ $p['label'] }} <span class="muted small-text">{{ $p['priced'] ? 'price set' : 'no price set' }}</span></li>
            @endforeach
        </ul>
    </details>
</div>
