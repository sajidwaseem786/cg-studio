{{-- Review Center · shot frame — I08 Review vs Action + I10 visual annotation (vd38 / v35 markup of the V1.40 prototype). --}}
<div>
    <x-pagehead title="Review Center" :lead="$shot->code().' · '.\App\Models\Shot::FRAMES[$frame]" :project="$project">
        <a class="btn" href="{{ route('shots.show', [$project, $shot, 'tab' => 'frames']) }}" wire:navigate>← Back to Final Shot Image</a>
    </x-pagehead>
    @if ($notice)<p class="note" role="status">{{ $notice }}</p>@endif

    <div class="cg35">
        <div class="v35-panel">
            <div class="v35-row"><div class="v35-grow"><div class="v35-kicker">REVIEW CENTER / REVIEW VS ACTION</div><h2 style="margin:4px 0">{{ $asset->title }}</h2>
                <small>v{{ $version->version }} · {{ \App\Models\Asset::STATUSES[$asset->status] ?? $asset->status }}{{ $a->source_width ? ' · '.$a->source_width.' × '.$a->source_height.' px' : '' }}</small></div></div>

            <h3>Review findings</h3>
            <div class="v27two">
                @foreach (\App\Livewire\Review\FrameReview::CRITERIA as $k => $opts)
                    <div wire:key="crit-{{ $k }}">
                        <label>{{ $k }}
                            <select wire:model.live="findings.{{ $k }}.status" @disabled($locked)><option value="">Unreviewed</option><option>Pass</option><option>Reject</option></select>
                        </label>
                        @if (($findings[$k]['status'] ?? '') === 'Reject')
                            <select wire:model.live="findings.{{ $k }}.reason" aria-label="{{ $k }} reason" @disabled($locked)><option value="">Reason…</option>@foreach ($opts as $o)<option>{{ $o }}</option>@endforeach @if (! in_array($findings[$k]['reason'] ?? '', $opts, true) && ($findings[$k]['reason'] ?? '') !== '')<option>{{ $findings[$k]['reason'] }}</option>@endif</select>
                        @endif
                    </div>
                @endforeach
            </div>
            <label>Review notes<textarea rows="2" wire:model.blur="notes" maxlength="3000" @disabled($locked)></textarea></label>
        </div>

        <div class="v35-panel vd38-panel" x-data="cgAnnotator(@js($a->marks ?? []), @js($locked))">
            <div class="v35-kicker">I10 · INTELLIGENT VISUAL DIRECTION (includes I08.1)</div>
            <h3>Show what to change</h3>
            <p>Choose a tool, then drag on the image. Start the camera arrow at the desired viewpoint (circle X), end it toward the background. Draw a dashed box to correct an error. Choose Square X to erase an object and drag around its entire region. The solid X box means removal, not general correction. Movement and alignment arrows indicate motion or alignment. Region limits an instruction; freehand sketches a path. Point note marks a location. Annotation eraser removes the nearest mark, not image pixels. Add a short instruction if useful.</p>
            <div class="v35-row vd38-tools" role="toolbar" aria-label="Annotation tools">
                @foreach (\App\Services\Review\Annotations::TOOLS as $k => $label)
                    <button type="button" @click="tool = '{{ $k }}'" :aria-pressed="tool === '{{ $k }}'" @disabled($locked)>{{ $label }}</button>
                @endforeach
            </div>
            <label>Instruction for next mark (optional)<input x-model="note" maxlength="300" placeholder="e.g. reveal more of the window" @disabled($locked)></label>
            <x-guides-toggle />
            <div class="vd38-stage v141-frame" wire:ignore x-bind:class="$store.cgGuides.classes()">
                <img src="{{ route('assets.file', $version) }}" alt="Image under review: {{ $asset->title }}">
                <span class="v141-guides"><i></i></span>
                <svg class="vd38-overlay" x-ref="board" viewBox="0 0 1000 600" preserveAspectRatio="none" aria-label="Annotation drawing surface" style="touch-action:none"
                    @pointerdown="down($event)" @pointermove="move($event)" @pointerup="up($event)" @pointercancel="drag = null" x-html="svg" @if ($locked) data-locked="true" @endif></svg>
            </div>
            <div class="v35-row" wire:ignore>
                <small x-text="marks.length + ' mark(s) · overlays never modify source pixels'"></small>
                <button type="button" @click="undo()" :disabled="locked || !marks.length">Undo</button>
                <button type="button" @click="clear()" :disabled="locked || !marks.length">Clear marks</button>
            </div>
            <div wire:ignore>
                <template x-for="(m, i) in marks" :key="i + m.kind + m.x + m.y">
                    <div class="v35-row"><small x-text="(i + 1) + '. ' + (@js(\App\Services\Review\Annotations::TOOLS)[m.kind]) + (m.note ? ' — ' + m.note : '')"></small><button type="button" @click="remove(i)" :disabled="locked">Remove</button></div>
                </template>
            </div>

            @if ($mask)
                <div class="v35-panel" style="margin:8px 0">
                    <b>Square X removal mask · {{ count($mask['regions']) }} region(s)</b>
                    <p>White = erase; black = preserve. Only Square X marks enter this mask. The source image remains unchanged. Mask uses source-image coordinates.</p>
                    <svg viewBox="0 0 1000 600" width="180" style="max-width:100%;height:auto;background:#000;border:1px solid #405763" role="img" aria-label="Removal mask preview"><rect width="1000" height="600" fill="black"/>@foreach ($mask['regions'] as $r)<rect x="{{ $r['x'] * 1000 }}" y="{{ $r['y'] * 600 }}" width="{{ $r['width'] * 1000 }}" height="{{ $r['height'] * 600 }}" fill="white"/>@endforeach</svg>
                    <div class="v35-row"><small>{{ $mask['width'] && $mask['height'] ? $mask['width'].' × '.$mask['height'].' px' : 'Source dimensions unavailable' }}</small>
                        @if ($a->exists && $mask['width'])<a class="btn" href="{{ route('review.mask', $a) }}" download>Download removal mask PNG</a>@endif</div>
                    <small>Removal requires the original target image as the mask source, even when optional secondary reuse is off. An active Square X prevents approval of this version.</small>
                </div>
            @endif

            <label><input type="checkbox" wire:model.live="reuse" @disabled($locked)> Reuse rejected image as a correction reference (optional)</label>
            <small>Approved identity and scene references remain primary.</small>
            <div class="v35-row">
                <button type="button" wire:click="$toggle('showPrompt')">{{ $showPrompt ? 'Hide' : 'Preview' }} correction prompt</button>
                <button type="button" wire:click="restorePrompt" @disabled($locked)>Restore automatic prompt</button>
            </div>
            @if ($showPrompt)
                @if ($locked)
                    <label>Correction prompt<textarea rows="7" readonly>{{ $prompt }}</textarea></label>
                @else
                    <label>Correction prompt — editable
                        <textarea rows="7" wire:model.blur="promptEdit" placeholder="{{ $prompt }}" x-init="if (!$el.value) $el.value = @js($prompt)" wire:key="prompt-{{ md5($prompt) }}"></textarea></label>
                    <small>Mandatory Square X removal and preservation instructions are always appended to an edited prompt.</small>
                @endif
            @endif
            <small>Free to annotate and review. Reject &amp; Correct saves the correction; only a separate confirmed quotation can generate a new take.</small>

            <div class="v35-row" style="margin-top:10px">
                @if (! $locked)
                    <button type="button" class="primary" wire:click="approve">Approve &amp; Lock</button>
                    <button type="button" wire:click="rejectAndCorrect" wire:confirm="Reject this version and save the correction? This is free.">Reject &amp; Correct</button>
                @elseif ($a->status === 'saved')
                    <button type="button" class="primary" wire:click="openQuote">Review regeneration quotation</button>
                @elseif ($a->status === 'used')
                    <small>Correction used for generation #{{ $a->ai_generation_id }} — the new take arrives as a separate Draft version.</small>
                @endif
            </div>

            @if ($quoting)
                <div class="v35-panel" role="dialog" aria-label="Regeneration quotation" style="margin-top:10px">
                    <b>Regeneration quotation · {{ $shot->code() }} {{ strtolower(\App\Models\Shot::FRAMES[$frame]) }}</b>
                    <label>Model<select wire:model.live="model">@foreach ($models as $id => $m)<option value="{{ $id }}">{{ $m['label'] ?? $id }}</option>@endforeach</select></label>
                    <p>Estimated cost: <b>{{ $estimate !== null ? \App\Support\Coins::label($estimate) : 'unknown' }}</b> (fal.ai list price) · result is a new Draft version · no automatic retry.</p>
                    @if ($mask)<p class="v27hint">ⓘ Square X correction: the removal mask (white = remove, black = preserve) is sent with the source image to a mask-based fill model. Areas outside the mask are preserved; other written corrections in the prompt are guidance only.</p>@endif
                    <div class="v35-row">
                        <button type="button" class="primary" wire:click="confirmRegeneration" wire:confirm="Confirm a paid fal.ai generation (about {{ $estimate !== null ? \App\Support\Coins::label($estimate) : 'unknown cost' }})?" @disabled(! \App\Services\Ai\FalClient::configured())>Confirm &amp; generate</button>
                        <button type="button" wire:click="$set('quoting', false)">Cancel</button>
                    </div>
                </div>
            @endif
        </div>
    </div>
</div>
