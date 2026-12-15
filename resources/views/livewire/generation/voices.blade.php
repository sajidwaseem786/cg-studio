<div>
    <div class="pagehead">
        <div>
            <div class="eyebrow">PROJECT / {{ strtoupper($project->title) }}</div>
            <h1>Dialogue &amp; Performance</h1>
            <p class="muted">Prepare independent character performance and sound. Each character gets a default voice; any track can use another voice or a recording.</p>
        </div>
        <span class="pagebadge">Project workspace</span>
    </div>
    <x-cgux-bar />
    @include('partials.generation-nav')
    @if ($notice)<p class="note" role="status">{{ $notice }}</p>@endif

    <div class="voice-grid">
        @forelse ($characters as $c)
            @php($v = $voices[$c->id] ?? null)
            @continue(! $v)
            @php($vm = $models[$v['model']] ?? reset($models))
            @php($ref = $c->primaryReference())
            <section class="panel voice-card" wire:key="voice-{{ $c->id }}">
                <div class="row">
                    @if ($ref?->asset?->currentVersion)<img class="avatar" src="{{ route('assets.file', $ref->asset->currentVersion) }}" alt="" loading="lazy">@else<span class="avatar">{{ mb_substr($c->name, 0, 1) }}</span>@endif
                    <div>
                        <h4 style="margin:0">{{ $c->name }}</h4>
                        <small class="muted">{{ $c->voice ? 'Default voice: ' . ($c->voice['label'] ?? str_replace('_', ' ', $c->voice['voice_id'])) . ' (' . ($models[$c->voice['model']]['label'] ?? $c->voice['model']) . ')' : 'No default voice yet' }} · {{ $trackCounts[$c->id] ?? 0 }} shot track(s)</small>
                    </div>
                </div>
                @if ($voicePresets !== null)
                    {{-- I12: optional Character Voice Preset --}}
                    <div class="row wrap">
                        <label class="field" style="flex:1">♪ Character voice preset<select wire:change="applyPreset({{ $c->id }}, $event.target.value)"><option value="">None — use the voice below</option>@foreach ($voicePresets as $vp)<option value="{{ $vp->id }}" @selected($c->default_voice_preset_id === $vp->id)>{{ $vp->name }}</option>@endforeach</select></label>
                        <a class="small-link" href="{{ route('voice.studio', [$project, 'character' => $c->id]) }}" wire:navigate>Create in Voice Studio →</a>
                    </div>
                @endif
                @if (empty($c->voice['voice_profile_id']))
                <div class="grid2 tight">
                    <label class="field">Model<select wire:model.live="voices.{{ $c->id }}.model">@foreach ($models as $id => $m)<option value="{{ $id }}">{{ $m['label'] }}</option>@endforeach</select></label>
                    <label class="field">Voice<select wire:model="voices.{{ $c->id }}.voice_id"><option value="">Choose…</option>@foreach ($vm['voices'] ?? [] as $opt)<option value="{{ $opt }}">{{ str_replace('_', ' ', $opt) }}</option>@endforeach</select></label>
                    <label class="field">Speed<input type="number" step="0.05" min="{{ $vm['speed'][0] ?? 0.5 }}" max="{{ $vm['speed'][1] ?? 2 }}" wire:model="voices.{{ $c->id }}.speed"></label>
                    @if (($vm['adapter'] ?? '') === 'minimax')
                        <label class="field">Pitch<input type="number" step="1" min="-12" max="12" wire:model="voices.{{ $c->id }}.pitch"></label>
                        <label class="field">Emotion<select wire:model="voices.{{ $c->id }}.emotion"><option value="">Auto</option>@foreach ($vm['emotions'] ?? [] as $e)<option value="{{ $e }}">{{ ucfirst($e) }}</option>@endforeach</select><x-preset-field fields="asset|voice|emotion" title="Emotion" /></label>
                    @endif
                </div>
                @endif
                @error("voice_{$c->id}")<p class="error">{{ $message }}</p>@enderror
                <div class="row wrap">
                    @if (empty($c->voice['voice_profile_id']))<button type="button" class="primary" wire:click="save({{ $c->id }})">Save voice</button>@endif
                    @if ($c->voice)<button type="button" class="small" wire:click="clear({{ $c->id }})">Clear</button>@endif
                </div>
            </section>
        @empty
            <div class="empty-state panel"><h2>No characters yet</h2><p class="muted">Create characters in <a href="{{ route('characters.index', $project) }}" wire:navigate>Characters</a> first.</p></div>
        @endforelse
    </div>
    <p class="muted small-text">Voice samples are not played here: previewing a voice is itself a paid fal.ai call. Generate one short line on a shot to hear it.</p>
</div>
