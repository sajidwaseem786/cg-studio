<div @if ($running) wire:poll.4s @endif>
    <div class="pagehead">
        <div>
            <div class="eyebrow"><a href="{{ route('shots.index', $project) }}" wire:navigate>← SCENES &amp; SHOTS</a>@if ($shot->storyboard) · {{ strtoupper($shot->storyboard->name) }}@endif</div>
            <h1>{{ $shot->code() }}</h1>
            <p class="muted">{{ $shot->purpose ?: 'No purpose yet' }} · {{ $shot->cameraSummary() }} · {{ rtrim(rtrim(number_format($shot->duration_seconds, 1), '0'), '.') }}s</p>
        </div>
        <div class="row head-actions">
            @if ($prev)<a class="btn small" href="{{ route('shots.show', [$project, $prev->id, 'tab' => $tab]) }}" wire:navigate>‹ Previous</a>@endif
            @if ($next)<a class="btn small" href="{{ route('shots.show', [$project, $next->id, 'tab' => $tab]) }}" wire:navigate>Next ›</a>@endif
            <span class="status status-{{ $shot->status }}">{{ $shot->statusLabel() }}</span>
        </div>
    </div>
    <x-cgux-bar />

    <div class="panel review-bar">
        <div class="checklist">
            @foreach (\App\Models\Shot::FRAMES as $w => $label)
                @php($f = $shot->frame($w))
                <span class="{{ $f?->status === 'approved' ? 'ok' : '' }}">{{ $f?->status === 'approved' ? '✓' : '○' }} {{ $label }} · {{ $f ? strtolower(\App\Models\Asset::STATUSES[$f->status] ?? $f->status) : 'missing' }}</span>
            @endforeach
            <span class="{{ $shot->camera_path ? 'ok' : '' }}">{{ $shot->camera_path ? '✓' : '○' }} Camera path</span>
            <span class="{{ $shot->lighting ? 'ok' : '' }}">{{ $shot->lighting ? '✓' : '○' }} Lighting</span>
        </div>
        <div class="row wrap">
            @if (! in_array($shot->status, ['under_review', 'approved'], true))<button type="button" class="small" wire:click="setStatus('under_review')">Send for review</button>@endif
            @if ($shot->status !== 'approved')<button type="button" class="small primary" wire:click="setStatus('approved')">✓ Approve shot</button>@endif
            @if ($shot->status !== 'rejected')<button type="button" class="small danger" wire:click="setStatus('rejected')">✕ Reject</button>@endif
            @if ($shot->status === 'approved')<button type="button" class="small" wire:click="setStatus('under_review')">↺ Back to review</button>@endif
        </div>
    </div>
    @error('status')<p class="error">{{ $message }}</p>@enderror
    @if ($notice)<p class="note" role="status">{{ $notice }}</p>@endif

    <nav class="tabs" role="tablist" aria-label="Shot tools">
        @foreach (\App\Livewire\Shots\Show::TABS as $key => $label)
            <a href="{{ route('shots.show', [$project, $shot, 'tab' => $key]) }}" wire:navigate role="tab" aria-selected="{{ $tab === $key ? 'true' : 'false' }}" @class(['btn', 'tab', 'on' => $tab === $key])>{{ $label }}</a>
        @endforeach
    </nav>

    <div class="shot-layout">
        <div class="shot-work">
            @include('livewire.shots.tabs.' . $tab)
        </div>
        <div class="shot-side">
            @if (in_array($tab, ['camera', 'lighting', 'exposure', 'calibration'], true))<livewire:presets.stack :project="$project" :shot="$shot" :key="'stack-'.$shot->id" />@endif
            @if ($panel)
                @include('partials.storyboard-reference', ['panel' => $panel, 'project' => $project, 'characterRefs' => $characterRefs])
                <a class="small-link" href="{{ route('storyboards.panel', [$project, $panel->storyboard_id, $panel]) }}" wire:navigate>Open storyboard panel →</a>
            @else
                <aside class="sb-reference">
                    <span class="eyebrow">STORYBOARD REFERENCE</span>
                    <p class="muted small-text">This shot was added by hand and has no storyboard panel. Use the start frame as the visual reference, or create the panel in Storyboards first.</p>
                    @if ($characterRefs->isNotEmpty())
                        <p class="field">Approved character references</p>
                        <div class="mini-refs">@foreach ($characterRefs as $ref)@if ($ref->currentVersion)<img src="{{ route('assets.file', $ref->currentVersion) }}" alt="{{ $ref->title }}" title="{{ $ref->title }}">@endif @endforeach</div>
                    @endif
                </aside>
            @endif
        </div>
    </div>
</div>
