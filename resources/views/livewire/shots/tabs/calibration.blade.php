@php($D = \App\Services\Shots\ShotDefaults::class)
<div class="calib-grid">
    <form wire:submit="saveCalibration" class="panel">
        <h4>⌗ Camera calibration</h4>
        <p class="muted small-text">Describe how the human reference video (performance capture, Module 6) was filmed, so the shot can match its perspective: lens, camera height, distance to the person and how accurate those numbers are.</p>
        <div class="grid2 tight">
            <label class="field">Human-video lens (mm) <span class="tip" title="Focal length used to film the human reference video. Phones usually list a 24–28mm “equivalent”: enter that number with the Full frame sensor.">ⓘ</span>
                <input type="number" step="0.1" min="1" max="1200" wire:model.live.debounce.400ms="calibration.lens_mm" required>
                @error('calibration.lens_mm')<span class="error">{{ $message }}</span>@enderror
            </label>
            <label class="field">Camera height from floor (m)
                <input type="number" step="0.01" min="0" max="100" wire:model.live.debounce.400ms="calibration.camera_height_m" required>
                @error('calibration.camera_height_m')<span class="error">{{ $message }}</span>@enderror
            </label>
            <label class="field">Subject-to-camera distance (m)
                <input type="number" step="0.01" min="0.05" max="1000" wire:model.live.debounce.400ms="calibration.subject_distance_m" required>
                @error('calibration.subject_distance_m')<span class="error">{{ $message }}</span>@enderror
            </label>
            <label class="field">Accuracy <span class="tip" title="How the numbers were obtained. Measured values can be trusted more than estimates.">ⓘ</span>
                <select wire:model.live="calibration.accuracy">@foreach ($D::ACCURACY as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
                @error('calibration.accuracy')<span class="error">{{ $message }}</span>@enderror
            </label>
            <label class="field">Tolerance ± (m) <span class="muted">(optional)</span>
                <input type="number" step="0.01" min="0" max="100" wire:model.live.debounce.400ms="calibration.tolerance_m">
                @error('calibration.tolerance_m')<span class="error">{{ $message }}</span>@enderror
            </label>
            <label class="field">Camera sensor (for field of view)
                <select wire:model.live="calibration.sensor">@foreach ($D::SENSORS as $k => [$l])<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
            </label>
        </div>
        <label class="field">Notes<textarea wire:model="calibration.notes" rows="2" maxlength="1000" placeholder="e.g. phone on tripod at chest height, measured with tape"></textarea></label>
        <div class="row wrap">
            <button type="submit" class="primary">Save calibration</button>
            @if ((float) $calibration['lens_mm'] !== (float) $shot->lens_mm)
                <button type="button" wire:click="useCalibrationLens">Use {{ rtrim(rtrim(number_format((float) $calibration['lens_mm'], 1), '0'), '.') }} mm as the shot lens</button>
            @endif
        </div>
    </form>

    <div class="panel">
        <h4>What this camera sees</h4>
        @php($dist = max(0.05, (float) $calibration['subject_distance_m']))
        @php($camH = (float) $calibration['camera_height_m'])
        {{-- Side view: camera, vertical field of view and a 1.7 m person. --}}
        @php($scale = 150 / max(2.4, $camH + 0.6, 1.9))
        <svg viewBox="0 0 320 190" class="calib-svg" role="img" aria-label="Side view of camera and subject">
            <line x1="0" y1="170" x2="320" y2="170" stroke="#3a4a58"></line>
            @php($cx = 30)
            @php($cy = 170 - $camH * $scale)
            @php($px = $cx + min(270, 60 + $dist * 40))
            @php($half = deg2rad($fov['vfov'] / 2))
            <path d="M{{ $cx }} {{ $cy }} L{{ $cx + 400 }} {{ $cy - 400 * tan($half) }} L{{ $cx + 400 }} {{ $cy + 400 * tan($half) }} Z" fill="rgba(121,223,194,.12)" stroke="rgba(121,223,194,.5)"></path>
            <rect x="{{ $cx - 12 }}" y="{{ $cy - 7 }}" width="18" height="14" fill="#dbe5ed"></rect>
            <circle cx="{{ $px }}" cy="{{ 170 - 1.6 * $scale }}" r="{{ 0.11 * $scale }}" fill="#f0be78"></circle>
            <line x1="{{ $px }}" y1="{{ 170 - 1.48 * $scale }}" x2="{{ $px }}" y2="{{ 170 - 0.85 * $scale }}" stroke="#f0be78" stroke-width="4"></line>
            <line x1="{{ $px }}" y1="{{ 170 - 0.85 * $scale }}" x2="{{ $px - 8 }}" y2="170" stroke="#f0be78" stroke-width="4"></line>
            <line x1="{{ $px }}" y1="{{ 170 - 0.85 * $scale }}" x2="{{ $px + 8 }}" y2="170" stroke="#f0be78" stroke-width="4"></line>
            <text x="{{ $cx - 14 }}" y="{{ $cy - 12 }}" fill="#9fb0bf" font-size="10">{{ $camH }} m</text>
            <text x="{{ ($cx + $px) / 2 - 14 }}" y="185" fill="#9fb0bf" font-size="10">{{ $dist }} m</text>
        </svg>
        <dl class="meta">
            <dt>Field of view</dt><dd>{{ $fov['hfov'] }}° horizontal · {{ $fov['vfov'] }}° vertical</dd>
            <dt>Frame size at the subject</dt><dd>{{ $fov['width_m'] }} m wide × {{ $fov['height_m'] }} m high</dd>
            <dt>Shot size this gives</dt><dd>{{ \App\Models\StoryboardPanel::FRAMINGS[$fov['size']][0] }}
                @if ($fov['size'] !== $shot->framing)<span class="warn-text">— the shot is planned as {{ $shot->framingLabel() }}</span>@else<span class="ok-text">✓ matches the shot</span>@endif</dd>
            <dt>Camera angle this gives</dt><dd>{{ \App\Models\StoryboardPanel::ANGLES[$fov['angle']] }}
                @if ($fov['angle'] !== $shot->angle && in_array($shot->angle, ['eye', 'high', 'low'], true))<span class="warn-text">— the shot is planned {{ strtolower(\App\Models\StoryboardPanel::ANGLES[$shot->angle]) }}</span>@endif</dd>
            <dt>Accuracy</dt><dd>{{ $D::ACCURACY[$calibration['accuracy']] ?? '—' }}@if ($calibration['tolerance_m'] !== null && $calibration['tolerance_m'] !== '') · ± {{ $calibration['tolerance_m'] }} m @endif</dd>
        </dl>
        <p class="muted small-text">ⓘ Estimates assume a {{ $D::SENSORS[$calibration['sensor']][0] ?? 'Super 35' }} sensor and a 1.7 m tall person. Use them to check the plan, not as exact measurements.</p>
    </div>
</div>
