{{-- Route 08 — Sound & Music (page-08). --}}
<div>
    @include('livewire.quick.partials.head', ['h' => 'Sound & Music', 'lead' => 'Create and audition reusable audio',
        'guide' => 'Choose an audio category, describe the desired sound and specify its duration. Preview available audio before reuse; a demo tone is not a generated music track.'])
    <div class="studio-screen">
        <div class="split">
            <div>
                <div class="panel">
                    <h4>Audio library</h4>
                    <div class="tiles">
                        @foreach (array_keys(\App\Services\Quick\QuickStudio::SOUND_PRESETS) as $ps)
                            <button aria-pressed="{{ $preset === $ps ? 'true' : 'false' }}" @class(['tile', 'pick', 'selected' => $preset === $ps]) type="button" wire:click="pickPreset('{{ $ps }}')"><x-quick-art :n="$loop->iteration" :art="'sound.'.$ps" /><span>{{ $ps }}</span><small>Visual reference · {{ $preset === $ps ? 'Selected' : 'Select' }}</small></button>
                        @endforeach
                    </div>
                    <button class="tone" type="button" x-data @click="const c = new (window.AudioContext || window.webkitAudioContext)(); const o = c.createOscillator(); const g = c.createGain(); o.frequency.value = 440; g.gain.setValueAtTime(.12, c.currentTime); g.gain.exponentialRampToValueAtTime(.0001, c.currentTime + 1.2); o.connect(g).connect(c.destination); o.start(); o.stop(c.currentTime + 1.2);">Play demo tone</button><small class="muted"> Synthetic tone only, not a generated music asset.</small>
                    <label class="field">Describe the sound<textarea rows="3" wire:model.blur="description" maxlength="2000"></textarea></label>
                </div>
            </div>
            <div>
                <div class="panel">
                    <h4>Audio settings</h4>
                    <label class="field">Category<select wire:model.live="category">@foreach (\App\Services\Quick\QuickStudio::SOUND_CATEGORIES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></label>
                    <label class="field">AI model<select wire:model.live="model">@foreach ($models as $id => $m)<option value="{{ $id }}">{{ $m['label'] }}</option>@endforeach</select></label>
                    <label class="field">Duration (seconds)<input min="{{ $cfg['min_seconds'] ?? 1 }}" max="{{ min($cfg['max_seconds'] ?? 30, 30) }}" type="number" wire:model.live.debounce.400ms="seconds"></label>
                    <label class="field">Output<select wire:model.live="format">@foreach (['wav' => 'WAV', 'mp3' => 'MP3'] as $k => $l)<option value="{{ $k }}" @disabled(! in_array($k, $cfg['formats'] ?? [], true))>{{ $l }}{{ in_array($k, $cfg['formats'] ?? [], true) ? '' : ' (not offered by this model)' }}</option>@endforeach</select></label>
                    @if ($cfg)<small class="muted">{{ \App\Support\ProviderText::neutral($cfg['help']) }}</small>@endif
                    <span class="tag">Quote: {{ $quote === null ? '—' : \App\Services\Voice\VoiceStudio::coins($quote) }} coins</span>
                    <button class="primary studio-action" type="button" wire:click="openQuote">Generate audio</button>
                    @include('livewire.quick.partials.quote', ['label' => 'Audio creation', 'detail' => ($cfg['label'] ?? $model).' · '.(\App\Services\Quick\QuickStudio::SOUND_CATEGORIES[$category] ?? '').' · '.$seconds.' s · '.strtoupper($format)])
                </div>
            </div>
        </div>
        @include('livewire.quick.partials.results', ['what' => 'audio'])
    </div>
    @include('livewire.quick.partials.assign')
</div>
