<div>
    <div class="pagehead">
        <div>
            <div class="eyebrow">PROJECT / {{ strtoupper($project->title) }}</div>
            <h1>Finishing</h1>
            <p class="muted">Prepare final edit and finishing instructions. Approve the takes, upscale the approved ones, add the title animation and hand the film to DaVinci Resolve. Transitions are never added here — they are done in Resolve.</p>
        </div>
        <span class="pagebadge">Project workspace</span>
    </div>
    <x-cgux-bar />
    @include('partials.post-nav')

    <div class="stat-row">
        <a class="panel stat" href="{{ route('post.review', $project) }}" wire:navigate><b>{{ $counts['to_review'] }}</b><small>takes to review</small></a>
        <div class="panel stat"><b>{{ $approved }} / {{ $clips }}</b><small>clips with an approved take</small></div>
        <a class="panel stat" href="{{ route('post.proxies', $project) }}" wire:navigate><b>{{ $masters }}</b><small>upscaled masters ready</small></a>
        <div class="panel stat"><b>{{ gmdate($planned >= 3600 ? 'H:i:s' : 'i:s', (int) $planned) }}</b><small>planned running time</small></div>
    </div>

    <h3 class="section-title">Workflow</h3>
    <ol class="post-steps">
        <li @class(['done' => $clips && $counts['to_review'] === 0 && $counts['no_take'] === 0])>
            <b>1 · Review</b> <span class="muted">Approve, reject, comment on or regenerate every take.</span>
            <a class="btn small" href="{{ route('post.review', $project) }}" wire:navigate>Review queue →</a>
            <span class="muted small-text">{{ $counts['to_review'] }} to review · {{ $counts['rejected'] }} rejected · {{ $counts['no_take'] }} without a take</span>
        </li>
        <li @class(['done' => $approved && $masters === $approved])>
            <b>2 · Upscale</b> <span class="muted">Topaz upscaling (fal.ai) of approved takes — a beat, a sequence, a scene or the whole movie.</span>
            <a class="btn small" href="{{ route('post.upscale', $project) }}" wire:navigate>Choose scope →</a>
            <span class="muted small-text">{{ $masters }} of {{ $approved }} approved clips have an up-to-date master</span>
        </li>
        <li @class(['done' => $titles->contains(fn ($t) => $t->asset?->status === 'approved')])>
            <b>3 · Title animation</b> <span class="muted">AI title cards (fal.ai), stored as assets.</span>
            <a class="btn small" href="{{ route('post.titles', $project) }}" wire:navigate>Titles →</a>
            <span class="muted small-text">{{ $titles->count() }} title card(s) · {{ $titles->filter(fn ($t) => $t->asset?->status === 'approved')->count() }} approved</span>
        </li>
        <li @class(['done' => $exports->contains('status', 'ready')])>
            <b>4 · DaVinci Resolve</b> <span class="muted">FCPXML + EDL + media + cue sheets. Straight cuts only.</span>
            <a class="btn small" href="{{ route('post.export', $project) }}" wire:navigate>Export →</a>
        </li>
    </ol>

    <div class="grid2">
        <div class="panel">
            <div class="row between"><h4 style="margin:0">Recent upscaling jobs</h4><a class="small-text" href="{{ route('post.upscale.jobs', $project) }}" wire:navigate>All jobs →</a></div>
            @forelse ($jobs as $j)
                <p class="row between small-text"><span>#{{ $j->id }} · {{ $j->scope_label }}</span><span><span class="status up-{{ $j->status }}">{{ $j->statusLabel() }}</span> {{ $j->percent() }}%</span></p>
            @empty
                <p class="muted small-text">No upscaling yet.</p>
            @endforelse
        </div>
        <div class="panel">
            <div class="row between"><h4 style="margin:0">Recent exports</h4><a class="small-text" href="{{ route('post.export', $project) }}" wire:navigate>All exports →</a></div>
            @forelse ($exports as $x)
                <p class="row between small-text"><span>#{{ $x->id }} · {{ $x->scope_label }}</span><span class="status exp-{{ $x->status }}">{{ $x->statusLabel() }}</span></p>
            @empty
                <p class="muted small-text">No exports yet.</p>
            @endforelse
        </div>
    </div>
</div>
