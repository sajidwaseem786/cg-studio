<div>
    <p class="eyebrow">PROJECT / {{ strtoupper($project->title) }}</p>
    <div class="pagehead">
        <div>
            <h1>Scenes &amp; Shots</h1>
            <p class="muted">Plan every shot: purpose, camera, lens, movement, start and end frames, lighting and exposure. The storyboard stays visible while you work.</p>
        </div>
        <div class="row head-actions">
            <a class="btn" href="{{ route('shots.bridges', $project) }}" wire:navigate title="Optional: plan a short shot that links two sequences">⇄ Bridge shots <span class="muted">(optional)</span></a>
        </div>
    </div>
    <div class="steps-row" aria-label="Workflow">
        <span>1 · Shot list from storyboard</span><span>2 · Camera &amp; lens</span><span>3 · Start &amp; end frames</span><span>4 · Camera path · lighting · exposure</span><span>5 · Approve shot</span><span>6 · Generation (Module 6)</span>
    </div>
    @if ($notice)<p class="note" role="status">{{ $notice }}</p>@endif

    <div class="stat-row">
        <div class="panel stat"><b>{{ $shots->count() }}</b><small>shots</small></div>
        <div class="panel stat"><b>{{ $shots->where('status', 'approved')->count() }}</b><small>approved</small></div>
        <div class="panel stat"><b>{{ $shots->filter->framesApproved()->count() }}</b><small>with both frames approved</small></div>
        <div class="panel stat"><b>{{ rtrim(rtrim(number_format($shots->sum('duration_seconds'), 1), '0'), '.') ?: 0 }} s</b><small>planned running time</small></div>
    </div>

    @if ($boards->isNotEmpty() && ($waiting > 0 || $shots->isEmpty()))
        <div class="panel import-panel">
            <div class="row between wrap">
                <div>
                    <h4 style="margin:0">▦ Create shots from storyboards</h4>
                    <p class="muted small-text">{{ $waiting }} storyboard {{ $waiting === 1 ? 'panel has' : 'panels have' }} no shot yet. Each new shot copies the panel’s framing, angle, movement, action and duration, and gets a starting lens, camera path and lighting you can change.</p>
                    <label class="check"><input type="checkbox" wire:model="includeUnapproved"> Include storyboards that are not approved yet</label>
                </div>
                <button type="button" class="primary" wire:click="import" wire:loading.attr="disabled">Create shots</button>
            </div>
            @error('import')<p class="error">{{ $message }}</p>@enderror
        </div>
    @elseif ($boards->isEmpty())
        <div class="panel"><p class="muted small-text">No storyboards yet. Shots are normally created from an approved storyboard — <a href="{{ route('storyboards.index', $project) }}" wire:navigate>go to Storyboards</a> — or add them by hand below.</p></div>
    @endif

    @forelse ($groups as $boardId => $sceneGroups)
        @php($board = $boards->firstWhere('id', (int) $boardId))
        <section class="sequence-block" wire:key="seq-{{ $boardId }}">
            <div class="row between wrap sequence-head">
                <h2>{{ $board?->name ?? 'Shots added by hand' }}</h2>
                @if ($board)<a class="small-link" href="{{ route('storyboards.board', [$project, $board]) }}" wire:navigate>▦ Open storyboard</a>@endif
            </div>
            @foreach ($sceneGroups as $num => $list)
                @php($scene = $list->first()->scene)
                <div class="scene-board" wire:key="seq-{{ $boardId }}-sc-{{ $num }}">
                    <div class="row between wrap scene-board-head">
                        <div class="scene-head">
                            <span class="scene-code">{{ $list->first()->sceneCode() }}</span>
                            <div><b>{{ $scene?->heading ?? ($list->first()->location ?: 'Scene ' . $num) }}</b><small class="muted">{{ $list->count() }} shots · ≈ {{ rtrim(rtrim(number_format($list->sum('duration_seconds'), 1), '0'), '.') }} s</small></div>
                        </div>
                        <button type="button" class="small" wire:click="renumber('{{ $num }}')" title="Number this scene’s shots 1, 2, 3… in order">⇅ Renumber shots</button>
                    </div>
                    <div class="shot-list">
                        @foreach ($list as $shot)
                            @php($thumb = $shot->startFrame?->currentVersion ?? $shot->panel?->asset?->currentVersion)
                            <div class="shot-row" wire:key="shot-{{ $shot->id }}">
                                <a href="{{ route('shots.show', [$project, $shot]) }}" wire:navigate class="shot-thumb">
                                    @if ($thumb)<img src="{{ route('assets.file', $thumb) }}" alt="" loading="lazy">@else<span>{{ $shot->shotCode() }}</span>@endif
                                    @if (! $shot->startFrame && $shot->panel?->asset)<i class="thumb-tag">storyboard</i>@endif
                                </a>
                                <div class="shot-main">
                                    <a href="{{ route('shots.show', [$project, $shot]) }}" wire:navigate class="shot-title"><b>{{ $shot->code() }}</b> · {{ $shot->purpose ?: 'No purpose yet' }}</a>
                                    <small class="muted">{{ $shot->cameraSummary() }} · {{ rtrim(rtrim(number_format($shot->duration_seconds, 1), '0'), '.') }}s @if ($shot->subject)· {{ $shot->subject }}@endif</small>
                                    <p class="sb-action">{{ \Illuminate\Support\Str::limit($shot->action, 140) ?: '—' }}</p>
                                </div>
                                <div class="shot-frames" title="Start and end frame status">
                                    @foreach (\App\Models\Shot::FRAMES as $w => $label)
                                        @php($f = $shot->frame($w))
                                        <span class="frame-dot fd-{{ $f?->status ?? 'none' }}">{{ $w === 'start' ? 'Start' : 'End' }} · {{ $f ? (\App\Models\Asset::STATUSES[$f->status] ?? $f->status) : 'missing' }}</span>
                                    @endforeach
                                </div>
                                <span class="status status-{{ $shot->status }}">{{ $shot->statusLabel() }}</span>
                                <div class="row sb-tools">
                                    <button type="button" class="small" wire:click="move({{ $shot->id }}, -1)" aria-label="Move earlier">‹</button>
                                    <button type="button" class="small" wire:click="move({{ $shot->id }}, 1)" aria-label="Move later">›</button>
                                    <button type="button" class="small" wire:click="duplicate({{ $shot->id }})" title="Duplicate">⧉</button>
                                    <a class="btn small" href="{{ route('shots.show', [$project, $shot]) }}" wire:navigate>Open</a>
                                    <button type="button" class="small danger" wire:click="remove({{ $shot->id }})" wire:confirm="Delete shot {{ $shot->code() }}? Its frames stay in the Asset Library.">×</button>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </section>
    @empty
        <div class="empty-state panel"><h2>No shots yet</h2><p class="muted">Create shots from your storyboards above, or add a shot by hand below.</p></div>
    @endforelse

    <form wire:submit="add" class="panel">
        <h4>＋ Add a shot by hand</h4>
        <div class="grid2 tight">
            <label class="field">Scene
                @if ($scenes->isNotEmpty())
                    <select wire:model="newScene">@foreach ($scenes as $sc)<option value="{{ $sc->number }}">{{ $sc->code() }} · {{ \Illuminate\Support\Str::limit($sc->heading, 50) }}</option>@endforeach</select>
                @else
                    <input type="text" wire:model="newScene" maxlength="10" placeholder="e.g. 1">
                @endif
                @error('newScene')<span class="error">{{ $message }}</span>@enderror
            </label>
            <label class="field">Sequence (optional)
                <select wire:model="newSequence"><option value="">None</option>@foreach ($boards as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select>
            </label>
        </div>
        <button type="submit">Add shot</button>
    </form>
</div>
