@php($shotLen = max(1, (float) $shot->duration_seconds, ...$trackModels->map(fn ($t) => (float) $t->offset_seconds + (float) ($trackDurations[$t->id] ?? 0))->all()))
<div class="panel">
    <div class="row between wrap">
        <div>
            <h4 style="margin:0">♫ Multi-character audio</h4>
            <p class="muted small-text">Every character in the shot has their <b>own independent track</b> — own line, own voice, own timing and volume. Lines written as <span class="mono">NAME: line</span> in the shot’s dialogue are filled in automatically.</p>
        </div>
        <button type="button" class="primary" wire:click="syncTracks">⟳ Add tracks for the shot’s characters</button>
    </div>

    {{-- Timeline: one lane per character, bars at each track’s start time. --}}
    @if ($trackModels->isNotEmpty())
        <div class="audio-timeline" x-data="{ playing: false, timers: [],
                playAll() { this.stopAll(); this.playing = true; const v = $refs.take; if (v) { v.currentTime = 0; v.muted = true; v.play().catch(() => {}); }
                    $el.querySelectorAll('audio[data-offset]').forEach(a => { a.currentTime = 0; a.volume = (+a.dataset.volume || 100) / 100; this.timers.push(setTimeout(() => a.play().catch(() => {}), (+a.dataset.offset) * 1000)); });
                    this.timers.push(setTimeout(() => this.playing = false, {{ (int) ceil($shotLen * 1000) + 500 }})); },
                stopAll() { this.timers.forEach(clearTimeout); this.timers = []; this.playing = false; $el.querySelectorAll('audio').forEach(a => a.pause()); if ($refs.take) $refs.take.pause(); } }">
            <div class="row between wrap">
                <span class="small-text muted">0 s</span>
                <span class="row">
                    <button type="button" class="small" x-show="!playing" @click="playAll()">▶ Play all together</button>
                    <button type="button" class="small" x-show="playing" @click="stopAll()">■ Stop</button>
                </span>
                <span class="small-text muted">{{ rtrim(rtrim(number_format($shotLen, 1), '0'), '.') }} s</span>
            </div>
            @if ($shot->videoAsset?->currentVersion)
                <video x-ref="take" class="timeline-video" src="{{ route('assets.file', $shot->videoAsset->currentVersion) }}" muted playsinline preload="metadata"></video>
            @endif
            @foreach ($trackModels as $t)
                @php($dur = $trackDurations[$t->id] ?? null)
                @php($est = $dur ?? max(1, mb_strlen((string) $t->text) / 15))
                <div class="lane" wire:key="lane-{{ $t->id }}">
                    <span class="lane-name">{{ $t->character_name }}</span>
                    <div class="lane-track">
                        <i class="lane-bar {{ $t->asset ? 'has-audio' : '' }}" style="left: {{ min(100, $t->offset_seconds / $shotLen * 100) }}%; width: {{ max(2, min(100 - $t->offset_seconds / $shotLen * 100, $est / $shotLen * 100)) }}%"
                           title="{{ $t->asset ? 'Audio ' . ($dur ? number_format($dur, 1) . ' s' : '') : 'No audio yet (estimated length)' }}"></i>
                    </div>
                    @if ($t->asset?->currentVersion)<audio data-offset="{{ $t->offset_seconds }}" data-volume="{{ $t->volume }}" src="{{ route('assets.file', $t->asset->currentVersion) }}" preload="none"></audio>@endif
                </div>
            @endforeach
        </div>
    @endif
</div>

@forelse ($trackModels as $t)
    @php($f = $tracks[$t->id] ?? null)
    @continue(! $f)
    @php($vm = $voiceModels[$f['voice']['model']] ?? reset($voiceModels))
    <section class="panel voice-track" wire:key="track-{{ $t->id }}">
        <div class="row between wrap">
            <h4 style="margin:0">{{ $t->character_name }}
                @if ($t->character)<a class="small-link" href="{{ route('characters.show', [$project, $t->character]) }}" wire:navigate>character →</a>@endif</h4>
            @if ($t->asset)<span class="status status-{{ $t->asset->status }}">{{ \App\Models\Asset::STATUSES[$t->asset->status] }} · v{{ $t->asset->currentVersion?->version }}</span>@else<span class="muted small-text">No audio yet</span>@endif
        </div>
        <div class="track-grid">
            <div>
                <label class="field">Line(s)<textarea wire:model="tracks.{{ $t->id }}.text" rows="2" maxlength="5000" placeholder="What {{ $t->character_name }} says in this shot"></textarea></label>
                <div class="grid2 tight">
                    <label class="field">Starts at (s)<input type="number" step="0.1" min="0" wire:model="tracks.{{ $t->id }}.offset_seconds"></label>
                    <label class="field">Volume (%)<input type="number" step="5" min="0" max="100" wire:model="tracks.{{ $t->id }}.volume"></label>
                </div>
                @if ($t->asset?->currentVersion)
                    <audio controls preload="none" src="{{ route('assets.file', $t->asset->currentVersion) }}"></audio>
                    <div class="row wrap">
                        @if ($t->asset->status !== 'approved')<button type="button" class="small primary" wire:click="reviewTrack({{ $t->id }}, 'approved')">✓ Approve audio</button>@endif
                        @if ($t->asset->status !== 'rejected')<button type="button" class="small danger" wire:click="reviewTrack({{ $t->id }}, 'rejected')">✕ Reject</button>@endif
                        <a class="small-link" href="{{ route('assets.show', [$project, $t->asset]) }}" wire:navigate>{{ $t->asset->versions()->count() }} version(s) in the Asset Library →</a>
                    </div>
                @endif
            </div>
            <div>
                <p class="field">Voice
                    @if (! $f['override'])<span class="muted small-text">— {{ $t->character?->voice ? 'character default: ' . ($t->character->voice['label'] ?? $t->character->voice['voice_id']) : 'no default voice set' }}</span>@endif</p>
                @if ($t->character?->default_voice_preset_id && $perfPresets->isNotEmpty())
                    {{-- I12: character voice preset + per-line performance (identity unchanged, no retraining) --}}
                    <p class="small-text">♪ Character voice: <b>{{ $t->character->voice['label'] ?? 'Character voice preset' }}</b> · <a href="{{ route('voice.studio', $project) }}" wire:navigate>Voice Studio</a></p>
                    <label class="field">Performance preset for this line<select wire:change="setTrackPerformance({{ $t->id }}, $event.target.value)"><option value="">Character default delivery</option>@foreach ($perfPresets as $pp)<option value="{{ $pp->id }}" @selected(($t->voice['performance_preset_id'] ?? null) === $pp->id)>{{ $pp->name }}</option>@endforeach</select></label>
                @endif
                @if (empty($t->voice['voice_profile_id']))
                <label class="check"><input type="checkbox" wire:model.live="tracks.{{ $t->id }}.override"> Use a different voice in this shot</label>
                @endif
                @if ($f['override'] && empty($f['voice']['voice_profile_id']))
                    <div class="grid2 tight">
                        <label class="field">Model<select wire:model.live="tracks.{{ $t->id }}.voice.model">@foreach ($voiceModels as $id => $m)<option value="{{ $id }}">{{ $m['label'] }}</option>@endforeach</select></label>
                        <label class="field">Voice<select wire:model="tracks.{{ $t->id }}.voice.voice_id"><option value="">Choose…</option>@foreach ($vm['voices'] as $v)<option value="{{ $v }}">{{ str_replace('_', ' ', $v) }}</option>@endforeach</select></label>
                        <label class="field">Speed<input type="number" step="0.05" min="{{ $vm['speed'][0] ?? 0.5 }}" max="{{ $vm['speed'][1] ?? 2 }}" wire:model="tracks.{{ $t->id }}.voice.speed"></label>
                        @if ($vm['adapter'] === 'minimax')
                            <label class="field">Pitch<input type="number" step="1" min="-12" max="12" wire:model="tracks.{{ $t->id }}.voice.pitch"></label>
                            <label class="field">Emotion<select wire:model="tracks.{{ $t->id }}.voice.emotion"><option value="">Auto</option>@foreach ($vm['emotions'] as $e)<option value="{{ $e }}">{{ ucfirst($e) }}</option>@endforeach</select></label>
                        @endif
                    </div>
                @elseif (! $t->character?->voice)
                    <p class="muted small-text">Set {{ $t->character_name }}’s default voice in <a href="{{ route('generation.voices', $project) }}" wire:navigate>Character voices</a>, or tick the box above.</p>
                @endif
                @php($chars = mb_strlen((string) $f['text']))
                @php($est = \App\Services\Generation\GenerationService::estimate($vm, $chars))
                <p class="estimate small-text">{{ $chars }} characters · estimated {{ $est !== null ? \App\Support\Coins::label($est) : 'no price set' }}</p>
            </div>
        </div>
        @error("track_{$t->id}")<p class="error">{{ $message }}</p>@enderror
        <div class="row wrap track-actions">
            <button type="button" wire:click="saveTrack({{ $t->id }})">Save track</button>
            <button type="button" class="primary" wire:click="generateVoice({{ $t->id }})" wire:confirm="Generate {{ $t->character_name }}’s line with a paid AI request ({{ $est !== null ? 'about ' . \App\Support\Coins::label($est) : 'price not set' }})? Approved audio is never overwritten — the result is a new version." @disabled(! $aiReady)>✦ Generate voice</button>
            <span class="upload-inline" x-data="{ up: false }" x-on:livewire-upload-start="up = true" x-on:livewire-upload-finish="up = false" x-on:livewire-upload-error="up = false">
                <input type="file" wire:model="trackFiles.{{ $t->id }}" accept="audio/*" aria-label="Recorded audio for {{ $t->character_name }}">
                <button type="button" class="small" wire:click="uploadTrack({{ $t->id }})" wire:loading.attr="disabled" wire:target="trackFiles.{{ $t->id }},uploadTrack">⇧ Use recording</button>
            </span>
            <button type="button" class="small danger" wire:click="removeTrack({{ $t->id }})" wire:confirm="Remove {{ $t->character_name }}’s track? Its audio stays in the Asset Library.">Remove track</button>
        </div>
        @error("trackFiles.{$t->id}")<p class="error">{{ $message }}</p>@enderror
    </section>
@empty
    <div class="empty-state panel"><h2>No audio tracks yet</h2><p class="muted">Add a track for each character in the shot with the button above.</p></div>
@endforelse

<form wire:submit="addTrack" class="panel row wrap">
    <label class="field grow">Add another track (e.g. NARRATOR, a background voice)<input type="text" wire:model="newTrack" maxlength="120" placeholder="Name"></label>
    <button type="submit">＋ Add track</button>
    @error('newTrack')<span class="error">{{ $message }}</span>@enderror
</form>
@include('livewire.writing.partials.cues', ['cues' => \App\Models\ProductionCue::forShot($shot)->whereIn('department', ['sound', 'music'])->values(), 'title' => 'Sound & music cues for this shot', 'kind' => 'audio'])
