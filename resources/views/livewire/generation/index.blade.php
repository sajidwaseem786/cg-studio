<div @if ($running) wire:poll.10s @endif>
    <div class="pagehead">
        <div>
            <div class="eyebrow">PROJECT / {{ strtoupper($project->title) }}</div>
            <h1>Final Video</h1>
            <p class="muted">Generate motion from approved shot assets: frames, camera path and lighting in; video takes, dialogue and performance takes out.</p>
        </div>
        <span class="pagebadge">Project workspace</span>
    </div>
    <x-cgux-bar />
    @include('partials.generation-nav')

    <div class="stat-row">
        <div class="panel stat"><b>{{ $shots->filter->readyForVideo()->count() }} / {{ $shots->count() }}</b><small>shots ready for video</small></div>
        <div class="panel stat"><b>{{ $shots->filter(fn ($s) => $s->videoAsset)->count() }}</b><small>shots with a video take</small></div>
        <div class="panel stat"><b>{{ $running }}</b><small>jobs running</small>@if ($failed)<small class="error">{{ $failed }} failed — <a href="{{ route('generation.jobs', [$project, 'status' => 'failed']) }}" wire:navigate>see</a></small>@endif</div>
        <div class="panel stat"><b>{{ \App\Support\Coins::label($spent) }}</b><small>estimated spend (finished jobs)</small></div>
    </div>

    @include('livewire.generation.partials.shot-table')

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
