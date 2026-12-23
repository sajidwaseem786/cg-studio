{{-- V1.43 AM-047 — review prepared production drafts. Department counts come from the stored records. --}}
<div>
    @php
        $isQuick = $project->kind === 'quick';
        $actionLabels = ['create' => 'New', 'update' => 'Update', 'unchanged' => 'Unchanged', 'kept_manual' => 'Kept (your edit)', 'kept_approved' => 'Kept (approved)'];
        $statusLabels = ['draft' => 'Draft', 'approved' => 'Approved', 'conflict' => 'Needs a decision', 'missing' => 'Missing information'];
    @endphp
    <x-pagehead title="Production preparation" :project="$isQuick ? null : $project" :eyebrow="$isQuick ? 'QUICK CREATION' : null"
        lead="Review what CG Studio prepared, fine-tune what matters and approve. Nothing is generated, released or charged here." />

    <div class="cg143-meta">
        <span class="cg142-tag">{{ \App\Models\PreparedImport::ORIGINS[$imp->origin] ?? $imp->origin }}</span>
        <span class="cg142-tag">{{ $imp->mode === 'create' ? 'Create Writing' : 'Analyse Writing' }}</span>
        <span class="cg142-tag">{{ $imp->contract_version }}</span>
        @foreach (array_filter(['template' => $imp->pins['template'] ?? null, 'story' => $imp->pins['story'] ?? null]) as $pin)<span class="cg142-tag">{{ $pin }}</span>@endforeach
        <span @class(['cg142-tag', 'on' => $imp->status === 'applied'])>{{ ['preview' => 'Preview — nothing written yet', 'applied' => 'Applied as drafts', 'rolled_back' => 'Rolled back', 'discarded' => 'Discarded'][$imp->status] }}</span>
        @if ($imp->duplicate_of_id)<span class="cg142-tag">Identical to an earlier import — no duplicates will be created</span>@endif
    </div>

    @if ($notice)<div class="note" role="status">{{ $notice }}</div>@endif
    @if ($problems)<div class="cg143-errors" role="alert" id="cg143-problems" tabindex="-1"><b>Please check</b><ul>@foreach ($problems as $p)<li>{{ $p }}</li>@endforeach</ul></div>@endif
    @if ($imp->warnings['messages'] ?? [])
        <details class="cg143-warn"><summary>{{ count($imp->warnings['messages']) }} note(s) from validation</summary><ul>@foreach ($imp->warnings['messages'] as $w)<li>{{ $w }}</li>@endforeach</ul></details>
    @endif

    {{-- Uncertain cues (DOOR SLAMS): never a speaker until the director decides. --}}
    @if (($imp->warnings['uncertain_cues'] ?? []) && $imp->status === 'preview')
        <div class="panel cg143-cues">
            <h4>Is this a speaker? ({{ count($imp->warnings['uncertain_cues']) }})</h4>
            <p class="muted">Uppercase text alone does not make a character. Until you choose, the line stays action and no character or dialogue is created.</p>
            @foreach ($imp->warnings['uncertain_cues'] as $u)
                <div class="cg143-cue">
                    <div><small class="muted">Line {{ $u['line'] }} · {{ $u['reason'] }}</small>
                        <pre>{{ $u['before'] }}
<b>{{ $u['text'] }}</b>
{{ $u['next'] }}</pre></div>
                    @if ($canEdit)
                        <div class="row" style="gap:6px;flex-wrap:wrap">
                            <button type="button" class="small" wire:click="resolveCue('{{ $u['key'] }}', 'action')">Action</button>
                            <button type="button" class="small" wire:click="resolveCue('{{ $u['key'] }}', 'speaker')">Speaker</button>
                            <button type="button" class="small" wire:click="resolveCue('{{ $u['key'] }}', 'ignore')">Ignore</button>
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    @endif

    <div class="panel">
        <h4>Departments</h4>
        <div class="row" style="gap:6px;flex-wrap:wrap;margin-bottom:8px" role="group" aria-label="Review filter">
            <button type="button" wire:click="$set('filter', 'all')" aria-pressed="{{ $filter === 'all' ? 'true' : 'false' }}">Review All</button>
            <button type="button" wire:click="$set('filter', 'missing')" aria-pressed="{{ $filter === 'missing' ? 'true' : 'false' }}">Review Missing Information</button>
            <button type="button" wire:click="$set('filter', 'conflicts')" aria-pressed="{{ $filter === 'conflicts' ? 'true' : 'false' }}">Review Conflicts</button>
            @if ($dept)<button type="button" wire:click="$set('dept', '')">All departments</button>@endif
        </div>
        <div class="cg142-table" role="region" aria-label="Department counts" tabindex="0">
            <table>
                <thead><tr><th>Department</th><th>Prepared</th><th>Missing</th><th>Conflicts</th>@if ($imp->status !== 'preview')<th>Eligible</th><th>Approved</th>@endif</tr></thead>
                <tbody>
                    @forelse ($counts as $d => $c)
                        <tr>
                            <td><button type="button" class="linklike" wire:click="$set('dept', '{{ $d }}')">{{ \App\Models\PreparedItem::DEPARTMENTS[$d] }}</button></td>
                            <td>{{ $c['prepared'] }}</td>
                            <td>@if ($c['missing'])<button type="button" class="linklike" wire:click="$set('dept', '{{ $d }}'); $set('filter', 'missing')">{{ $c['missing'] }}</button>@else 0 @endif</td>
                            <td>@if ($c['conflicts'])<button type="button" class="linklike" wire:click="$set('dept', '{{ $d }}'); $set('filter', 'conflicts')">{{ $c['conflicts'] }}</button>@else 0 @endif</td>
                            @if ($imp->status !== 'preview')<td>{{ $c['eligible'] }}</td><td>{{ $c['approved'] }}</td>@endif
                        </tr>
                    @empty
                        <tr><td colspan="6">Nothing was prepared.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if ($imp->status === 'preview')
        @if ($diff)
            <div class="panel">
                <h4>Changed since the last import ({{ count($diff) }})</h4>
                <p class="muted">Untick a change to keep the current value. Approved and edited values are kept either way.</p>
                <div class="cg142-table" tabindex="0"><table><thead><tr><th>Accept</th><th>Item</th><th>Field</th><th>Before</th><th>Now</th></tr></thead><tbody>
                    @foreach ($diff as $r)
                        <tr><td><input type="checkbox" @checked(! in_array($r['id'], $reject, true)) wire:click="toggleReject('{{ $r['id'] }}')" aria-label="Accept {{ $r['field'] }} of {{ $r['label'] }}"></td>
                            <td>{{ $r['label'] }}</td><td>{{ $r['field'] }}</td><td>{{ is_array($r['old']) ? implode(', ', $r['old']) : \Illuminate\Support\Str::limit((string) $r['old'], 80) }}</td>
                            <td>{{ is_array($r['new']) ? implode(', ', $r['new']) : \Illuminate\Support\Str::limit((string) $r['new'], 80) }}</td></tr>
                    @endforeach
                </tbody></table></div>
            </div>
        @endif

        <div class="panel">
            <div class="row between" style="flex-wrap:wrap;gap:8px">
                <h4>Preview ({{ $plan->count() }})</h4>
                <label class="row" style="gap:6px"><input type="checkbox" wire:model.live="includeSuggestions"> Include suggested items (labelled)</label>
            </div>
            <ul class="cg143-list">
                @foreach ($plan as $p)
                    <li @class(['excluded' => in_array($p['key'], $exclude, true) || ! $p['included']])>
                        <input type="checkbox" @checked(! in_array($p['key'], $exclude, true) && $p['included']) @disabled(! $p['included']) wire:click="toggleExclude('{{ $p['key'] }}')" aria-label="Include {{ $p['label'] }}">
                        <span class="cg143-dept">{{ \App\Models\PreparedItem::DEPARTMENTS[$p['department']] }}</span>
                        <b>{{ $p['label'] }}</b>
                        <span class="cg142-tag">{{ $actionLabels[$p['action']] ?? $p['action'] }}</span>
                        <span @class(['cg142-tag', 'sugg' => $p['suggested']])>{{ $p['suggested'] ? 'Suggestion' : 'From the screenplay' }}</span>
                        @foreach ($p['issues'] as $iss)<span class="cg143-issue {{ $iss['type'] }}">{{ $iss['note'] }}</span>@endforeach
                    </li>
                @endforeach
            </ul>
            @if ($presetRows)
                <div class="cg143-presets" data-cg143-presets>
                    <h4>Presets ({{ collect($presetRows)->whereNotNull('selected')->count() }} selected · {{ collect($presetRows)->whereIn('state', ['choose', 'none'])->whereNull('selected')->count() }} unresolved)</h4>
                    <p class="muted">Only empty fields get a preset, and only when exactly one compatible preset matches. Existing manual, inherited, locked and approved presets are kept. Swap or clear any choice — they are saved as drafts with Quick Fill All.</p>
                    <div class="cg142-table" tabindex="0" role="region" aria-label="Preset selections"><table>
                        <thead><tr><th>Target</th><th>Field</th><th>From the source</th><th>Selection</th><th>Origin</th></tr></thead>
                        <tbody>
                            @foreach ($presetRows as $r)
                                <tr data-cg143-preset-row="{{ $r['key'] }}">
                                    <td>{{ $r['target'] }}</td><td>{{ $r['field_label'] }}</td><td>{{ $r['value'] }}</td>
                                    <td>
                                        @if ($r['state'] === 'kept')
                                            <span class="muted">—</span>
                                        @elseif ($canEdit)
                                            <select wire:change="pickPreset('{{ $r['key'] }}', $event.target.value)" aria-label="Preset for {{ $r['target'] }} {{ $r['field_label'] }}">
                                                <option value="none" @selected(! $r['selected'])>Unresolved (no preset)</option>
                                                @foreach ($r['options'] as $o)
                                                    <option value="{{ $o['id'] }}" @selected($r['selected'] === $o['id'])>{{ in_array($o['id'], $r['candidates'], true) ? '✓ ' : '' }}{{ $o['name'] }} · {{ $o['source'] }}{{ $o['standard'] ? '' : ' · custom' }}</option>
                                                @endforeach
                                            </select>
                                            @if ($r['selected'])<button type="button" class="small" wire:click="pickPreset('{{ $r['key'] }}', 'none')">Clear</button>@endif
                                        @else
                                            {{ collect($r['options'])->firstWhere('id', $r['selected'])['name'] ?? '—' }}
                                        @endif
                                    </td>
                                    <td><small>{{ $r['origin'] }}</small></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table></div>
                </div>
            @endif
            @if ($canEdit)
                <div class="row" style="gap:8px;flex-wrap:wrap;margin-top:10px">
                    <button type="button" class="primary" wire:click="quickFill({{ $imp->revision }})" wire:loading.attr="disabled">Quick Fill All (drafts)</button>
                    <button type="button" wire:click="discard" wire:confirm="Discard this preview? Nothing was written.">Discard preview</button>
                </div>
                <p class="cg143-help">Quick Fill creates linked drafts only: approved records and your manual edits are kept, nothing is generated, approved or released, and no coins are used.</p>
            @endif
        </div>
    @else
        <div class="split">
            <div>
                <div class="panel">
                    <div class="row between" style="flex-wrap:wrap;gap:8px">
                        <h4>Prepared items ({{ $items->count() }})</h4>
                        @if ($canEdit && $imp->status === 'applied')
                            <div class="row" style="gap:6px;flex-wrap:wrap">
                                <button type="button" wire:click="approveSelected" @disabled(! $selected)>Approve Selected ({{ count($selected) }})</button>
                                <button type="button" class="primary" wire:click="approveAllEligible" @disabled(! $eligibleCount)>Approve All Eligible ({{ $eligibleCount }})</button>
                            </div>
                        @endif
                    </div>
                    <ul class="cg143-list">
                        @foreach ($items as $i)
                            <li @class(['current' => $cur?->id === $i->id])>
                                <input type="checkbox" value="{{ $i->id }}" wire:model.live="selected" aria-label="Select {{ $i->label }}">
                                <button type="button" class="linklike" wire:click="open({{ $i->id }})"><span class="cg143-dept">{{ \App\Models\PreparedItem::DEPARTMENTS[$i->department] }}</span> {{ $i->label }}</button>
                                <span @class(['cg142-tag', 'on' => $i->status === 'approved'])>{{ $statusLabels[$i->status] ?? $i->status }}</span>
                                <span @class(['cg142-tag', 'sugg' => $i->origin === 'suggested'])>{{ \App\Models\PreparedItem::ORIGINS[$i->origin] ?? $i->origin }}</span>
                                @foreach ($i->issues ?? [] as $iss)<span class="cg143-issue {{ $iss['type'] }}">{{ $iss['note'] }}</span>@endforeach
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
            <div>
                @if ($cur)
                    <div class="panel cg143-item" x-data x-on:cg143-focus-item.window="$nextTick(() => document.getElementById('cg143-problems')?.focus())" aria-live="polite">
                        <small class="muted">{{ \App\Models\PreparedItem::DEPARTMENTS[$cur->department] }} · {{ \App\Models\PreparedItem::ORIGINS[$cur->origin] ?? $cur->origin }} · {{ $statusLabels[$cur->status] ?? $cur->status }}</small>
                        <h4>{{ $cur->label }}</h4>
                        @if ($why && $cur->status !== 'approved')<p class="cg143-flag">Not yet eligible: {{ $why }}</p>@endif
                        @if ($record)<p class="small-text">Saved in its module: @if ($record[1])<a href="{{ $record[1] }}" wire:navigate>{{ $record[0] }}</a>@else{{ $record[0] }}@endif</p>@endif
                        @if ($approval)
                            <div class="cg143-approval" data-cg143-approval>
                                <b>{{ $approval['kind'] }}</b>
                                <dl class="cg143-fields"><dt>Selected version</dt><dd>{{ $approval['version'] }}</dd><dt>Depends on</dt><dd>{{ $approval['requires'] }}</dd>
                                    <dt>Affected assignments</dt><dd>{{ implode(' · ', $approval['assignments']) ?: '—' }}</dd></dl>
                                <small class="muted">{{ $approval['note'] }}</small>
                            </div>
                        @endif
                        @foreach ($cur->issues ?? [] as $iss)<p class="cg143-issue {{ $iss['type'] }}">{{ $iss['note'] }}</p>@endforeach

                        @php $opts = \App\Services\Writing\PreparationReview::editable($cur->department); @endphp
                        <dl class="cg143-fields">
                            @foreach (collect($cur->fields)->except('_key') as $f => $fv)
                                <dt>{{ str_replace(['settings.', '_'], ['', ' '], $f) }}</dt>
                                <dd>{{ is_array($fv['edited'] ?? $fv['value'] ?? null) ? implode(', ', $fv['edited'] ?? $fv['value']) : \Illuminate\Support\Str::limit((string) ($fv['edited'] ?? $fv['value'] ?? '—'), 300) }}
                                    @if (array_key_exists('edited', $fv))<small class="muted">(edited · prepared: {{ is_array($fv['value'] ?? null) ? implode(', ', $fv['value']) : \Illuminate\Support\Str::limit((string) ($fv['value'] ?? '—'), 80) }})</small>@endif</dd>
                            @endforeach
                        </dl>

                        @if ($canEdit && $imp->status === 'applied')
                            <div class="row" style="gap:6px;flex-wrap:wrap" role="toolbar" aria-label="Item actions">
                                <button type="button" wire:click="$set('panel', 'finetune')" aria-pressed="{{ $panel === 'finetune' ? 'true' : 'false' }}" @disabled(! collect($opts)->contains(fn ($o) => is_array($o) || $o === 'number'))>Fine-tune</button>
                                <button type="button" wire:click="$set('panel', 'swap')" aria-pressed="{{ $panel === 'swap' ? 'true' : 'false' }}" @disabled(! collect($opts)->contains(fn ($o) => is_array($o)))>Swap</button>
                                <button type="button" wire:click="suggest">Suggest</button>
                                <button type="button" wire:click="$set('panel', 'edit')" aria-pressed="{{ $panel === 'edit' ? 'true' : 'false' }}" @disabled(! collect($opts)->contains('text'))>Edit</button>
                                <button type="button" wire:click="restore" @disabled(! collect($cur->fields)->contains(fn ($f) => is_array($f) && array_key_exists('edited', $f)))>Restore</button>
                                @if ($cur->status === 'conflict')<button type="button" wire:click="resolveConflict">Mark conflict resolved</button>@endif
                                <button type="button" wire:click="next">Next</button>
                                <button type="button" class="primary" wire:click="approveNext" @disabled($cur->status === 'approved')>Approve &amp; Next</button>
                            </div>

                            @if ($panel === 'finetune' || $panel === 'swap')
                                <div class="cg143-cards">
                                    @foreach ($opts as $f => $o)
                                        @if (is_array($o))
                                            <fieldset><legend>{{ str_replace(['settings.', '_'], ['', ' '], $f) }}</legend>
                                                @foreach ($o as $val => $lab)
                                                    <button type="button" class="small" wire:click="swap('{{ $f }}', '{{ $val }}')" aria-pressed="{{ (string) ($edit[$f] ?? '') === (string) $val ? 'true' : 'false' }}">{{ $lab }}</button>
                                                @endforeach
                                            </fieldset>
                                        @elseif ($o === 'number' && $panel === 'finetune')
                                            <label class="cg142-slider">{{ str_replace('_', ' ', $f) }} — <b>{{ $edit[$f] ?? '—' }}</b> s
                                                <input type="range" min="0.5" max="{{ config('v143.limits.max_clip_seconds') }}" step="0.5" wire:model.live="edit.{{ $f }}" aria-valuetext="{{ $edit[$f] ?? '' }} seconds">
                                            </label>
                                            <button type="button" class="small" wire:click="saveEdit">Save duration</button>
                                        @endif
                                    @endforeach
                                </div>
                            @endif
                            @if ($panel === 'edit')
                                <form wire:submit="saveEdit" class="cg143-edit">
                                    @foreach ($opts as $f => $o)
                                        @if ($o === 'text')
                                            <label class="field">{{ str_replace(['settings.', '_'], ['', ' '], $f) }}<textarea wire:model="edit.{{ $f }}" rows="2" maxlength="5000"></textarea></label>
                                        @endif
                                    @endforeach
                                    <button type="submit">Save</button>
                                </form>
                            @endif
                            @if ($panel === 'suggest' && $suggestQuote)
                                <div class="cg143-quote" role="status"><b>Suggest costs up to {{ $suggestQuote['label'] }}.</b> The result opens as a new preview for review; nothing is replaced automatically.
                                    <div class="row" style="gap:8px;margin-top:8px"><button type="button" class="primary" wire:click="confirmSuggest">Confirm &amp; Send</button><button type="button" wire:click="$set('panel', '')">Cancel</button></div>
                                </div>
                            @endif
                        @endif
                    </div>
                @else
                    <div class="panel"><p class="muted">Select an item to review it, or use Review Missing Information / Review Conflicts to jump to the exceptions.</p></div>
                @endif

                @if ($canEdit && $imp->status === 'applied')
                    <div class="panel">
                        <h4>Bulk change (shots)</h4>
                        <div class="c14grid">
                            <label>Scope<select wire:model.live="bulk.scope">@foreach (\App\Services\Writing\PreparationReview::BULK_SCOPES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></label>
                            @if (! in_array($bulk['scope'], ['selection', 'project'], true))
                                <label>{{ ['shot' => 'Shot id', 'scene' => 'Scene number', 'character' => 'Character name', 'environment' => 'Location'][$bulk['scope']] }}<input type="text" wire:model="bulk.target" maxlength="150"></label>
                            @endif
                            <label>Field<select wire:model.live="bulk.field">@foreach (\App\Services\Writing\PreparationReview::BULK_FIELDS as $f)<option value="{{ $f }}">{{ str_replace('_', ' ', $f) }}</option>@endforeach</select></label>
                            <label>Value
                                @php $bo = \App\Services\Writing\PreparationReview::editable('shot')[$bulk['field']] ?? 'number'; @endphp
                                @if (is_array($bo))<select wire:model="bulk.value">@foreach ($bo as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
                                @else<input type="number" step="0.5" min="0.5" max="{{ config('v143.limits.max_clip_seconds') }}" wire:model="bulk.value">@endif
                            </label>
                        </div>
                        <button type="button" wire:click="previewBulk">Preview change</button>
                        @if ($bulkPreview)
                            <div class="cg143-bulk" role="region" aria-label="Bulk change preview">
                                <p><b>{{ count($bulkPreview['affected']) }}</b> will change · <b>{{ count($bulkPreview['excluded']) }}</b> locked (skipped) · <b>{{ count($bulkPreview['conflicts']) }}</b> conflict(s)</p>
                                <ul>
                                    @foreach ($bulkPreview['affected'] as $r)<li>{{ $r['code'] }}: {{ $r['from'] ?? '—' }} → {{ $r['to'] }}</li>@endforeach
                                    @foreach ($bulkPreview['excluded'] as $r)<li class="muted">{{ $r['code'] }} skipped — {{ $r['reason'] }}</li>@endforeach
                                    @foreach ($bulkPreview['conflicts'] as $r)<li class="cg143-issue conflict">{{ $r['code'] }} — {{ $r['reason'] }}</li>@endforeach
                                </ul>
                                <button type="button" class="primary" wire:click="commitBulk" @disabled(! $bulkPreview['affected'])>Confirm change</button>
                                <button type="button" wire:click="$set('bulkPreview', null)">Cancel</button>
                            </div>
                        @endif
                    </div>
                @endif

                @if ($canEdit && $isQuick && $imp->status === 'applied')
                    <div class="panel">
                        <h4>Transfer to a project</h4>
                        <p class="muted">Copies the selected characters, environments and props into a film project. Nothing moves until you confirm.</p>
                        <label>Project<select wire:model="transferTo"><option value="">Choose…</option>@foreach ($targets as $t)<option value="{{ $t->id }}">{{ $t->title }}</option>@endforeach</select></label>
                        <button type="button" wire:click="transfer" @disabled(! $selected)>Transfer selected ({{ count($selected) }})</button>
                    </div>
                @endif

                @if ($canEdit && $imp->status === 'applied')
                    <div class="panel">
                        <h4>Undo this import</h4>
                        <p class="muted">Restores only fields that still hold the imported value. Your later edits, approved items and records with media are kept.</p>
                        <button type="button" wire:click="rollback" wire:confirm="Roll back this import? Later edits are kept.">Roll back import</button>
                    </div>
                @endif
            </div>
        </div>
    @endif
</div>
