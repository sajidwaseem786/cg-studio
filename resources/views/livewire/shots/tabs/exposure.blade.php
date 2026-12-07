@php($D = \App\Services\Shots\ShotDefaults::class)
<div class="panel">
    <div class="row between wrap">
        <h4 style="margin:0">◐ False colour exposure view</h4>
        <span class="muted small-text">Reading: {{ $shot->startFrame?->currentVersion ? 'start frame' : ($exposureSource ? 'storyboard image' : 'no image yet') }}</span>
    </div>
    <p class="muted small-text">False colour paints each brightness level in a fixed colour so you can see exposure at a glance: <b>green</b> is middle grey, <b>pink</b> is typical light skin, <b>yellow/red</b> are highlights about to clip or clipped, <b>blue/purple</b> are crushed blacks. Everything else stays grey. Hover the image to read the IRE value.</p>
    @if ($exposureSource)
        <div wire:ignore x-data="cgFalseColor(@js($D::FALSE_COLOR))" class="falsecolor" wire:key="fc-{{ $exposureSource->id }}">
            <div class="row wrap" role="group" aria-label="View">
                <button type="button" class="small" :class="{ on: mode === 'false' }" @click="setMode('false')">False colour</button>
                <button type="button" class="small" :class="{ on: mode === 'normal' }" @click="setMode('normal')">Normal image</button>
            </div>
            <div class="fc-stage" @pointermove="probe($event)" @pointerleave="hover = null">
                <img src="{{ route('assets.file', $exposureSource) }}" alt="" class="fc-src" x-on:load="load($event.target)" x-on:error="error = 'The image could not be loaded.'" crossorigin="anonymous">
                <canvas x-ref="canvas" x-show="ready"></canvas>
                <div class="fc-probe" x-show="hover" :style="hover ? `left:${hover.x + 14}px; top:${hover.y + 14}px` : ''">
                    <b x-text="hover ? hover.ire + ' IRE' : ''"></b> <span x-text="hover && hover.band ? '· ' + hover.band : ''"></span>
                    <small x-text="hover && hover.tip ? hover.tip : ''"></small>
                </div>
                <p class="muted" x-show="!ready && !error">Analysing…</p>
                <p class="error" x-show="error" x-text="error"></p>
            </div>
            <template x-if="stats">
                <div>
                    <div class="fc-hist" aria-label="Brightness histogram, 0 to 100 IRE">
                        <template x-for="(h, i) in stats.hist" :key="i"><i :style="`height:${Math.max(1, h * 100)}%; background:${(bands.find(b => i >= b[0] && i < b[1]) || [0,0,'#5d6b78'])[2]}`"></i></template>
                    </div>
                    <div class="row between small-text muted"><span>0 IRE</span><span>Median <b x-text="stats.median + ' IRE'"></b></span><span>100 IRE</span></div>
                    <div class="fc-shares">
                        <template x-for="b in bands" :key="b[3]">
                            <span><i :style="`background:${b[2]}`"></i> <span x-text="b[3]"></span> <b x-text="stats.share[b[3]].toFixed(1) + '%'"></b></span>
                        </template>
                    </div>
                    <p class="small-text" x-show="stats.share['Red'] > 2" style="color:var(--danger)">⚠ More than 2% of the image is clipped (red). Lower the key or background light, or reduce exposure.</p>
                    <p class="small-text" x-show="stats.share['Purple'] > 8" style="color:#c9a6ff">⚠ Large areas are crushed to black (purple). Add fill or background light if detail should show there.</p>
                </div>
            </template>
        </div>
        <p class="muted small-text">ⓘ The reading comes from the image file (Rec.709 display values), so it is a guide for planning, not a camera measurement. Upload a start frame to check the real look of the shot.</p>
    @else
        <div class="doc-preview"><span aria-hidden="true">◐</span><p>Add a start frame (or a storyboard image) to see it in false colour.</p></div>
    @endif
</div>

<div class="exposure-grid">
    <div class="panel">
        <h4>IRE guide</h4>
        <table class="table ire-guide">
            <thead><tr><th>IRE</th><th>What it is</th><th>Tip</th></tr></thead>
            <tbody>
                @foreach ($D::IRE_GUIDE as [$range, $what, $tip])
                    <tr><td class="mono nowrap">{{ $range }}</td><td><b>{{ $what }}</b></td><td class="muted">{{ $tip }}</td></tr>
                @endforeach
            </tbody>
        </table>
        <h4 style="margin-top:12px">False colour legend</h4>
        <ul class="fc-legend">
            @foreach ($D::FALSE_COLOR as [$from, $to, $color, $name, $tip])
                <li><i style="background: {{ $color }}"></i><b>{{ $name }}</b> <span class="mono">{{ $from }}–{{ $to > 100 ? 100 : $to }}</span> <span class="muted">{{ $tip }}</span></li>
            @endforeach
            <li><i style="background: linear-gradient(90deg,#222,#ddd)"></i><b>Grey</b> <span class="muted">Everything in between — shown in greyscale.</span></li>
        </ul>
        <p class="muted small-text">ⓘ Bands follow the widely used ARRI-style false colour scale. Other cameras use slightly different bands.</p>
    </div>

    <form wire:submit="saveExposure" class="panel">
        <h4>Exposure targets for this shot</h4>
        <p class="muted small-text">Where the subject and background should sit. These targets are written into the generation prompt and used for review.</p>
        <label class="field">Subject (face) target <b>{{ $exposure['subject_ire'] }} IRE</b> <span class="tip" title="Typical: 40–50 for darker skin, 55–70 for lighter skin.">ⓘ</span>
            <input type="range" min="0" max="100" wire:model.live="exposure.subject_ire"></label>
        @error('exposure.subject_ire')<span class="error">{{ $message }}</span>@enderror
        <label class="field">Background target <b>{{ $exposure['background_ire'] }} IRE</b> <span class="tip" title="Keep the background darker than the subject for separation, unless the look calls for a bright background.">ⓘ</span>
            <input type="range" min="0" max="100" wire:model.live="exposure.background_ire"></label>
        <label class="field">Highlight limit <b>{{ $exposure['highlight_limit'] }} IRE</b> <span class="tip" title="Brightest level allowed before it counts as a problem. 95–100 is usual.">ⓘ</span>
            <input type="range" min="50" max="100" wire:model.live="exposure.highlight_limit"></label>
        @php($gap = (int) $exposure['subject_ire'] - (int) $exposure['background_ire'])
        <p class="small-text {{ $gap < 5 ? 'warn-text' : 'muted' }}">Subject is {{ $gap >= 0 ? $gap . ' IRE brighter than' : abs($gap) . ' IRE darker than' }} the background{{ $gap < 5 ? ' — the subject may not stand out.' : '.' }}</p>
        <label class="field">Notes<textarea wire:model="exposure.notes" rows="2" maxlength="1000" placeholder="e.g. let the windows clip slightly"></textarea></label>
        <button type="submit" class="primary">Save exposure targets</button>
    </form>
</div>
