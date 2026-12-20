<div @if ($running) wire:poll.4s @endif>
    <div class="pagehead">
        <div>
            <div class="eyebrow"><a href="{{ route('storyboards.board', [$project, $storyboard]) }}" wire:navigate>← {{ strtoupper($storyboard->name) }}</a></div>
            <h1>{{ $panel->code() }}</h1>
            <p class="muted">{{ $scene?->heading ?? $panel->location }} · {{ $panel->framingLabel() }}</p>
        </div>
        <div class="row head-actions">
            @if ($prev)<a class="btn small" href="{{ route('storyboards.panel', [$project, $storyboard, $prev->id]) }}" wire:navigate>‹ Previous</a>@endif
            @if ($next)<a class="btn small" href="{{ route('storyboards.panel', [$project, $storyboard, $next->id]) }}" wire:navigate>Next ›</a>@endif
            <span class="status status-{{ $panel->status }}">{{ $panel->statusLabel() }}</span>
        </div>
    </div>
    <x-cgux-bar />
    @if ($notice)<p class="note" role="status">{{ $notice }}</p>@endif

    <div class="detail-grid">
        <div>
            <div class="panel preview sb-preview">
                @if ($panel->asset?->currentVersion)
                    <div class="v141-frame" x-data x-bind:class="$store.cgGuides.classes()"><img src="{{ route('assets.file', $panel->asset->currentVersion) }}" alt="Storyboard {{ $panel->code() }}"><span class="v141-guides"><i></i></span></div>
                    <x-guides-toggle />
                @else
                    <div class="doc-preview"><span aria-hidden="true">▦</span><p>No image yet — upload one, make a free quick sketch, or generate with AI.</p></div>
                @endif
            </div>

            <div class="panel">
                <h4>Review</h4>
                <div class="row wrap">
                    @if ($panel->status !== 'under_review' && $panel->status !== 'approved')<button type="button" wire:click="setStatus('under_review')">Send for review</button>@endif
                    @if ($panel->status !== 'approved')<button type="button" class="primary" wire:click="setStatus('approved')">✓ Approve panel</button>@endif
                    @if ($panel->status !== 'rejected')<button type="button" class="danger" wire:click="setStatus('rejected')">✕ Reject</button>@endif
                    @if ($panel->status === 'approved')<button type="button" wire:click="setStatus('under_review')">↺ Back to review</button>@endif
                    <a class="btn" href="{{ route('storyboards.reference', [$project, $storyboard, $panel]) }}" wire:navigate>◫ Shot reference view</a>
                </div>
                @error('status')<p class="error">{{ $message }}</p>@enderror
                <p class="muted small-text">Approving the panel approves its current image version in the Asset Library. A new image or a changed shot sends it back to review.</p>
            </div>

            <div class="panel">
                <h4>Panel image</h4>
                <div class="image-actions">
                    <form wire:submit="uploadImage" x-data="{ p: 0, up: false }" x-on:livewire-upload-start="up = true" x-on:livewire-upload-finish="up = false" x-on:livewire-upload-error="up = false" x-on:livewire-upload-progress="p = $event.detail.progress">
                        <label class="field">⇧ Upload or replace (drawings, photos, frames)<input type="file" wire:model="upload" accept="image/*"></label>
                        <div class="meter" x-show="up"><i :style="`width:${p}%`"></i></div>
                        @error('upload')<span class="error">{{ $message }}</span>@enderror
                        <button type="submit" class="small" wire:loading.attr="disabled" wire:target="upload,uploadImage">Save image</button>
                    </form>
                    <form wire:submit="useLibrary">
                        <label class="field">▧ Use an image from the project
                            <select wire:model="libraryAsset"><option value="">Choose image…</option>@foreach ($libraryImages as $img)<option value="{{ $img->id }}">{{ $img->title }}</option>@endforeach</select>
                        </label>
                        @error('libraryAsset')<span class="error">{{ $message }}</span>@enderror
                        <button type="submit" class="small">Link image</button>
                    </form>
                    <div>
                        <p class="field">✎ Quick sketch <span class="tip" title="Draws a simple placeholder panel from the shot size, angle, movement and action. Free and instant — not AI.">ⓘ</span></p>
                        <button type="button" class="small" wire:click="sketch" wire:loading.attr="disabled">Make quick sketch</button>
                    </div>
                </div>
                @if ($panel->asset)
                    <h4 style="margin-top:14px">Versions</h4>
                    <table class="table">
                        <tbody>
                            @foreach ($panel->asset->versions as $v)
                                <tr wire:key="v-{{ $v->id }}" @class(['current-row' => $v->id === $panel->asset->current_version_id])>
                                    <td><b>v{{ $v->version }}</b> @if ($v->id === $panel->asset->current_version_id)<span class="chip">Current</span>@endif @if ($v->id === $panel->asset->approved_version_id)<span class="status status-approved">Approved</span>@endif</td>
                                    <td class="muted">{{ $v->note }}</td>
                                    <td class="muted">{{ $v->created_at->format('Y-m-d H:i') }}</td>
                                    <td>@if ($v->id !== $panel->asset->current_version_id)<button type="button" class="small" wire:click="useVersion({{ $v->id }})">Use this</button>@endif</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
        </div>

        <div>
            <form wire:submit="save" class="panel">
                <h4>Shot details</h4>
                <p class="field">Shot size <span class="tip" title="How much of the scene the camera shows.">ⓘ</span></p>
                <div class="framing-picker" role="radiogroup" aria-label="Shot size">
                    @foreach (\App\Models\StoryboardPanel::FRAMINGS as $key => [$label, $abbr, $help])
                        <label class="framing-option {{ $form['framing'] === $key ? 'on' : '' }}" title="{{ $help }}">
                            <input type="radio" wire:model.live="form.framing" value="{{ $key }}">
                            @include('partials.framing-icon', ['framing' => $key])
                            <span>{{ $abbr }}</span>
                        </label>
                    @endforeach
                </div>
                <x-preset-field :fields="['camera|size', 'camera|configuration', 'camera|perspective']" attr="framing" scope=".framing-picker" title="Camera size" />
                <p class="muted small-text">ⓘ {{ \App\Models\StoryboardPanel::FRAMINGS[$form['framing']][0] }} — {{ \App\Models\StoryboardPanel::FRAMINGS[$form['framing']][2] }}</p>
                <div class="grid2 tight">
                    <label class="field">Shot #<input type="text" wire:model="form.shot_number" maxlength="10">@error('form.shot_number')<span class="error">{{ $message }}</span>@enderror</label>
                    <label class="field">Duration (seconds)<input type="number" step="0.5" min="0.5" wire:model="form.duration_seconds">@error('form.duration_seconds')<span class="error">{{ $message }}</span>@enderror</label>
                    <label class="field">Camera angle<select wire:model="form.angle">@foreach (\App\Models\StoryboardPanel::ANGLES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select><x-preset-field fields="camera|angle" attr="angle" title="Camera angle" /></label>
                    <label class="field">Camera movement<select wire:model="form.movement">@foreach (\App\Models\StoryboardPanel::MOVEMENTS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select><x-preset-field :fields="['camera|movement', 'camera|rig']" attr="movement" title="Camera movement" /></label>
                </div>
                <label class="field">Action<textarea wire:model="form.action" rows="3" maxlength="2000"></textarea><x-preset-field :fields="['asset|final|description', 'asset|performance|action', 'asset|character|pose', 'asset|character|gaze']" title="Action / pose / performance" /></label>
                <label class="field">Dialogue in this shot (optional)<textarea wire:model="form.dialogue" rows="2" maxlength="2000"></textarea></label>
                <label class="field">Characters (comma separated)<input type="text" wire:model="form.characters" maxlength="500"></label>
                <label class="field">Director notes<textarea wire:model="form.notes" rows="2" maxlength="2000"></textarea><x-preset-field :fields="['asset|video|continuity', 'asset|video|avoid', 'asset|image|composition', 'asset|character|expression']" title="Director notes" /></label>
                <button type="submit" class="primary">Save panel</button>
            </form>

            <form wire:submit="generate" class="panel">
                <h4>✦ AI storyboard frame</h4>
                @unless ($aiReady)
                    <p class="small-text ai-off-inline"><span class="limited">⚠</span> {{ \App\Services\Generation\GenerationService::offMessage() }} Use upload or quick sketch meanwhile.</p>
                @endunless
                <div class="grid2 tight">
                    <label class="field">Model
                        <select wire:model.live="ai.model">@foreach ($models as $id => $m)<option value="{{ $id }}">{{ $m['label'] }}</option>@endforeach</select>
                    </label>
                    <label class="field">Drawing style
                        <select wire:model.live="ai.style">@foreach (\App\Services\Ai\StoryboardImageGenerator::STYLES as $k => [$l])<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
                    </label>
                </div>
                @if ($models[$ai['model']]['needs_references'] ?? false)
                    <p class="field">Character consistency <span class="tip" title="The approved main images of the characters in this shot are sent so faces and costumes match.">ⓘ</span></p>
                    @if ($characterRefs->isEmpty())
                        <p class="muted small-text">No approved character images for this shot yet. Approve the characters’ looks first (Characters), or choose the text-only model.</p>
                    @else
                        <div class="mini-refs">@foreach ($characterRefs as $r)@if ($r->currentVersion)<img src="{{ route('assets.file', $r->currentVersion) }}" alt="{{ $r->title }}" title="{{ $r->title }}">@endif @endforeach</div>
                    @endif
                @endif
                <label class="field">Director notes for AI (optional)<textarea wire:model.live.debounce.500ms="ai.notes" rows="2" maxlength="1000"></textarea><x-preset-field :fields="['asset|frame|description', 'asset|image|composition', 'asset|image|light']" title="Notes for the AI sketch" /></label>
                <details><summary class="small-text">Prompt sent for generation (built from the shot details)</summary><p class="mono small-text prompt-preview">{{ $promptPreview }}</p></details>
                <p class="estimate">Estimated cost: <b>{{ $estimate !== null ? \App\Support\Coins::label($estimate) : 'no price set' }}</b> · result becomes a new Draft version of this panel.</p>
                @error('generate')<p class="error">{{ $message }}</p>@enderror
                <button type="submit" class="primary" @disabled(! $aiReady)>✦ Generate frame</button>
                @foreach ($generations as $g)
                    <div class="analysis-item" wire:key="g-{{ $g->id }}"><span><b>#{{ $g->id }}</b> <span class="status gen-{{ $g->status }}">{{ $g->statusLabel() }}</span> <small class="muted">{{ $g->created_at->diffForHumans() }}</small></span>
                        @if ($g->error)<p class="error">{{ \App\Support\ProviderText::neutral($g->error) }}</p>@endif</div>
                @endforeach
            </form>
        </div>
    </div>
</div>
