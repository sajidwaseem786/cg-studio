@include('partials.i11-launch')
<div class="panel" wire:key="camera-{{ $shot->id }}">
    <div class="row between wrap">
        <h4 style="margin:0">⌖ Custom camera path <span class="tip" title="Top-down plan of the set in metres. The orange circle is the subject. Click the grid to add a camera position, drag positions to move them, and press Play to preview the movement.">ⓘ</span></h4>
        <span class="muted small-text">Phase 1 · planning intent for generation — AI models may not follow the path exactly. <a class="btn small" href="{{ route('camera.library', ['shot' => $shot->id]) }}" wire:navigate>◎ Camera movements library</a></span>
    </div>

    <div wire:ignore x-data="cgCameraPath(@js($cameraPath), @js($pathPresets), { lens: {{ (float) ($shot->lens_mm ?: 35) }}, duration: {{ (float) $shot->duration_seconds }}, aspect: @js($project->aspect_ratio ?: '16:9') })" class="campath">
        <div class="row wrap preset-row" role="group" aria-label="Start from a preset">
            <span class="muted small-text">Start from:</span>
            <template x-for="p in presets" :key="p.key">
                <button type="button" class="small" :class="{ on: path.preset === p.key }" @click="usePreset(p)" x-text="p.label"></button>
            </template>
        </div>

        <div class="campath-grid">
            <div class="campath-plan">
                <svg x-ref="plan" :view-box.camel="viewBox" preserveAspectRatio="xMidYMid meet" role="img" aria-label="Top-down camera path"
                     @pointerdown="down($event)" @pointermove="onMove($event)" @pointerup="endDrag()" @pointercancel="endDrag()" @click="clicked($event)"
                     x-html="svgMarkup()"></svg>
                <div class="row between wrap plan-tools">
                    <span class="muted small-text">Grid = 1 m · click to add · drag to move · S = start, E = end</span>
                    <span class="row"><button type="button" class="small" @click="zoom = Math.max(0.4, zoom / 1.4)" aria-label="Zoom out">−</button><button type="button" class="small" @click="zoom = Math.min(4, zoom * 1.4)" aria-label="Zoom in">＋</button></span>
                </div>
            </div>

            <div class="campath-side">
                <div class="camview" :class="'ar-' + aspect.replace(/[:.]/g, '-')" aria-label="Camera view preview">
                    <div class="camview-figure" x-show="view.visible" :style="`left:${view.x}%; top:${view.y}%; height:${Math.min(view.size * 100, 4000)}%;`"><i class="head"></i><i class="body"></i></div>
                    <span class="camview-label" x-text="`${lens}mm · ${fmt(distance)} m · h ${fmt(cam.h)} m`"></span>
                </div>
                <div class="row wrap playback">
                    <button type="button" class="small" x-show="!playing" @click="play()">▶ Play</button>
                    <button type="button" class="small" x-show="playing" @click="stop()">■ Stop</button>
                    <input type="range" min="0" :max="total" step="0.05" x-model.number="time" @input="stop()" aria-label="Time">
                    <span class="mono small-text" x-text="`${fmt(time)} / ${fmt(total)} s`"></span>
                </div>
                <dl class="meta readout">
                    <dt>Distance to subject</dt><dd x-text="fmt(distance, 2) + ' m'"></dd>
                    <dt>Camera height</dt><dd x-text="fmt(cam.h, 2) + ' m'"></dd>
                    <dt>Speed</dt><dd x-text="fmt(speed, 2) + ' m/s'"></dd>
                    <dt>Subject in frame</dt><dd x-text="view.size > 1 ? 'Larger than frame (close shot)' : Math.round(view.size * 100) + '% of frame height'"></dd>
                </dl>
            </div>
        </div>

        <h4 style="margin-top:14px">Camera positions <span class="muted small-text" x-text="`(${points.length} of 20)`"></span></h4>
        <div class="table-scroll">
            <table class="table waypoints">
                <thead><tr><th>#</th><th>X (m)</th><th>Y (m)</th><th>Height (m)</th><th>Time (s)</th><th>Easing</th><th>Aim</th><th>Heading °</th><th>Tilt °</th><th></th></tr></thead>
                <tbody>
                    <template x-for="(p, i) in points" :key="'r' + i">
                        <tr :class="{ 'current-row': i === selected }" @click="select(i)">
                            <td><b x-text="i === 0 ? 'Start' : (i === points.length - 1 ? 'End' : i + 1)"></b></td>
                            <td><input type="number" step="0.1" x-model.number="p.x" @change="fieldChanged()" aria-label="X"></td>
                            <td><input type="number" step="0.1" x-model.number="p.y" @change="fieldChanged()" aria-label="Y"></td>
                            <td><input type="number" step="0.1" min="0" x-model.number="p.h" @change="fieldChanged()" aria-label="Height"></td>
                            <td><input type="number" step="0.1" min="0" x-model.number="p.t" @change="fieldChanged()" aria-label="Time"></td>
                            <td><select x-model="p.ease" @change="changed()" aria-label="Easing">@foreach (\App\Services\Shots\ShotDefaults::EASES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></td>
                            <td><select x-model="p.aim" @change="changed()" aria-label="Aim">@foreach (\App\Services\Shots\ShotDefaults::AIMS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></td>
                            <td><input type="number" step="1" min="-180" max="180" x-model.number="p.heading" :disabled="p.aim !== 'fixed'" @change="changed()" aria-label="Heading"></td>
                            <td><input type="number" step="1" min="-90" max="90" x-model.number="p.tilt" @change="changed()" aria-label="Tilt"></td>
                            <td class="nowrap">
                                <button type="button" class="small" @click.stop="swap(i, -1)" aria-label="Earlier">↑</button>
                                <button type="button" class="small" @click.stop="swap(i, 1)" aria-label="Later">↓</button>
                                <button type="button" class="small danger" @click.stop="remove(i)" :disabled="points.length <= 1" aria-label="Delete">×</button>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>
        <p class="muted small-text">ⓘ Heading 0° looks toward the subject side of the plan; positive turns right. “Look at subject” keeps the subject centred automatically. Tilt: positive looks up.</p>
        <label class="field">Notes on the movement<textarea x-model="path.notes" @input="dirty = true" rows="2" maxlength="2000" placeholder="e.g. slow push in as she reads the letter"></textarea></label>
        <div class="row wrap">
            <button type="button" class="primary" @click="save()" :disabled="saving">Save camera path</button>
            <span class="small-text" x-show="dirty" style="color: var(--warn, #f0be78)">● Unsaved changes</span>
            <span class="small-text" x-show="message && !dirty" x-text="'✓ ' + message"></span>
        </div>
    </div>
    @error('camera')<p class="error">{{ $message }}</p>@enderror
</div>
