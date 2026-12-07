@php($D = \App\Services\Shots\ShotDefaults::class)
<form wire:submit="saveLighting">
    <div class="panel">
        <div class="row between wrap">
            <h4 style="margin:0">☀ Lighting</h4>
            <div class="row wrap preset-row">
                <span class="muted small-text">Presets:</span>
                @foreach ($D::LIGHTING_PRESETS as $key => [$label])
                    <button type="button" @class(['small', 'on' => ($lighting['preset'] ?? '') === $key]) wire:click="lightingPreset('{{ $key }}')">{{ $label }}</button>
                @endforeach
            </div>
        </div>
        {{-- Schematic preview, redrawn by the server on every change (planning aid, not a render). --}}
        @php($pv = $D::lightingPreview($lighting))
        <div class="light-preview">
            <svg viewBox="0 0 320 180" role="img" aria-label="Lighting preview: subject in front of the background">
                <defs>
                    <linearGradient id="subjGrad" x1="{{ $pv['grad'][0] }}" y1="{{ $pv['grad'][1] }}" x2="{{ $pv['grad'][2] }}" y2="{{ $pv['grad'][3] }}">
                        <stop offset="0%" stop-color="{{ $pv['lit'] }}"></stop>
                        <stop offset="100%" stop-color="{{ $pv['shadow'] }}"></stop>
                    </linearGradient>
                </defs>
                <rect width="320" height="180" fill="{{ $pv['bg'] }}"></rect>
                @if (in_array('window', $pv['practicals'], true))<rect x="22" y="26" width="54" height="70" fill="rgba(255,255,255,.25)" stroke="rgba(255,255,255,.4)"></rect>@endif
                @if (in_array('lamps', $pv['practicals'], true))<circle cx="262" cy="70" r="10" fill="#ffcc7a" opacity=".9"></circle>@endif
                @if (in_array('neon', $pv['practicals'], true))<rect x="230" y="22" width="70" height="10" rx="5" fill="#ff4fd8" opacity=".85"></rect>@endif
                @if (in_array('street', $pv['practicals'], true))<circle cx="40" cy="40" r="7" fill="#ffd9a0" opacity=".9"></circle>@endif
                @if (in_array('fire', $pv['practicals'], true))<ellipse cx="270" cy="150" rx="12" ry="8" fill="#ff8a3c" opacity=".9"></ellipse>@endif
                @if (in_array('screens', $pv['practicals'], true))<rect x="240" y="96" width="40" height="26" fill="#8fd3ff" opacity=".7"></rect>@endif
                <g stroke="{{ $pv['rim'] }}" stroke-width="3">
                    <ellipse cx="160" cy="70" rx="26" ry="32" fill="url(#subjGrad)"></ellipse>
                    <path d="M98 180 Q100 118 160 112 Q220 118 222 180 Z" fill="url(#subjGrad)"></path>
                </g>
                <rect width="320" height="180" fill="#fff" opacity="{{ $pv['haze'] }}"></rect>
            </svg>
            <p class="muted small-text">Separation subject ↔ background: <b class="{{ $pv['separation'] < 0.5 ? 'warn-text' : '' }}">{{ number_format($pv['separation'], 1) }} stops</b>
                <span class="tip" title="How much brighter the subject is than the background. About 1–2 stops keeps the subject clearly separated; 0 or below makes it blend in.">ⓘ</span></p>
        </div>
    </div>

    <div class="light-grid">
        <fieldset class="panel light-fg">
            <legend>Foreground — subject lighting</legend>
            <p class="muted small-text">Lights on the characters / subject: key (main light), fill (softens shadows) and rim (outline from behind).</p>
            <label class="field">Key intensity <b>{{ $lighting['foreground']['key_intensity'] }}%</b><input type="range" min="0" max="100" wire:model.live="lighting.foreground.key_intensity"></label>
            <label class="field">Key colour temperature <b>{{ $lighting['foreground']['key_kelvin'] }} K</b> <span class="tip" title="Lower = warmer (tungsten 3200K, candle ~1900K). Higher = cooler (daylight 5600K, shade 7000K+).">ⓘ</span>
                <input type="range" min="1800" max="10000" step="100" wire:model.live="lighting.foreground.key_kelvin" class="kelvin">
            </label>
            @error('lighting.foreground.key_kelvin')<span class="error">{{ $message }}</span>@enderror
            <div class="grid2 tight">
                <label class="field">Key direction<select wire:model.live="lighting.foreground.key_direction">@foreach ($D::KEY_DIRECTIONS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></label>
                <label class="field">Softness<select wire:model.live="lighting.foreground.softness">@foreach ($D::SOFTNESS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></label>
                <label class="field">Key : fill ratio <span class="tip" title="How much brighter the lit side of the face is than the shadow side. 2:1 is bright and friendly, 8:1 is moody.">ⓘ</span><select wire:model.live="lighting.foreground.fill_ratio">@foreach ($D::FILL_RATIOS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></label>
            </div>
            <label class="check"><input type="checkbox" wire:model.live="lighting.foreground.rim"> Rim / back light</label>
            @if ($lighting['foreground']['rim'] ?? false)
                <div class="grid2 tight">
                    <label class="field">Rim intensity <b>{{ $lighting['foreground']['rim_intensity'] }}%</b><input type="range" min="0" max="100" wire:model.live="lighting.foreground.rim_intensity"></label>
                    <label class="field">Rim colour <b>{{ $lighting['foreground']['rim_kelvin'] }} K</b><input type="range" min="1800" max="10000" step="100" wire:model.live="lighting.foreground.rim_kelvin" class="kelvin"></label>
                </div>
            @endif
        </fieldset>

        <fieldset class="panel light-bg">
            <legend>Background — set lighting</legend>
            <p class="muted small-text">Light on the environment behind the subject, controlled separately so the subject can stand out.</p>
            <label class="field">Background intensity <b>{{ $lighting['background']['intensity'] }}%</b><input type="range" min="0" max="100" wire:model.live="lighting.background.intensity"></label>
            <label class="field">Background colour temperature <b>{{ $lighting['background']['kelvin'] }} K</b><input type="range" min="1800" max="10000" step="100" wire:model.live="lighting.background.kelvin" class="kelvin"></label>
            <p class="field">Practical lights in frame <span class="tip" title="Light sources the audience can see: lamps, windows, signs.">ⓘ</span></p>
            <div class="chips">
                @foreach ($D::PRACTICALS as $k => $l)
                    <label class="chip-check"><input type="checkbox" wire:model.live="lighting.background.practicals" value="{{ $k }}"> {{ $l }}</label>
                @endforeach
            </div>
            <label class="field">Atmosphere<select wire:model.live="lighting.background.atmosphere">@foreach ($D::ATMOSPHERE as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></label>
            <label class="field">Background notes<input type="text" wire:model="lighting.background.notes" maxlength="1000" placeholder="e.g. harbour lights out of focus"></label>
        </fieldset>
    </div>

    <div class="panel">
        <label class="field">Lighting notes<textarea wire:model="lighting.notes" rows="2" maxlength="2000" placeholder="Motivation, mood, references"></textarea></label>
        <p class="muted small-text"><b>Summary sent to generation (Module 6):</b> {{ $D::lightingSummary($lighting) }}</p>
        @error('lighting')<p class="error">{{ $message }}</p>@enderror
        @if ($errors->hasAny(array_filter($errors->keys(), fn ($k) => str_starts_with($k, 'lighting.'))))
            <p class="error">Please check the values: {{ collect($errors->getMessages())->filter(fn ($m, $k) => str_starts_with($k, 'lighting.'))->flatten()->implode(' ') }}</p>
        @endif
        <button type="submit" class="primary">Save lighting</button>
    </div>
</form>
