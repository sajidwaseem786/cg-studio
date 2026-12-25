{{-- V1.43 AM-045I — ChatGPT prompt composer in the existing responsive drawer (bottom sheet on phones). Local actions are free. --}}
<div data-cg143-composer>
    @if ($open)
        <aside class="cgux-drawer cg143-drawer" role="dialog" aria-labelledby="cg143-title" wire:keydown.escape="close">
            <div class="cgux-drawerhead">
                <div><small>V1.43 · CHATGPT PROMPT</small><h3 id="cg143-title">Writing prompt</h3></div>
                <button type="button" class="cgux-close" wire:click="close" aria-label="Close the writing prompt">✕</button>
            </div>
            <div class="cgux-manager">
                <div class="cg143-tabs" role="tablist">
                    @foreach (['write' => 'Write', 'settings' => 'Settings', 'response' => 'Response'] as $k => $l)
                        <button type="button" role="tab" aria-selected="{{ $tab === $k ? 'true' : 'false' }}" wire:click="$set('tab', '{{ $k }}')">{{ $l }}</button>
                    @endforeach
                </div>

                @if ($notice)<div class="note" role="status">{{ $notice }}</div>@endif
                @if ($problems)
                    <div class="cg143-errors" role="alert"><b>Please check</b><ul>@foreach ($problems as $e)<li>{{ $e }}</li>@endforeach</ul></div>
                @endif

                @if ($diff)
                    <div class="cg143-diff" role="region" aria-label="Differences in the managed instructions">
                        <b>Your edit vs. the new instructions</b>
                        <pre>@foreach ($diff['lines'] as [$op, $line])<span class="{{ $op === '+' ? 'add' : ($op === '-' ? 'del' : '') }}">{{ $op === '=' ? ' ' : $op }} {{ $line }}</span>
@endforeach</pre>
                        <div class="row" style="gap:8px;flex-wrap:wrap">
                            @if ($diff['apply'] ?? false)
                                <button type="button" class="primary" wire:click="apply(true)">Replace with the new prompt</button>
                            @else
                                <button type="button" class="primary" wire:click="insert('{{ $diff['mode'] }}', true)">Replace my edit</button>
                            @endif
                            <button type="button" wire:click="keepEdit">Keep my edit</button>
                        </div>
                    </div>
                @endif

                @if ($tab === 'write')
                    <div class="cg143-modes">
                        @foreach (['create' => ['Create Writing', 'Develop an idea into a story and screenplay'], 'analyse' => ['Analyse Writing', 'Extract an existing screenplay faithfully']] as $k => [$label, $hint])
                            <button type="button" wire:click="insert('{{ $k }}')" @disabled(! $canEdit) @class(['cg143-mode', 'recommended' => $recommended === $k, 'active' => $mode === $k])
                                aria-pressed="{{ $mode === $k ? 'true' : 'false' }}">
                                <b>{{ $label }}</b><small>{{ $hint }}</small>
                                @if ($recommended === $k)<em>Recommended</em>@endif
                            </button>
                        @endforeach
                    </div>
                    <p class="cg143-help">One click inserts the matching instructions into the composer. A second click updates the same block. Nothing is sent, charged, imported or approved.</p>

                    <label class="field">Writing — idea, notes or screenplay (kept separately from the instructions)
                        <textarea wire:model.blur="source" rows="6" maxlength="{{ config('v143.limits.source_chars') }}" @disabled(! $canEdit) placeholder="Paste your idea or screenplay here"></textarea>
                    </label>
                    <div class="cg143-files">
                        <b>Attachments</b>
                        @forelse ($files as $f)
                            <span class="cg142-tag">{{ $f['name'] }}
                                <button type="button" class="small" wire:click="useAttachmentText({{ $f['id'] }})" title="Extract the text into the writing field (free, local)">Use text</button>
                                <button type="button" class="small" wire:click="detach({{ $f['id'] }})" aria-label="Remove {{ $f['name'] }} from this prompt (the file is kept)">✕</button>
                            </span>
                        @empty
                            <small class="muted">None. Scripts: {{ implode(', ', array_map(fn ($e) => '.'.$e, config('v143.attachment_types'))) }} · up to 128 MB.</small>
                        @endforelse
                        @if ($canEdit)
                            <div class="row" style="gap:8px;flex-wrap:wrap;margin-top:6px">
                                <label class="btn small">Upload script<input type="file" class="sr-only" wire:model="upload" accept=".txt,.md,.fountain,.pdf,.docx,.fdx"></label>
                                <button type="button" class="small" x-on:click="$dispatch('open-quick-load', {target: 'writing-source', type: 'any', multiple: true})">Quick Load</button>
                            </div>
                            <div wire:loading wire:target="upload" class="muted">Uploading…</div>
                        @endif
                    </div>

                    <label class="field">Composer — instructions you send to ChatGPT
                        <textarea wire:model.blur="composer" rows="10" @disabled(! $canEdit) data-cg143-composer-text></textarea>
                    </label>
                    @if ($blockEdited)<p class="cg143-flag">You edited the managed instructions — your edit is kept. A new click shows the differences before anything is replaced.</p>@endif
                    @if ($blockStale)<p class="cg143-flag">Project settings or the writing changed since the instructions were inserted. Click {{ $mode === 'create' ? 'Create' : 'Analyse' }} Writing again to update them.</p>@endif

                    @include('livewire.writing.partials.copy', ['text' => $this->copyText()])
                    @if ($canEdit)
                        <button type="button" wire:click="extractSource" title="Free, local: recognises a standard or Markdown screenplay in the writing field">Prepare from the writing field (free)</button>
                    @endif
                @endif

                @if ($tab === 'settings' && $c)
                    <h4>Compiled prompt · {{ $mode === 'create' ? 'Create' : 'Analyse' }} Writing · template v{{ $c['version'] }}</h4>
                    @if ($c['unresolved'])
                        <div class="cg143-errors"><b>Unresolved inputs</b> — shown to ChatGPT as “not provided”, never invented:<ul>@foreach ($c['unresolved'] as $u)<li>{{ $u }}</li>@endforeach</ul></div>
                    @endif
                    @if ($c['conflicts'])
                        <div class="cg142-conflict"><b>Settings to review</b><ul>@foreach ($c['conflicts'] as $x)<li>{{ $x }}</li>@endforeach</ul></div>
                    @endif
                    @if ($editing)
                        <label class="field">Edit the prompt (local)<textarea wire:model="edited" rows="14"></textarea></label>
                    @else
                        <pre class="cg143-preview" tabindex="0" aria-label="Prompt preview">{{ $c['text'] }}</pre>
                    @endif
                    <div class="row" style="gap:8px;flex-wrap:wrap">
                        <button type="button" wire:click="$set('editing', false)" aria-pressed="{{ $editing ? 'false' : 'true' }}">Preview</button>
                        @if ($canEdit)<button type="button" wire:click="startEdit" aria-pressed="{{ $editing ? 'true' : 'false' }}">Edit</button>@endif
                        @if ($canEdit)<button type="button" class="primary" wire:click="apply">Apply to composer</button>@endif
                    </div>
                    @include('livewire.writing.partials.copy', ['text' => $this->copyText()])
                    <p class="cg143-help">Pinned: {{ $c['pins']['template'] }} · {{ $c['pins']['schema'] }}{{ $c['pins']['story'] ? ' · '.$c['pins']['story'] : '' }}{{ $c['pins']['presets'] ? ' · '.count($c['pins']['presets']).' preset value(s)' : '' }}. Preview, Edit, Copy and Apply never contact a provider.</p>
                @endif

                @if ($tab === 'response')
                    <h4>External ChatGPT (free)</h4>
                    <p class="cg143-help">Paste the complete response (JSON or screenplay) or upload the file. CG Studio validates it locally and shows a preview — nothing is written until you choose Quick Fill.</p>
                    <label class="field">Response<textarea wire:model="response" rows="8" @disabled(! $canEdit)></textarea></label>
                    @if ($canEdit)
                        <div class="row" style="gap:8px;flex-wrap:wrap">
                            <label class="btn small">Upload response file<input type="file" class="sr-only" wire:model="responseFile" accept=".json,.txt,.md,.fountain"></label>
                            <button type="button" class="primary" wire:click="importResponse">Validate &amp; preview</button>
                        </div>
                    @endif

                    <h4 style="margin-top:16px">Integrated writing assistant (quoted)</h4>
                    @if (! $live)
                        <p class="cg143-flag">Simulation — live mode is not enabled on this server. Results are produced locally for testing and are not a live AI result.</p>
                    @endif
                    @if (! $priced)
                        <p class="cg143-help">No price is set for the writing assistant, so it cannot be quoted. Use the free external path.</p>
                    @elseif ($canEdit)
                        @if (! $quote)
                            <button type="button" wire:click="requestQuote">Quote</button>
                        @else
                            <div class="cg143-quote" role="status">
                                <b>{{ $quote['label'] }} maximum</b> · {{ $quote['mode'] === 'create' ? 'Create' : 'Analyse' }} Writing · valid until {{ $quote['expires'] }}.
                                Only actual usage is charged; the rest is returned. Any change cancels this quote.
                                <div class="row" style="gap:8px;margin-top:8px">
                                    <button type="button" class="primary" wire:click="confirmSend" wire:loading.attr="disabled" wire:target="confirmSend">Confirm &amp; Send</button>
                                    <button type="button" wire:click="$set('quote', null)">Cancel</button>
                                </div>
                            </div>
                        @endif
                    @endif
                @endif
            </div>
        </aside>
    @endif
</div>
