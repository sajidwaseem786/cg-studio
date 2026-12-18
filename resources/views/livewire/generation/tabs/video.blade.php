<div class="gen-grid">
    <div>
        <div class="panel">
            <h4>Start &amp; end frames <span class="muted small-text">(from Scenes &amp; Shots)</span></h4>
            <div class="frames-grid">
                @foreach (\App\Models\Shot::FRAMES as $w => $label)
                    @php($f = $shot->frame($w))
                    <figure class="frame-card">
                        <div class="frame-preview">@if ($f?->currentVersion)<img src="{{ route('assets.file', $f->currentVersion) }}" alt="{{ $label }}">@else<span>No {{ strtolower($label) }}</span>@endif</div>
                        <figcaption class="row between"><b>{{ $label }}</b>@if ($f)<span class="status status-{{ $f->status }}">{{ \App\Models\Asset::STATUSES[$f->status] }}</span>@else<span class="muted small-text">missing</span>@endif</figcaption>
                        <button type="button" class="small" wire:click="generateFrame('{{ $w }}')" @disabled(! $aiReady)>✦ Generate {{ strtolower($label) }} with AI</button>
                    </figure>
                @endforeach
            </div>
            @error('frames')<p class="error">{{ $message }}</p>@enderror
            <p class="muted small-text">Frames are reviewed and approved in <a href="{{ route('shots.show', [$project, $shot, 'tab' => 'frames']) }}" wire:navigate>Scenes &amp; Shots → Start &amp; end frames</a>. AI frames use the storyboard and approved character images as references.</p>
        </div>

        <div class="panel">
            <h4>▶ Generate shot video <span class="muted small-text">(fal.ai)</span></h4>
            <ul class="checklist vertical">
                <li class="{{ $shot->status === 'approved' ? 'ok' : '' }}">{{ $shot->status === 'approved' ? '✓' : '○' }} Shot approved in Scenes &amp; Shots</li>
                <li class="{{ $shot->framesApproved() ? 'ok' : '' }}">{{ $shot->framesApproved() ? '✓' : '○' }} Start and end frames approved</li>
                <li class="ok">✓ Camera path, lighting and exposure are written into the request</li>
            </ul>
            <div class="grid2 tight">
                <label class="field">Video model
                    <select wire:model.live="video.model">@foreach ($videoModels as $id => $m)<option value="{{ $id }}">{{ $m['label'] }}</option>@endforeach</select>
                    <small class="muted">{{ $videoModels[$video['model']]['help'] ?? '' }}</small>
                </label>
                <label class="field">Length
                    <select wire:model.live="video.duration">@foreach ($videoModels[$video['model']]['durations'] ?? [] as $d)<option value="{{ $d }}">{{ $d }} seconds</option>@endforeach</select>
                    <small class="muted">The shot is planned at {{ rtrim(rtrim(number_format($shot->duration_seconds, 1), '0'), '.') }} s — trim in the edit.</small>
                </label>
            </div>
            <label class="field">Extra direction (optional)<textarea wire:model.live.debounce.600ms="video.notes" rows="2" maxlength="1000" placeholder="e.g. gulls cross the frame as she stops"></textarea><x-preset-field :fields="['asset|video|description', 'asset|final|description', 'asset|video|speed', 'camera|movement']" title="Extra direction" /></label>
            <label class="field">Avoid (optional)<input type="text" wire:model="video.negative" maxlength="500" placeholder="e.g. blur, distorted hands, extra people"><x-preset-field fields="asset|video|avoid" mode="append" title="Things to avoid" /></label>
            <details><summary class="small-text">Request sent to fal.ai (built from the approved shot)</summary>
                <p class="mono small-text prompt-preview">{{ $prompt }}</p>
                <p class="small-text muted">Also sent: the approved start frame and end frame images. Kept with the job for lineage: shot settings, camera path, lighting, exposure and calibration.</p>
            </details>
            <p class="estimate">Estimated cost: <b>{{ $videoEstimate !== null ? \App\Support\Coins::label($videoEstimate) : 'no price set' }}</b>
                · {{ \App\Services\Generation\GenerationService::unitLabel($videoModels[$video['model']] ?? null) }} · credits are charged in Module 8 (billing).</p>
            @error('video')<p class="error">{{ $message }}</p>@enderror
            <button type="button" class="primary" wire:click="generateVideo" wire:loading.attr="disabled" @disabled(! $aiReady || ! $shot->readyForVideo())>▶ Generate video</button>
        </div>
    </div>

    <div>
        @if ($shot->panel)
            @include('partials.storyboard-reference', ['panel' => $shot->panel, 'project' => $project, 'characterRefs' => collect()])
        @endif
        <div class="panel">
            <h4>Camera path</h4>
            <p class="small-text">{{ $pathText ?: 'No camera path yet.' }}</p>
            <a class="small-link" href="{{ route('shots.show', [$project, $shot, 'tab' => 'camera']) }}" wire:navigate>Edit camera path →</a>
        </div>
        <form wire:submit="uploadTake" class="panel" x-data="{ p: 0, up: false }" x-on:livewire-upload-start="up = true" x-on:livewire-upload-finish="up = false" x-on:livewire-upload-error="up = false" x-on:livewire-upload-progress="p = $event.detail.progress">
            <h4>⇧ Upload a take <span class="muted small-text">(no AI)</span></h4>
            <p class="muted small-text">Already have the shot (filmed or made elsewhere)? Upload it as a take; it is versioned like AI takes.</p>
            <input type="file" wire:model="takeUpload" accept="video/*">
            <div class="meter" x-show="up"><i :style="`width:${p}%`"></i></div>
            @error('takeUpload')<span class="error">{{ $message }}</span>@enderror
            <button type="submit" class="small" wire:loading.attr="disabled" wire:target="takeUpload,uploadTake">Save take</button>
        </form>
    </div>
</div>
@include('partials.cgux-shot-context')
