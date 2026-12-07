<nav class="tabs gen-nav" aria-label="Generation">
    <a href="{{ route('generation.index', $project) }}" wire:navigate @class(['btn', 'tab', 'on' => request()->routeIs('generation.index', 'generation.shot')])>Shots</a>
    <a href="{{ route('generation.jobs', $project) }}" wire:navigate @class(['btn', 'tab', 'on' => request()->routeIs('generation.jobs')])>Job queue</a>
    <a href="{{ route('generation.voices', $project) }}" wire:navigate @class(['btn', 'tab', 'on' => request()->routeIs('generation.voices')])>Character voices</a>
</nav>
@unless (\App\Services\Ai\FalClient::configured())
    <p class="note small-text ai-off-inline"><span class="limited">⚠</span> {{ \App\Services\Generation\GenerationService::offMessage() }} Until then you can still upload takes and recorded audio, set up voices and record performances.</p>
@endunless
