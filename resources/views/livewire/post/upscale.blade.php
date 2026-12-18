<div>
    <div class="pagehead">
        <div>
            <div class="eyebrow">PROJECT / {{ strtoupper($project->title) }}</div>
            <h1>Upscale</h1>
            <p class="muted">AI upscaling of <b>approved takes</b> with {{ $cfg['label'] ?? 'Topaz' }} on fal.ai. Pick a scope; the clip list and the cost appear before anything is sent. Each clip is processed and saved on its own, so long scopes (a whole movie) run in the background, show progress and can be paused and resumed without losing finished clips.</p>
        </div>
        @if ($running)<a class="btn" href="{{ route('post.upscale.jobs', $project) }}" wire:navigate>{{ $running }} job(s) running →</a>@endif
    </div>
    @include('partials.post-nav')
    @unless ($aiReady)<p class="note small-text ai-off-inline"><span class="limited">⚠</span> {{ $offMessage }}</p>@endunless

    <div class="grid2 upscale-setup">
        <div class="panel">
            <h4 style="margin-top:0">1 · Scope</h4>
            <div class="scope-picker" role="radiogroup">
                @foreach (\App\Models\UpscaleJob::SCOPES as $k => [$name, $help])
                    <label @class(['scope-option', 'on' => $scope === $k])><input type="radio" wire:model.live="scope" value="{{ $k }}"><b>{{ $name }}</b><small class="muted">{{ $help }}</small></label>
                @endforeach
            </div>
            @if ($scope === 'sequence')
                <label class="field">Sequence<select wire:model.live="sequence">@foreach ($options['sequences'] as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></label>
            @elseif (in_array($scope, ['scene', 'beat'], true))
                <label class="field">Scene<select wire:model.live="scene">@foreach ($options['scenes'] as $sc)<option value="{{ $sc }}">SC{{ \App\Models\StoryboardPanel::pad((string) $sc) }}</option>@endforeach</select></label>
                @if ($scope === 'beat')
                    @php($sceneShots = $options['shots']->get($scene, collect()))
                    <div class="row wrap">
                        <label class="field">From shot<select wire:model.live="fromShot">@foreach ($sceneShots as $s)<option value="{{ $s->id }}">SH{{ \App\Models\StoryboardPanel::pad((string) $s->shot_number) }}</option>@endforeach</select></label>
                        <label class="field">To shot<select wire:model.live="toShot">@foreach ($sceneShots as $s)<option value="{{ $s->id }}">SH{{ \App\Models\StoryboardPanel::pad((string) $s->shot_number) }}</option>@endforeach</select></label>
                    </div>
                @endif
            @endif
        </div>
        <div class="panel">
            <h4 style="margin-top:0">2 · Quality</h4>
            <label class="field">Output size<select wire:model.live="target">@foreach ($cfg['targets'] ?? [] as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></label>
            <label class="field">Topaz model<select wire:model.live="enhancer">@foreach ($cfg['enhancers'] ?? [] as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></label>
            <label class="field">Frame rate<select wire:model.live="fps">
                <option value="">Keep the take’s frame rate (recommended)</option>
                <option value="project">Interpolate to the project rate ({{ $project->frame_rate }} fps)</option>
                <option value="60">Interpolate to 60 fps (double price)</option>
            </select></label>
            <p class="muted small-text">Price per second of video, by output size: up to 720p {{ \App\Support\Coins::label((float) $cfg['prices']['720']) }}, up to 1080p {{ \App\Support\Coins::label((float) $cfg['prices']['1080']) }}, above 1080p {{ \App\Support\Coins::label((float) $cfg['prices']['above']) }}. 60 fps doubles it; Gaia 2 halves it. Output is H.264 (imports directly into DaVinci Resolve).</p>
        </div>
        <span class="pagebadge">Project workspace</span>
    </div>

    <div class="panel">
        <div class="row between wrap">
            <h4 style="margin:0">3 · Clips in {{ $label ?: 'this scope' }}</h4>
            @if ($plan)
                <span class="row wrap">
                    <span class="chip">{{ $plan['count'] }} to upscale</span>
                    @if ($plan['skipped'])<span class="chip">{{ $plan['skipped'] }} skipped</span>@endif
                    <span class="chip">{{ gmdate($plan['seconds'] >= 3600 ? 'H:i:s' : 'i:s', (int) $plan['seconds']) }} of video</span>
                    <b>est. {{ $plan['cost'] === null ? 'price not set' : \App\Support\Coins::label($plan['cost']) }}</b>
                </span>
            @endif
        </div>
        @if ($planError)
            <p class="error">{{ $planError }}</p>
        @elseif ($plan)
            <div class="table-scroll">
                <table class="table">
                    <thead><tr><th>#</th><th>Clip</th><th>Approved take</th><th>Length</th><th>Source</th><th>Factor</th><th>Est. cost</th></tr></thead>
                    <tbody>
                        @foreach ($plan['rows'] as $i => $r)
                            <tr @class(['muted' => $r['skip']]) wire:key="pl-{{ $i }}">
                                <td>{{ $i + 1 }}</td>
                                <td>{{ $r['label'] }}</td>
                                <td>@if ($r['version'])v{{ $r['version']->version }}@else — @endif</td>
                                <td>{{ $r['seconds'] !== null ? number_format($r['seconds'], 1) . ' s' : '—' }}</td>
                                <td>@if ($r['height']){{ $r['height'] }}p @unless ($r['height_known'])<small title="The file does not say; 720p assumed">(assumed)</small>@endunless @else — @endif</td>
                                <td>{{ $r['skip'] ?: '×' . rtrim(rtrim(number_format($r['factor'], 2), '0'), '.') }}</td>
                                <td>{{ $r['skip'] ? '' : ($r['cost'] === null ? '—' : \App\Support\Coins::label($r['cost'])) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @error('start')<p class="error">{{ $message }}</p>@enderror
            <div class="row wrap">
                <button type="button" class="primary" wire:click="start" @disabled(! $aiReady || ! $plan['count'] || $plan['cost'] === null)
                        wire:confirm="Upscale {{ $plan['count'] }} clip(s) with fal.ai Topaz for about {{ \App\Support\Coins::label((float) $plan['cost']) }}?">⇪ Upscale {{ $plan['count'] }} clip(s) · est. {{ \App\Support\Coins::label((float) $plan['cost']) }}</button>
                <span class="muted small-text">Skipped clips are listed in the job too, so nothing is left out silently. Masters are saved in 06 Final Production › Upscaled masters.</span>
            </div>
        @endif
    </div>
</div>
