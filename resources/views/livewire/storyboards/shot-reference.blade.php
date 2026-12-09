<div>
    <div class="pagehead">
        <div>
            <div class="eyebrow"><a href="{{ route('storyboards.board', [$project, $storyboard]) }}" wire:navigate>← {{ strtoupper($storyboard->name) }}</a></div>
            <h1>Shot reference · {{ $panel->code() }}</h1>
            <p class="muted">The storyboard stays visible while the shot’s start and end frames are created.</p>
        </div>
        <div class="row head-actions">
            @if ($prev)<a class="btn small" href="{{ route('storyboards.reference', [$project, $storyboard, $prev->id]) }}" wire:navigate>‹ Previous shot</a>@endif
            @if ($next)<a class="btn small" href="{{ route('storyboards.reference', [$project, $storyboard, $next->id]) }}" wire:navigate>Next shot ›</a>@endif
            <a class="btn small" href="{{ route('storyboards.panel', [$project, $storyboard, $panel]) }}" wire:navigate>✎ Edit panel</a>
        </div>
    </div>
    @unless ($panel->status === 'approved')
        <p class="note warn-note">⚠ This panel is not approved yet. Shots should be produced from approved storyboard panels.</p>
    @endunless
    <div class="reference-layout">
        @include('partials.storyboard-reference', ['panel' => $panel, 'project' => $project, 'characterRefs' => $characterRefs])
        <div class="frames-col">
            @foreach (['start' => 'The first image of the shot.', 'end' => 'The last image of the shot (for camera moves and action).'] as $which => $help)
                @php($frame = $shot?->frame($which))
                <div class="panel frame-slot">
                    <div class="row between"><h4 style="margin:0">{{ \App\Models\Shot::FRAMES[$which] }}</h4>
                        @if ($frame)<span class="status status-{{ $frame->status }}">{{ \App\Models\Asset::STATUSES[$frame->status] }}</span>@endif</div>
                    @if ($frame?->currentVersion)
                        <div class="frame-preview"><img src="{{ route('assets.file', $frame->currentVersion) }}" alt="{{ \App\Models\Shot::FRAMES[$which] }}"></div>
                    @else
                        <div class="frame-placeholder"><span>▧</span><small>{{ $help }}</small></div>
                    @endif
                    @if ($shot)
                        <a class="btn small" href="{{ route('shots.show', [$project, $shot, 'tab' => 'frames']) }}" wire:navigate>Open in Scenes &amp; Shots →</a>
                    @else
                        <p class="muted small-text">No shot for this panel yet. Create shots from the storyboard in <a href="{{ route('shots.index', $project) }}" wire:navigate>Scenes &amp; Shots</a>.</p>
                    @endif
                </div>
            @endforeach
        </div>
    </div>
</div>
