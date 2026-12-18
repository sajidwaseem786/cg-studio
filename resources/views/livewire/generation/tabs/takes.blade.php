@php($asset = $shot->videoAsset)
@if (! $asset)
    <div class="empty-state panel"><h2>No takes yet</h2><p class="muted">Generate a video, turn a performance capture into video, or upload a take in the Video tab.</p></div>
@else
    <div class="panel">
        <div class="row between wrap">
            <h4 style="margin:0">Current take · v{{ $asset->currentVersion?->version }}</h4>
            <span class="status status-{{ $asset->status }}">{{ \App\Models\Asset::STATUSES[$asset->status] }}</span>
        </div>
        @if ($asset->currentVersion)<video class="take-player" controls preload="metadata" src="{{ route('assets.file', $asset->currentVersion) }}"></video>@endif
        <div class="row wrap">
            @if ($asset->status !== 'approved')<button type="button" class="primary" wire:click="reviewTake('approved')">✓ Approve this take</button>@endif
            @if (! in_array($asset->status, ['under_review', 'approved'], true))<button type="button" wire:click="reviewTake('under_review')">Send for review</button>@endif
            @if ($asset->status !== 'rejected')<button type="button" class="danger" wire:click="reviewTake('rejected')">✕ Reject</button>@endif
            <a class="btn" href="{{ route('assets.show', [$project, $asset]) }}" wire:navigate>Asset Library →</a>
        </div>
        <p class="muted small-text">Approving pins this version as the shot’s approved take (used in Review &amp; Post-production, Module 7). A new take never replaces it until you approve again.</p>
    </div>

    <h3 class="section-title">All takes</h3>
    <div class="takes">
        @foreach ($asset->versions as $v)
            @php($g = $v->generation)
            <article @class(['panel', 'take', 'current' => $v->id === $asset->current_version_id]) wire:key="take-{{ $v->id }}">
                <video controls preload="none" src="{{ route('assets.file', $v) }}"></video>
                <div class="take-body">
                    <div class="row between wrap">
                        <b>v{{ $v->version }}</b>
                        <span>
                            @if ($v->id === $asset->current_version_id)<span class="chip">Current</span>@endif
                            @if ($v->id === $asset->approved_version_id)<span class="status status-approved">Approved</span>@endif
                        </span>
                    </div>
                    <p class="small-text">{{ $v->note }}</p>
                    @if ($g)
                        <dl class="meta small-text lineage">
                            <dt>Made by</dt><dd>{{ $g->purposeLabel() }} · job #{{ $g->id }}@if ($g->attempt > 1) (attempt {{ $g->attempt }})@endif</dd>
                            <dt>Model</dt><dd class="mono">{{ $g->model }}</dd>
                            <dt>Settings</dt><dd>{{ collect(['duration' => ($g->params['duration'] ?? null) ? $g->params['duration'] . ' s' : null, 'resolution' => $g->params['resolution'] ?? null])->filter()->implode(' · ') ?: '—' }}</dd>
                            <dt>Est. cost</dt><dd>{{ $g->estimated_cost !== null ? \App\Support\Coins::label($g->estimated_cost) : '—' }}</dd>
                            <dt>References</dt><dd class="mini-refs">@foreach (\App\Models\Asset::with('currentVersion')->whereIn('id', $g->reference_asset_ids ?? [])->get() as $r)
                                @if ($r->type === 'image' && $r->currentVersion)<img src="{{ route('assets.file', $r->currentVersion) }}" alt="{{ $r->title }}" title="{{ $r->title }}">@else<span class="chip" title="{{ $r->title }}">{{ \Illuminate\Support\Str::limit($r->title, 22) }}</span>@endif
                            @endforeach</dd>
                        </dl>
                        <details><summary class="small-text">Prompt</summary><p class="mono small-text prompt-preview">{{ $g->prompt }}</p></details>
                    @else
                        <p class="muted small-text">Uploaded · {{ $v->original_filename }}</p>
                    @endif
                    <div class="row wrap">
                        <small class="muted">{{ $v->created_at->format('Y-m-d H:i') }}</small>
                        @if ($v->id !== $asset->current_version_id)<button type="button" class="small" wire:click="useTake({{ $v->id }})">Make current</button>@endif
                        @if ($g && $g->purpose === 'shot_video')<a class="small btn" href="{{ route('generation.shot', [$project, $shot, 'tab' => 'video']) }}" wire:navigate>↻ Regenerate</a>@endif
                    </div>
                </div>
            </article>
        @endforeach
    </div>
@endif
@include('partials.cgux-shot-context')
