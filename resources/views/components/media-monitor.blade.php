@props(['route' => ''])
{{-- V1.41.1 (AM-018 … AM-021) media monitor & audio timeline — prototype #cg1411-media.
     Local preview only: files stay in this browser tab (object URLs), nothing is uploaded, saved, charged or mixed.
     wire:ignore keeps the loaded media when the Livewire page re-renders. --}}
<section class="cg1411" data-route="{{ $route }}" x-data="cgMonitor" wire:ignore aria-label="Media monitor and audio timeline">
    <div class="bar"><strong>V1.41.1 · Media monitor &amp; audio timeline</strong><label><input type="checkbox" data-auto> Auto-clear on navigation</label></div>
    <div class="bar"><label>Load video <input type="file" accept="video/*" data-video></label><button type="button" data-clear>Clear</button><small data-name>No video loaded</small></div>
    <div class="screen"><video playsinline preload="metadata"></video><div class="guide" hidden></div></div>
    <div class="bar">
        <button type="button" data-step="-1">◀ Step</button><button type="button" data-play>Play / Pause</button><button type="button" data-step="1">Step ▶</button>
        <select data-unit aria-label="Step unit"><option value="frame">Frame</option><option value="second">Second</option></select>
        <label>Reference FPS <select data-fps><option>24</option><option>25</option><option>30</option><option>60</option></select></label>
        <output data-time>00:00:00:00</output>
    </div>
    <input type="range" min="0" max="0" step="0.001" value="0" data-seek aria-label="Playback position">
    <div class="bar">
        <button type="button" data-start>Start</button><button type="button" data-end>End</button>
        <label>Speed <select data-speed><option>0.25</option><option>0.5</option><option selected>1</option><option>1.5</option><option>2</option></select></label>
        <label><input type="checkbox" data-loop> Loop</label>
        <label><input type="checkbox" data-guide> Rule of thirds</label>
        <button type="button" data-full>Full screen</button><button type="button" data-capture>Capture frame</button>
    </div>
    <small>Frame stepping is approximate using the selected reference FPS. Source FPS detection and exact variable-frame-rate decoding are pending.</small>
    <h4>Audio timeline</h4>
    <div class="bar"><button type="button" data-add>Add audio track</button><button type="button" data-clearall>Clear all temporary media</button></div>
    <div data-tracks></div>
    <small>Local preview only. Load separate audio files; no AI stem separation or final mix export is performed.</small>
    <p role="status" data-status></p>
</section>
