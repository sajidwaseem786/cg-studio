{{-- I11 · Multi-speaker dialogue & lip sync (i140 markup of the V1.40 prototype). --}}
<div>
    <x-pagehead title="Multi-speaker dialogue & lip sync" :lead="$shot->code().' · '.rtrim(rtrim(number_format((float) $shot->duration_seconds, 1), '0'), '.').'s · '.count($speakers).'/5 speakers'" :project="$project">
        <a class="btn" href="{{ route('generation.shot', [$project, $shot]) }}" wire:navigate>← Final Video</a>
    </x-pagehead>
    @if ($notice)<p class="note" role="status">{{ $notice }}</p>@endif
    <div class="i140">
        <small>I11 · MULTI-SPEAKER DIALOGUE &amp; LIP SYNC</small>
        <p>Dialogue is imported automatically from the dialogue lines assigned to this shot. Timing is shot-relative. Changes here are shot overrides, not edits to the screenplay. Reorder cards left-to-right; the identity stays with the character, not the position.</p>
        <label>Source video
            <select wire:model.live="source"><option value="">Select a video take</option>@foreach ($candidates as $v)<option value="{{ $v->id }}">{{ $v->asset->title }} · v{{ $v->version }} · {{ \App\Models\Asset::STATUSES[$v->asset->status] ?? $v->asset->status }}</option>@endforeach</select>
        </label>
        @if ($src?->asset?->status === 'rejected')<label><input style="width:auto" type="checkbox" wire:model.live="reuse"> Reuse rejected video as correction source</label>@endif

        <div class="icards">
            @foreach ($order as $i => $n)
                <div class="icard" wire:key="card-{{ $n }}">
                    <b>{{ $i + 1 }}. {{ $speakers[$n] ?? $n }}</b>
                    <p>Identity · {{ count($anchors[$n] ?? []) }} anchor(s)</p>
                    <p><small>♪ {{ $speakerVoices[$n] ?? 'No character voice preset — existing voice workflow' }}</small></p>
                    <div class="irow">
                        <button type="button" wire:click="move('{{ $n }}', -1)" @disabled($i === 0) aria-label="Move {{ $speakers[$n] ?? $n }} left">←</button>
                        <button type="button" wire:click="move('{{ $n }}', 1)" @disabled($i === count($order) - 1) aria-label="Move {{ $speakers[$n] ?? $n }} right">→</button>
                        <button type="button" wire:click="$set('target', '{{ $n }}')">{{ $target === $n ? 'Selected' : 'Place anchor' }}</button>
                        @if (! empty($anchors[$n]))<button type="button" wire:click="clearAnchors('{{ $n }}')">Clear anchors</button>@endif
                    </div>
                </div>
            @endforeach
        </div>
        <div class="irow">
            <button type="button" wire:click="$set('target', '')">Finish placing anchor / play video</button>
            <button type="button" wire:click="$toggle('hideTags')">{{ $hideTags ? 'Show' : 'Hide' }} identity tags</button>
            <button type="button" wire:click="resetOrder">Reset screen order</button>
            <label>Anchor time (seconds)<input type="number" min="0" max="{{ $shot->duration_seconds }}" step="0.1" wire:model.blur="anchorTime"></label>
        </div>
        <div class="istage" style="position:relative" x-data
            @click="if ($wire.target && !$event.target.closest('video')) { const b = $el.getBoundingClientRect(); $wire.placeAnchor(($event.clientX - b.left) / b.width, ($event.clientY - b.top) / b.height) }">
            @if ($src)
                <video src="{{ route('assets.file', $src) }}" controls playsinline preload="metadata" style="width:100%;display:block"></video>
                @if ($target)<div style="position:absolute;inset:0 0 42px;cursor:crosshair" aria-label="Place identity anchor"></div>@endif
            @else
                <svg viewBox="0 0 800 420"><rect width="800" height="420" fill="#253f4c"/><text x="20" y="30" fill="#dbe7eb" font-size="17">SCHEMATIC · NOT GENERATED FOOTAGE</text>
                    @foreach (array_slice($order, 0, 5) as $i => $n)@php($x = 800 * ($i + 1) / (min(count($order), 5) + 1))<circle cx="{{ $x }}" cy="155" r="37" fill="#c7a58c"/><path d="M{{ $x - 58 }} 380V255Q{{ $x - 58 }} 205 {{ $x }} 205Q{{ $x + 58 }} 205 {{ $x + 58 }} 255V380Z" fill="#7d9ba8"/>@endforeach
                </svg>
            @endif
            @unless ($hideTags)
                @foreach ($order as $i => $n)
                    @php($p = collect($anchors[$n] ?? [])->last() ?? ['x' => ($i + 1) / (count($order) + 1), 'y' => .28])
                    <span class="itag" style="left:{{ $p['x'] * 100 }}%;top:{{ $p['y'] * 100 }}%">{{ $speakers[$n] ?? $n }}</span>
                @endforeach
            @endunless
        </div>
        <small>Click a face after selecting its character card. Use additional time anchors to describe movement; this is manual identity mapping, not automatic face tracking. Tags are metadata and never burned into media.</small>

        <h3>Screenplay dialogue</h3>
        @forelse ($lines as $l)
            <div class="icard" wire:key="line-{{ $l['id'] }}">
                <b>{{ $l['label'] }} · line {{ $l['id'] }}{{ $l['override'] ? ' · shot override' : '' }}</b>
                <label><input type="checkbox" style="width:auto" @checked($l['enabled']) wire:change="setLine({{ $l['id'] }}, 'enabled', $event.target.checked)"> Target this dialogue line</label>
                @php($tm = $trackModels[$l['id']] ?? null)
                @if ($tm)
                    {{-- I12: per-speaker dialogue audio, generated / reviewed / approved individually --}}
                    <div class="irow">
                        @if (isset($speakerVoices[$l['speaker']]) && $perfPresets->isNotEmpty())
                            <label style="flex:1">Performance preset<select wire:change="setLinePerformance({{ $l['id'] }}, $event.target.value)"><option value="">Character default delivery</option>@foreach ($perfPresets as $pp)<option value="{{ $pp->id }}" @selected(($tm->voice['performance_preset_id'] ?? null) === $pp->id)>{{ $pp->name }}</option>@endforeach</select></label>
                        @endif
                        @php($vcfg = \App\Services\Generation\GenerationService::model('voice_models', $tm->effectiveVoice()['model'] ?? null))
                        @php($lest = \App\Services\Generation\GenerationService::estimate($vcfg, mb_strlen((string) $tm->text)))
                        <button type="button" wire:click="generateLine({{ $l['id'] }})" wire:confirm="Generate this line for {{ $l['label'] }} with a paid fal.ai request ({{ $lest !== null ? 'about ' . \App\Support\Coins::label($lest) : 'price not set' }})? Existing approved audio is kept; the result is a new version." @disabled(! $tm->effectiveVoice() || ! \App\Services\Ai\FalClient::configured())>✦ Generate line audio · {{ $lest !== null ? \App\Support\Coins::label($lest) : '—' }}</button>
                    </div>
                    @if ($tm->asset?->currentVersion)
                        <audio src="{{ route('assets.file', $tm->asset->currentVersion) }}" controls preload="none" style="width:100%"></audio>
                        <div class="irow"><small>Audio: {{ \App\Models\Asset::STATUSES[$tm->asset->status] ?? $tm->asset->status }} · {{ $tm->asset->versions()->count() }} version(s)</small>
                            @if ($tm->asset->status !== 'approved')<button type="button" wire:click="reviewLine({{ $l['id'] }}, 'approved')">✓ Approve audio</button>@endif
                            @if ($tm->asset->status !== 'rejected')<button type="button" wire:click="reviewLine({{ $l['id'] }}, 'rejected')">✕ Reject</button>@endif</div>
                    @endif
                @endif
                <label>Dialogue<textarea rows="2" wire:change="setLine({{ $l['id'] }}, 'text', $event.target.value)" maxlength="2000">{{ $l['text'] }}</textarea></label>
                <div class="irow">
                    <label style="flex:2">Voice reference / preset<input value="{{ $l['voice'] }}" wire:change="setLine({{ $l['id'] }}, 'voice', $event.target.value)" maxlength="200"></label>
                    <label style="flex:1">Start (s)<input type="number" step="0.1" min="0" value="{{ $l['start'] }}" wire:change="setLine({{ $l['id'] }}, 'start', $event.target.value)"></label>
                    <label style="flex:1">Duration (s)<input type="number" step="0.1" min="0" value="{{ $l['duration'] }}" wire:change="setLine({{ $l['id'] }}, 'duration', $event.target.value)"></label>
                </div>
                <button type="button" wire:click="resetLine({{ $l['id'] }})">Restore screenplay defaults</button>
            </div>
        @empty
            <p>No dialogue lines on this shot. <a href="{{ route('generation.shot', [$project, $shot, 'tab' => 'audio']) }}" wire:navigate>Add them in Dialogue &amp; Performance.</a></p>
        @endforelse
        <label>Direction notes<textarea wire:model.blur="notes" maxlength="3000"></textarea></label>
        <details><summary>Preview machine instructions / identity mapping</summary><pre style="white-space:pre-wrap;overflow-wrap:anywhere">{{ json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre></details>

        <h3>Readiness</h3>
        @forelse ($issues as $x)<p class="iwarn">! {{ $x }}</p>@empty<p class="iok">Setup ready for a quotation.</p>@endforelse
        <div class="irow">
            <button type="button" wire:click="save">Save setup · Free</button>
            <button type="button" wire:click="$set('quoting', true)" @disabled($issues)>Review quotation</button>
        </div>
        @if ($quoting && ! $issues)
            <div class="v35-panel" role="dialog" aria-label="Quotation">
                <label>Model<select wire:model.live="lipModel">@foreach ($lipModels as $id => $m)<option value="{{ $id }}">{{ $m['label'] }}</option>@endforeach</select></label>
                <label>Line to lip-sync (approved audio only)<select wire:model.live="lineId"><option value="">Choose a line…</option>@foreach ($syncable as $t)<option value="{{ $t->id }}">{{ \Illuminate\Support\Str::title(mb_strtolower((string) $t->character_name)) }} · {{ \Illuminate\Support\Str::limit($t->text, 60) }}</option>@endforeach</select></label>
                @if ($syncable->isEmpty())<p class="iwarn">! No line has approved audio yet. Generate or upload the line audio in Dialogue &amp; Performance and approve it.</p>@endif
                <p>Estimated cost: <b>{{ $lipEstimate !== null ? \App\Support\Coins::label($lipEstimate) : 'unknown' }}</b> (fal.ai list price, billed per source second in 5-second steps) · one speaker per request · result is a new pending take · no automatic retry.</p>
                <p class="v27hint">ⓘ The model moves the mouth of the visible speaking face to the chosen line. With several faces in frame, check the identity anchors and review the result carefully; repeat for each speaker if needed.</p>
                <button type="button" class="primary" wire:click="confirmLipSync" wire:confirm="Confirm a paid fal.ai lip-sync request (about {{ $lipEstimate !== null ? \App\Support\Coins::label($lipEstimate) : 'unknown cost' }})?" @disabled(! $lineId || ! \App\Services\Ai\FalClient::configured())>Confirm &amp; generate</button>
                <button type="button" wire:click="$set('quoting', false)">Close</button>
            </div>
        @endif
        <small>Setup is free. Only a confirmed quotation is charged. Results arrive as new pending takes; the source is never changed.</small>
    </div>
</div>
