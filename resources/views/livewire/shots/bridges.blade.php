<div @if ($running) wire:poll.5s @endif>
    <div class="pagehead">
        <div>
            <div class="eyebrow"><a href="{{ route('shots.index', $project) }}" wire:navigate>← SCENES &amp; SHOTS</a></div>
            <h1>Sequence Assembly &amp; Continuity</h1>
            <p class="muted">Between two sequences you can plan a short extra shot that carries the camera from the <b>last frame</b> of one sequence to the <b>first frame</b> of the next. It is optional — the default is a direct cut, and you can skip this page entirely.</p>
        </div>
        <span class="pagebadge">Project workspace</span>
    </div>
    <x-cgux-bar />
    <p class="note small-text">ⓘ No visual transition effects are added here (no dissolves, wipes or fades). Transitions are done in DaVinci Resolve. A bridge is a real shot: once approved, its video is generated from the two frames with fal.ai.</p>
    @if ($notice)<p class="note" role="status">{{ $notice }}</p>@endif

    @forelse ($boundaries as $b)
        @php($key = $b['from']->id . '-' . $b['to']->id)
        @php($f = $forms[$key] ?? ['mode' => 'skip'])
        @php($saved = $b['bridge'])
        <section class="panel bridge" wire:key="bridge-{{ $key }}">
            <div class="row between wrap">
                <h4 style="margin:0">{{ $b['from']->name }} → {{ $b['to']->name }}</h4>
                @if ($saved)
                    <span class="status status-{{ $saved->status }}">{{ \App\Models\BridgeShot::MODES[$saved->mode][0] }} · {{ $saved->status === 'approved' ? 'Approved' : 'Draft' }}</span>
                @else
                    <span class="status status-draft">Not set · direct cut</span>
                @endif
            </div>
            <div class="bridge-frames">
                @foreach ([['Last frame of ' . $b['from']->name, $b['out'], 'end'], ['First frame of ' . $b['to']->name, $b['in'], 'start']] as [$label, $shot, $which])
                    @php($frame = $shot?->frame($which))
                    <figure>
                        <div class="frame-preview small">
                            @if ($frame?->currentVersion)<img src="{{ route('assets.file', $frame->currentVersion) }}" alt="{{ $label }}">@else<span>No {{ $which }} frame yet</span>@endif
                        </div>
                        <figcaption><b>{{ $label }}</b><br>
                            @if ($shot)<a href="{{ route('shots.show', [$project, $shot, 'tab' => 'frames']) }}" wire:navigate>{{ $shot->code() }} · {{ ucfirst($which) }} frame</a>
                                · <span class="status status-{{ $frame?->status ?? 'draft' }}">{{ $frame ? \App\Models\Asset::STATUSES[$frame->status] : 'Missing' }}</span>@endif
                        </figcaption>
                    </figure>
                    @if ($which === 'end')<div class="bridge-arrow" aria-hidden="true">{{ ($f['mode'] ?? 'skip') === 'bridge' ? '⟶ bridge ⟶' : '│ cut │' }}</div>@endif
                @endforeach
            </div>

            <div class="mode-choice" role="radiogroup" aria-label="Bridge or direct cut">
                @foreach (\App\Models\BridgeShot::MODES as $m => [$label, $help])
                    <label @class(['mode-option', 'on' => ($f['mode'] ?? 'skip') === $m])>
                        <input type="radio" wire:model.live="forms.{{ $key }}.mode" value="{{ $m }}">
                        <b>{{ $label }}</b><small class="muted">{{ $help }}</small>
                    </label>
                @endforeach
            </div>

            @if (($f['mode'] ?? 'skip') === 'bridge')
                <div class="grid2 tight">
                    <label class="field">Bridge duration (seconds)<input type="number" step="0.5" min="0.5" max="10" wire:model="forms.{{ $key }}.duration_seconds">
                        @error("forms.{$key}.duration_seconds")<span class="error">{{ $message }}</span>@enderror</label>
                    <div>
                        <p class="field">Keep continuous</p>
                        <div class="chips">
                            @foreach (\App\Models\BridgeShot::CONTINUITY as $c => $cl)
                                <label class="chip-check"><input type="checkbox" wire:model="forms.{{ $key }}.continuity" value="{{ $c }}"> {{ $cl }}</label>
                            @endforeach
                        </div>
                    </div>
                </div>
                <label class="field">What happens in the bridge<textarea wire:model="forms.{{ $key }}.notes" rows="2" maxlength="2000" placeholder="e.g. camera rises from the pier and drifts across the water to the café window"></textarea></label>
            @endif
            @error("bridge_{$key}")<p class="error">{{ $message }}</p>@enderror
            <div class="row wrap">
                <button type="button" wire:click="save('{{ $key }}', false)">Save</button>
                <button type="button" class="primary" wire:click="save('{{ $key }}', true)">✓ {{ ($f['mode'] ?? 'skip') === 'bridge' ? 'Save & approve bridge' : 'Approve direct cut' }}</button>
            </div>

            @if ($saved && $saved->mode === 'bridge')
                @php($v = $video[$key] ?? ['model' => '', 'duration' => ''])
                @php($vm = $videoModels[$v['model']] ?? null)
                <div class="bridge-video">
                    <h4 style="margin:0">▶ Bridge video (fal.ai)</h4>
                    @if ($saved->videoAsset?->currentVersion)
                        <video class="take-player" controls preload="metadata" src="{{ route('assets.file', $saved->videoAsset->currentVersion) }}"></video>
                        <p class="small-text"><span class="status status-{{ $saved->videoAsset->status }}">{{ \App\Models\Asset::STATUSES[$saved->videoAsset->status] }} · v{{ $saved->videoAsset->currentVersion->version }}</span>
                            <a class="small-link" href="{{ route('assets.show', [$project, $saved->videoAsset]) }}" wire:navigate>review &amp; versions in the Asset Library →</a></p>
                    @endif
                    @if (! $aiReady)
                        <p class="small-text ai-off-inline"><span class="limited">⚠</span> {{ \App\Services\Generation\GenerationService::offMessage() }}</p>
                    @elseif (! $saved->readyForVideo())
                        <p class="muted small-text">Approve the bridge (and both boundary frames) to generate its video.</p>
                    @endif
                    <div class="grid2 tight">
                        <label class="field">Video model<select wire:model.live="video.{{ $key }}.model">@foreach ($videoModels as $id => $m)<option value="{{ $id }}">{{ $m['label'] }}</option>@endforeach</select></label>
                        <label class="field">Length<select wire:model.live="video.{{ $key }}.duration">@foreach ($vm['durations'] ?? [] as $d)<option value="{{ $d }}">{{ $d }} seconds</option>@endforeach</select>
                            <small class="muted">Planned at {{ rtrim(rtrim(number_format((float) $saved->duration_seconds, 1), '0'), '.') }} s — trim in the edit.</small></label>
                    </div>
                    @php($est = \App\Services\Generation\GenerationService::estimate($vm, (float) $v['duration']))
                    <p class="estimate small-text">Estimated cost: <b>{{ $est !== null ? \App\Support\Coins::label($est) : 'no price set' }}</b></p>
                    @error("video_{$key}")<p class="error">{{ $message }}</p>@enderror
                    <button type="button" class="primary" wire:click="generateVideo('{{ $key }}')" wire:loading.attr="disabled" @disabled(! $aiReady || ! $saved->readyForVideo())>✦ Generate bridge video</button>
                    @if ($jobs->has($saved->id))
                        @include('partials.ai-jobs', ['jobs' => $jobs[$saved->id]])
                    @endif
                </div>
            @endif
        </section>
    @empty
        <div class="empty-state panel"><h2>Nothing to bridge yet</h2><p class="muted">Bridges link two sequences. Create shots for at least two storyboards (sequences) first.</p></div>
    @endforelse
</div>
