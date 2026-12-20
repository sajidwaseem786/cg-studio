<div class="gen-grid">
    <form wire:submit="uploadPerformance" class="panel" x-data="{ p: 0, up: false, dur: null, tooLong: false,
            check(e) { const f = e.target.files[0]; this.dur = null; this.tooLong = false; if (!f) return;
                const v = document.createElement('video'); v.preload = 'metadata';
                v.onloadedmetadata = () => { URL.revokeObjectURL(v.src); if (isFinite(v.duration)) { this.dur = v.duration; this.tooLong = v.duration > 30.05; $wire.set('perf.client_duration', v.duration.toFixed(2), false); } };
                v.src = URL.createObjectURL(f); } }"
        x-on:livewire-upload-start="up = true" x-on:livewire-upload-finish="up = false" x-on:livewire-upload-error="up = false" x-on:livewire-upload-progress="p = $event.detail.progress">
        <h4>🎭 Human performance capture</h4>
        <p class="muted small-text">Record yourself (or an actor) performing the shot — movement, gestures, expressions — and turn it into AI video of the character in this shot.</p>
        <ul class="rules small-text">
            <li><b>30 seconds maximum</b>, recorded and sent as <b>one piece</b>. Longer recordings are refused; nothing is split into segments.</li>
            <li>Match the shot: film from the camera height and distance in the shot’s <a href="{{ route('shots.show', [$project, $shot, 'tab' => 'calibration']) }}" wire:navigate>calibration</a>
                ({{ $shot->calibration['lens_mm'] ?? '—' }} mm · {{ $shot->calibration['camera_height_m'] ?? '—' }} m high · {{ $shot->calibration['subject_distance_m'] ?? '—' }} m away).</li>
            <li>The recording, the calibration and the generated result are all kept and linked to this shot.</li>
        </ul>
        <label class="field">Recording (video)<input type="file" wire:model="perfUpload" accept="video/*" x-on:change="check($event)"></label>
        <p class="small-text" x-show="dur !== null" :class="tooLong ? 'error' : 'muted'" x-text="dur === null ? '' : (tooLong ? `This video is ${dur.toFixed(1)} s — the limit is 30 s. Trim it first.` : `Length: ${dur.toFixed(1)} s ✓`)"></p>
        <div class="meter" x-show="up"><i :style="`width:${p}%`"></i></div>
        @error('perfUpload')<span class="error">{{ $message }}</span>@enderror
        <label class="field">Who the performance becomes
            <select wire:model="perf.identity">
                <option value="start_frame" @disabled(! $shot->startFrame)>The shot’s start frame (keeps set, costume and lighting){{ $shot->startFrame ? '' : ' — none yet' }}</option>
                @foreach ($characters as $c)
                    <option value="character:{{ $c->id }}">{{ $c->name }} — approved main image</option>
                @endforeach
            </select>
        </label>
        <label class="field">Notes<input type="text" wire:model="perf.notes" maxlength="1000" placeholder="e.g. take 3, walk slower at the end"></label>
        <label class="check"><input type="checkbox" wire:model="perf.consent"> I have permission to use this person’s performance and likeness.</label>
        <button type="submit" class="primary" wire:loading.attr="disabled" wire:target="perfUpload,uploadPerformance" :disabled="tooLong">Save performance</button>
    </form>

    <div>
        @forelse ($captures as $c)
            <section class="panel capture" wire:key="cap-{{ $c->id }}">
                <div class="row between wrap">
                    <h4 style="margin:0">Performance #{{ $c->id }} · {{ number_format($c->duration_seconds, 1) }} s</h4>
                    @if ($c->generation)<span class="status gen-{{ $c->generation->status }}">{{ $c->generation->statusLabel() }}</span>@else<span class="muted small-text">Not generated yet</span>@endif
                </div>
                <div class="capture-media">
                    @if ($c->source?->currentVersion)<video controls preload="metadata" src="{{ route('assets.file', $c->source->currentVersion) }}"></video>@endif
                    <span aria-hidden="true">→</span>
                    @if ($c->identity?->currentVersion)<img src="{{ route('assets.file', $c->identity->currentVersion) }}" alt="{{ $c->identity->title }}" title="{{ $c->identity->title }}">@endif
                </div>
                <dl class="meta small-text">
                    <dt>Becomes</dt><dd>{{ $c->identity?->title }}</dd>
                    <dt>Length</dt><dd>{{ number_format($c->duration_seconds, 2) }} s (read from the {{ $c->duration_source === 'file' ? 'file' : 'browser' }})</dd>
                    <dt>Calibration</dt><dd>{{ $c->calibration ? ($c->calibration['lens_mm'] . ' mm · ' . $c->calibration['camera_height_m'] . ' m high · ' . $c->calibration['subject_distance_m'] . ' m · ' . (\App\Services\Shots\ShotDefaults::ACCURACY[$c->calibration['accuracy']] ?? '')) : '—' }}</dd>
                    <dt>Consent</dt><dd>Confirmed {{ $c->consent_at?->format('Y-m-d H:i') }}</dd>
                    @if ($c->notes)<dt>Notes</dt><dd>{{ $c->notes }}</dd>@endif
                </dl>
                <div class="grid2 tight">
                    <label class="field">Model<select wire:model.live="perf.model">@foreach ($perfModels as $id => $m)<option value="{{ $id }}">{{ $m['label'] }}</option>@endforeach</select></label>
                    <label class="field">Resolution<select wire:model.live="perf.resolution">@foreach ($perfModels[$perf['model']]['resolutions'] ?? [] as $r)<option value="{{ $r }}">{{ $r }}</option>@endforeach</select></label>
                </div>
                @php($pm = $perfModels[$perf['model']] ?? null)
                @if ($pm)<p class="muted small-text">{{ \App\Support\ProviderText::neutral($pm['help']) }}</p>@endif
                @if ($pm && ((isset($pm['min_seconds']) && $c->duration_seconds < $pm['min_seconds']) || (isset($pm['max_seconds']) && $c->duration_seconds > $pm['max_seconds'] + 0.05)))
                    <p class="error small-text">This recording is {{ number_format($c->duration_seconds, 1) }} s; {{ $pm['label'] }} needs {{ $pm['min_seconds'] ?? 0 }}–{{ $pm['max_seconds'] }} s. Choose another model or record again.</p>
                @endif
                @php($est = \App\Services\Generation\GenerationService::estimate($pm, (float) $c->duration_seconds, $perf['resolution']))
                <p class="estimate small-text">Estimated cost: <b>{{ $est !== null ? \App\Support\Coins::label($est) : 'no price set' }}</b> for {{ number_format($c->duration_seconds, 1) }} s</p>
                @error("perf_{$c->id}")<p class="error">{{ $message }}</p>@enderror
                <button type="button" class="primary" wire:click="generatePerformance({{ $c->id }})" @disabled(! $aiReady || $c->generation?->isRunning())>✦ Generate AI video from this performance</button>
            </section>
        @empty
            <div class="empty-state panel"><h2>No performances yet</h2><p class="muted">Upload a recording of up to 30 seconds.</p></div>
        @endforelse
    </div>
</div>
