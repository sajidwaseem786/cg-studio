<div @if ($running) wire:poll.5s @endif>
    <div class="pagehead">
        <div>
            <div class="eyebrow"><a href="{{ route('generation.index', $project) }}" wire:navigate>← GENERATION</a>@if ($shot->storyboard) · {{ strtoupper($shot->storyboard->name) }}@endif</div>
            <h1>{{ $shot->code() }} <span class="muted">· generate</span></h1>
            <p class="muted">{{ $shot->purpose ?: '—' }} · {{ $shot->cameraSummary() }} · {{ rtrim(rtrim(number_format($shot->duration_seconds, 1), '0'), '.') }}s</p>
        </div>
        <div class="row head-actions">
            @if ($prev)<a class="btn small" href="{{ route('generation.shot', [$project, $prev->id, 'tab' => $tab]) }}" wire:navigate>‹ Previous</a>@endif
            @if ($next)<a class="btn small" href="{{ route('generation.shot', [$project, $next->id, 'tab' => $tab]) }}" wire:navigate>Next ›</a>@endif
            <a class="btn small" href="{{ route('shots.show', [$project, $shot]) }}" wire:navigate>◎ Shot plan</a>
            <span class="status status-{{ $shot->status }}">Shot {{ strtolower($shot->statusLabel()) }}</span>
        </div>
    </div>
    <x-cgux-bar />
    @unless (\App\Services\Ai\FalClient::configured())
        <p class="note small-text ai-off-inline"><span class="limited">⚠</span> {{ \App\Services\Generation\GenerationService::offMessage() }} Uploading takes and recorded audio, voices and performance recording still work.</p>
    @endunless
    @if ($notice)<p class="note" role="status">{{ $notice }}</p>@endif

    @include('partials.i11-launch')
    <nav class="tabs" role="tablist" aria-label="Generation tools">
        @foreach (\App\Livewire\Generation\Workspace::TABS as $key => $label)
            <a href="{{ route('generation.shot', [$project, $shot, 'tab' => $key]) }}" wire:navigate role="tab" aria-selected="{{ $tab === $key ? 'true' : 'false' }}" @class(['btn', 'tab', 'on' => $tab === $key])>{{ $label }}
                @if ($key === 'takes' && $shot->videoAsset)<span class="count">{{ $shot->videoAsset->versions->count() }}</span>@endif</a>
        @endforeach
    </nav>

    @include('livewire.generation.tabs.' . $tab)

    <section class="panel">
        <h4>Jobs for this shot</h4>
        @include('partials.ai-jobs', ['jobs' => $jobs])
    </section>
</div>
