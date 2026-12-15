<div>
<div x-data="{ seek(t) { const v = $refs.player; if (v) { v.currentTime = t; v.play().catch(function () {}); } }, now() { const v = $refs.player; return v ? v.currentTime.toFixed(2) : ''; } }">
    <div class="pagehead">
        <div>
            <div class="eyebrow">PROJECT / {{ strtoupper($project->title) }} / REVIEW</div>
            <h1>{{ $m instanceof \App\Models\Shot ? $m->code() : 'Bridge · ' . $m->label() }}</h1>
            <p class="muted">{{ $m instanceof \App\Models\Shot ? $m->action : $m->notes }}</p>
        </div>
        <div class="row">
            @if ($prev)<a class="btn" href="{{ $prev }}" wire:navigate>← Previous</a>@endif
            @if ($position)<span class="muted small-text">{{ $position[0] }} / {{ $position[1] }}</span>@endif
            @if ($next)<a class="btn" href="{{ $next }}" wire:navigate>Next →</a>@endif
        </div>
    </div>
    <x-cgux-bar />
    @include('partials.post-nav')
    @if ($notice)<p class="note" role="status">{{ $notice }}</p>@endif

    @if (! $asset)
        <div class="empty-state panel"><h2>No take yet</h2><p class="muted">Generate or upload a take first.</p><a class="btn primary" href="{{ \App\Services\Post\ReviewService::regenerateUrl($m) }}" wire:navigate>Make a take →</a></div>
    @else
        <div class="review-layout">
            <div>
                <div class="panel">
                    <div class="row between wrap">
                        <h4 style="margin:0">Take v{{ $shown?->version }} @if ($shown?->id === $asset->current_version_id)<span class="chip">Current</span>@endif @if ($shown?->id === $asset->approved_version_id)<span class="status status-approved">Approved take</span>@endif</h4>
                        @include('partials.status-chip', ['status' => $asset->status])
                    </div>
                    @if ($shown)<video x-ref="player" class="take-player" controls preload="metadata" src="{{ route('assets.file', $shown) }}" wire:key="player-{{ $shown->id }}"></video>@endif
                    <p class="small-text muted">{{ $shown?->note }}</p>
                    @if ($shown && $shown->id !== $asset->current_version_id)
                        <p class="note small-text">You are watching an older take. Decisions apply to the current take — <button type="button" class="small" wire:click="makeCurrent">make v{{ $shown->version }} current</button></p>
                    @endif

                    <label class="field">Decision note (optional)<input type="text" wire:model="decisionNote" maxlength="2000" placeholder="Why — kept in the review history"></label>
                    <div class="row wrap">
                        <button type="button" class="primary" wire:click="decide('approved')">✓ Approve take</button>
                        <button type="button" class="danger" wire:click="decide('rejected')">✕ Reject</button>
                        @if ($asset->status !== 'under_review')<button type="button" wire:click="decide('under_review')">Back to review</button>@endif
                        <button type="button" wire:click="regenerate">↻ Regenerate…</button>
                    </div>
                    @error('decision')<p class="error">{{ $message }}</p>@enderror
                    <p class="muted small-text">Approving pins this take: it is what gets upscaled and exported. A newer take never replaces it until it is approved.</p>
                </div>

                <h3 class="section-title">Takes</h3>
                <div class="take-strip">
                    @foreach ($asset->versions as $v)
                        <button type="button" wire:key="tv-{{ $v->id }}" @class(['take-chip', 'on' => $v->id === $shown?->id]) wire:click="showVersion({{ $v->id }})">
                            <b>v{{ $v->version }}</b>
                            @if ($v->id === $asset->approved_version_id)<span class="status status-approved">approved</span>@elseif ($v->id === $asset->current_version_id)<span class="chip">current</span>@endif
                            <small class="muted">{{ $v->generation ? \Illuminate\Support\Str::after($v->generation->model, 'fal-ai/') : 'upload' }} · {{ $v->created_at->format('M j H:i') }}</small>
                        </button>
                    @endforeach
                </div>
                @if ($shot && ($dlg = $shot->audioTracks()->with(['asset.currentVersion', 'character'])->get()->filter(fn ($t) => trim((string) $t->text) !== '' || $t->asset_id))->isNotEmpty())
                    {{-- I12 / I11: dialogue review per speaker. Correcting dialogue regenerates the audio line only, never the whole video. --}}
                    <div class="panel">
                        <h4 style="margin-top:0">Dialogue audio · {{ $dlg->count() }} line(s)</h4>
                        @foreach ($dlg as $t)
                            <div class="row wrap" style="align-items:center">
                                <b>{{ \Illuminate\Support\Str::title(mb_strtolower((string) $t->character_name)) }}</b>
                                <small class="muted">{{ \Illuminate\Support\Str::limit($t->text, 70) }} · {{ $t->asset ? (\App\Models\Asset::STATUSES[$t->asset->status] ?? $t->asset->status) : 'no audio yet' }}{{ ! empty($t->effectiveVoice()['label']) ? ' · ♪ '.$t->effectiveVoice()['label'] : '' }}</small>
                            </div>
                            @if ($t->asset?->currentVersion)<audio src="{{ route('assets.file', $t->asset->currentVersion) }}" controls preload="none" style="width:100%"></audio>@endif
                        @endforeach
                        <div class="row wrap">
                            <a class="btn small" href="{{ route('dialogue.studio', [$project, $shot]) }}" wire:navigate>Review speakers, change performance, regenerate a line or request targeted lip sync</a>
                            <a class="btn small" href="{{ route('generation.shot', [$project, $shot, 'tab' => 'audio']) }}" wire:navigate>Audio &amp; voices</a>
                        </div>
                        <small class="muted">Regenerating dialogue creates a new audio version only — the approved video is not regenerated. Lip sync is a separate, quoted request that creates a new pending take.</small>
                    </div>
                @endif
            </div>

            <aside class="panel">
                <h4 style="margin-top:0">Notes</h4>
                <form wire:submit="addComment" class="stack">
                    <textarea wire:model="body" rows="3" maxlength="2000" placeholder="What should change? e.g. the goose enters too early"></textarea>
                    @error('body')<p class="error">{{ $message }}</p>@enderror
                    <div class="row wrap">
                        <label class="field compact">At (s)<input type="number" step="0.01" min="0" wire:model="timecode" style="width:90px"></label>
                        <button type="button" class="small" x-on:click="$wire.set('timecode', now())">⏱ Use player time</button>
                        <label class="field compact">Type<select wire:model="kind"><option value="comment">Comment</option><option value="changes">Changes requested</option><option value="regenerate">Regenerate requested</option></select></label>
                    </div>
                    <button type="submit" class="primary">Add note</button>
                </form>
                <ul class="review-notes">
                    @forelse ($comments as $c)
                        <li wire:key="c-{{ $c->id }}" @class(['resolved' => $c->resolved_at, 'decision' => in_array($c->kind, ['approved', 'rejected'], true)])>
                            <div class="row between">
                                <span><span class="chip kind-{{ $c->kind }}">{{ $c->kindLabel() }}</span>
                                    @if ($c->timecode())<button type="button" class="link small-text" x-on:click="seek({{ $c->timecode_seconds }})">▶ {{ $c->timecode() }}</button>@endif</span>
                                <small class="muted">v{{ $c->version?->version ?? '?' }} · {{ $c->created_at->diffForHumans() }}</small>
                            </div>
                            @if ($c->body)<p>{{ $c->body }}</p>@endif
                            <small class="muted">{{ $c->user?->name }}</small>
                            @if (! in_array($c->kind, ['approved', 'rejected'], true))
                                <button type="button" class="link small-text" wire:click="resolveComment({{ $c->id }}, {{ $c->resolved_at ? 'false' : 'true' }})">{{ $c->resolved_at ? 'Reopen' : '✓ Resolve' }}</button>
                            @endif
                        </li>
                    @empty
                        <li class="muted small-text">No notes yet.</li>
                    @endforelse
                </ul>
            </aside>
        </div>
    @endif
</div>
</div>
