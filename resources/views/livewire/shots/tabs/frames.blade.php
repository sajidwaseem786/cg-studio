<x-guides-toggle />
<div class="frames-grid">
    @foreach (\App\Models\Shot::FRAMES as $w => $label)
        @php($f = $shot->frame($w))
        @php($prop = $w === 'end' ? 'uploadEnd' : 'uploadStart')
        <div class="panel frame-card" wire:key="frame-{{ $w }}">
            <div class="row between">
                <h4 style="margin:0">{{ $w === 'start' ? '◧' : '◨' }} {{ $label }}</h4>
                @if ($f)<span class="status status-{{ $f->status }}">{{ \App\Models\Asset::STATUSES[$f->status] ?? $f->status }}</span>@endif
            </div>
            <div class="frame-preview">
                @if ($f?->currentVersion)
                    <div class="v141-frame" x-data x-bind:class="$store.cgGuides.classes()"><img src="{{ route('assets.file', $f->currentVersion) }}" alt="{{ $label }} {{ $shot->code() }}"><span class="v141-guides"><i></i></span></div>
                @else
                    <span>No {{ strtolower($label) }} yet<br><small>{{ $w === 'start' ? 'How the shot opens' : 'How the shot ends' }}</small></span>
                @endif
            </div>
            @if ($f)
                <p class="muted small-text">{{ $f->title }} · v{{ $f->currentVersion?->version }} ·
                    <a href="{{ route('assets.show', [$project, $f]) }}" wire:navigate>Asset Library →</a></p>
                <div class="row wrap">
                    @if ($f->status !== 'approved')<button type="button" class="small primary" wire:click="frameStatus('{{ $w }}', 'approved')">✓ Approve</button>@endif
                    @if (! in_array($f->status, ['under_review'], true))<button type="button" class="small" wire:click="frameStatus('{{ $w }}', 'under_review')">{{ $f->status === 'approved' ? '↺ Back to review' : 'Send for review' }}</button>@endif
                    @if ($f->status !== 'rejected')<button type="button" class="small danger" wire:click="frameStatus('{{ $w }}', 'rejected')">✕ Reject</button>@endif
                    <a class="btn small" href="{{ route('review.frame', [$project, $shot, $w]) }}" wire:navigate title="Review findings, annotate and request a correction">✎ Review &amp; annotate</a>
                    <button type="button" class="small" wire:click="clearFrame('{{ $w }}')" wire:confirm="Remove this {{ strtolower($label) }} from the shot? The image stays in the Asset Library.">Remove</button>
                </div>
            @endif
            @error("frame_{$w}")<p class="error">{{ $message }}</p>@enderror

            <form wire:submit="uploadFrame('{{ $w }}')" class="frame-form" x-data="{ p: 0, up: false }" x-on:livewire-upload-start="up = true" x-on:livewire-upload-finish="up = false" x-on:livewire-upload-error="up = false" x-on:livewire-upload-progress="p = $event.detail.progress">
                <label class="field">⇧ Upload {{ $f ? 'a new version' : 'an image' }}<input type="file" wire:model="{{ $prop }}" accept="image/*"></label>
                <div class="meter" x-show="up"><i :style="`width:${p}%`"></i></div>
                @error($prop)<span class="error">{{ $message }}</span>@enderror
                <button type="submit" class="small" wire:loading.attr="disabled" wire:target="{{ $prop }},uploadFrame">Save {{ strtolower($label) }}</button>
            </form>
            <form wire:submit="useLibrary('{{ $w }}')" class="frame-form">
                <label class="field">▧ Or choose from the project
                    <select wire:model="library.{{ $w }}"><option value="">Choose image…</option>@foreach ($libraryImages as $img)<option value="{{ $img->id }}">{{ $img->title }}</option>@endforeach</select>
                </label>
                @error("library.{$w}")<span class="error">{{ $message }}</span>@enderror
                <button type="submit" class="small">Use image</button>
            </form>
            @if ($f && $f->versions->count() > 1)
                <details><summary class="small-text">{{ $f->versions->count() }} versions</summary>
                    <ul class="plain small-text">@foreach ($f->versions as $v)<li>v{{ $v->version }} — {{ $v->note }} <span class="muted">{{ $v->created_at->format('Y-m-d H:i') }}</span>@if ($v->id === $f->current_version_id) <b>(current)</b>@endif</li>@endforeach</ul>
                </details>
            @endif
        </div>
    @endforeach
</div>
<p class="muted small-text">ⓘ Both frames must be approved before the shot can be approved. Approving a frame also approves that image in the Asset Library. The storyboard stays on the right for comparison.</p>

<div class="panel">
    <h4>✦ Generate frames with AI <span class="muted">(fal.ai)</span></h4>
    @unless ($aiReady)
        <p class="small-text ai-off-inline"><span class="limited">⚠</span> {{ \App\Services\Generation\GenerationService::offMessage() }} Upload frames or choose them from the project meanwhile.</p>
    @endunless
    <label class="field">Model
        <select wire:model.live="ai.model">@foreach ($models as $id => $m)<option value="{{ $id }}">{{ $m['label'] }}</option>@endforeach</select>
    </label>
    <p class="muted small-text">References sent: the storyboard panel image, the approved main image of each character in the shot{{ $shot->start_frame_asset_id ? ', and the start frame (for the end frame)' : '' }}. Lighting and exposure targets are written into the prompt.</p>
    <label class="field">Director notes for AI (optional)<textarea wire:model.live.debounce.500ms="ai.notes" rows="2" maxlength="1000"></textarea><x-preset-field :fields="['asset|frame|description', 'asset|image|light', 'asset|image|composition', 'asset|frame|continuity']" title="Director notes for AI" /></label>
    <details><summary class="small-text">Prompt for the start frame (built from the shot)</summary><p class="mono small-text prompt-preview">{{ $promptStart }}</p></details>
    <p class="estimate">Estimated cost: <b>{{ $estimate !== null ? \App\Support\Coins::label($estimate) . ' per frame' : 'no price set' }}</b> · the result becomes a new Draft version of the frame.</p>
    @error('generate')<p class="error">{{ $message }}</p>@enderror
    <div class="row wrap">
        <button type="button" class="primary" wire:click="generate('start')" @disabled(! $aiReady)>✦ Generate start frame</button>
        <button type="button" wire:click="generate('end')" @disabled(! $aiReady)>✦ Generate end frame</button>
    </div>
    @foreach ($generations as $g)
        <div class="analysis-item" wire:key="g-{{ $g->id }}"><span><b>#{{ $g->id }}</b> {{ ucfirst($g->params['frame'] ?? 'start') }} frame <span class="status gen-{{ $g->status }}">{{ $g->statusLabel() }}</span> <small class="muted">{{ $g->created_at->diffForHumans() }}</small></span>
            @if ($g->error)<p class="error">{{ $g->error }}</p>@endif</div>
    @endforeach
</div>
@include('partials.cgux-shot-context')
