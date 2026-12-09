<div>
    <div class="pagehead">
        <div>
            <div class="eyebrow"><a href="{{ route('screenplay.index', $project) }}" wire:navigate>← SCREENPLAY &amp; ANALYSIS</a></div>
            <h1>{{ $analysis->title ?: $analysis->asset->title }}</h1>
            <p class="muted">Breakdown of <a href="{{ route('assets.show', [$project, $analysis->asset]) }}" wire:navigate>{{ $analysis->asset->title }}</a>
                · version {{ $analysis->version->version }} ({{ $analysis->version->original_filename }}) · analysis #{{ $analysis->id }}</p>
        </div>
        <div class="row head-actions">
            <span class="status an-{{ $analysis->status }}">{{ $analysis->statusLabel() }}</span>
        </div>
    </div>

    @if ($latestVersion && $latestVersion->id !== $analysis->asset_version_id)
        <p class="note warn-note">⚠ The screenplay now has a newer version (v{{ $latestVersion->version }}). This breakdown is for v{{ $analysis->version->version }}.
            <a href="{{ route('screenplay.index', $project) }}" wire:navigate>Analyse the new version →</a></p>
    @endif
    @if ($analysis->status === 'approved')
        <p class="note">✓ Approved {{ $analysis->approved_at->diffForHumans() }}{{ $analysis->approver ? ' by ' . $analysis->approver->name : '' }}. This breakdown is locked and is what later modules (characters, storyboards, shots) will use.</p>
    @elseif ($analysis->status === 'superseded')
        <p class="note warn-note">This breakdown was replaced by a newer approved analysis. It is kept for history (read-only).</p>
    @endif
    @if ($notice)<p class="note" role="status">{{ $notice }}</p>@endif

    @php($st = $analysis->stats ?? [])
    <div class="stats five">
        <div><small>Scenes</small><b>{{ $st['scenes'] ?? 0 }}</b><small>{{ $st['int'] ?? 0 }} INT · {{ $st['ext'] ?? 0 }} EXT</small></div>
        <div><small>Characters</small><b>{{ $characters->where('included', true)->count() }}</b><small>{{ $st['dialogue_lines'] ?? 0 }} dialogue lines</small></div>
        <div><small>Locations</small><b>{{ $st['locations'] ?? 0 }}</b><small>unique sets</small></div>
        <div><small>Props</small><b>{{ $st['props'] ?? 0 }}</b><small>to source or create</small></div>
        <div><small>Length</small><b>≈ {{ rtrim(rtrim(number_format($st['est_pages'] ?? 0, 2), '0'), '.') }}</b><small>pages ≈ minutes</small></div>
    </div>

    <nav class="tabs" role="tablist" aria-label="Breakdown sections">
        @foreach (['script' => '≡ Script', 'scenes' => '☷ Scenes', 'characters' => '♙ Characters', 'locations' => '◇ Locations & props', 'continuity' => '⇄ Continuity', 'approve' => '✓ Approve'] as $key => $label)
            <button type="button" role="tab" aria-selected="{{ $tab === $key ? 'true' : 'false' }}" class="{{ $tab === $key ? 'active' : '' }}" wire:click="$set('tab', '{{ $key }}')">{{ $label }}</button>
        @endforeach
    </nav>

    @if (! $isEditable && in_array($tab, ['scenes', 'characters', 'locations', 'continuity'], true))
        <p class="muted small-text">🔒 Read-only. {{ $analysis->status === 'approved' ? 'Reopen it on the Approve tab to make corrections.' : '' }}</p>
    @endif

    {{-- ============================== SCRIPT ============================== --}}
    @if ($tab === 'script')
        <div class="reader-grid">
            <aside class="panel scene-nav">
                <h4>Scenes</h4>
                @foreach ($scenes as $s)
                    <a href="#line-{{ $s->line_start }}">{{ $s->code() }} · {{ \Illuminate\Support\Str::limit($s->location, 28) }}<small>{{ $s->setting }} · {{ $s->time_of_day }}</small></a>
                @endforeach
            </aside>
            <div class="script-page">
                @foreach ($elements ?? [] as $el)
                    @switch($el['type'])
                        @case('heading')<p class="sp-heading" id="line-{{ $el['line'] }}">{{ $el['text'] }}</p>@break
                        @case('character')<p class="sp-character">{{ $el['text'] }}</p>@break
                        @case('dialogue')<p class="sp-dialogue">{{ $el['text'] }}</p>@break
                        @case('parenthetical')<p class="sp-paren">{{ $el['text'] }}</p>@break
                        @case('transition')<p class="sp-transition">{{ $el['text'] }}</p>@break
                        @case('title_page')<p class="sp-title">{{ $el['text'] }}</p>@break
                        @default<p class="sp-action">{{ $el['text'] }}</p>
                    @endswitch
                @endforeach
            </div>
        </div>
        <p class="muted small-text">Text as read from the file. Formatting is reconstructed (scene headings, character cues, dialogue) and may differ slightly from the original layout.</p>
    @endif

    {{-- ============================== SCENES ============================== --}}
    @if ($tab === 'scenes')
        <div class="scene-list">
            @foreach ($scenes as $s)
                <div class="panel scene-card" wire:key="scene-{{ $s->id }}">
                    @if ($editScene === $s->id)
                        <form wire:submit="saveScene">
                            <div class="scene-edit-grid">
                                <label class="field">Scene #<input type="text" wire:model="scene.number" maxlength="10"></label>
                                <label class="field">INT / EXT
                                    <select wire:model="scene.setting"><option value="">—</option><option>INT</option><option>EXT</option><option>INT/EXT</option></select>
                                </label>
                                <label class="field wide">Location<input type="text" wire:model="scene.location" maxlength="150"></label>
                                <label class="field">Time of day<input type="text" wire:model="scene.time" maxlength="40" list="times"></label>
                            </div>
                            <datalist id="times">@foreach (['DAY', 'NIGHT', 'DUSK', 'DAWN', 'MORNING', 'EVENING', 'CONTINUOUS', 'LATER'] as $t)<option value="{{ $t }}">@endforeach</datalist>
                            @error('scene.number')<span class="error">{{ $message }}</span>@enderror
                            @error('scene.location')<span class="error">{{ $message }}</span>@enderror
                            <label class="field">Characters (comma separated)<input type="text" wire:model="scene.characters" placeholder="MAYA, ELI"></label>
                            <label class="field">Props (comma separated)<input type="text" wire:model="scene.props" placeholder="Letter, Rope"></label>
                            <label class="field">Action summary<textarea wire:model="scene.summary" rows="2"></textarea></label>
                            <label class="field">Director / production notes<textarea wire:model="scene.notes" rows="2"></textarea></label>
                            <div class="row"><button type="submit" class="primary small">Save scene</button><button type="button" class="small" wire:click="$set('editScene', null)">Cancel</button></div>
                        </form>
                    @else
                        <div class="row between wrap">
                            <div class="scene-head">
                                <span class="scene-code">{{ $s->code() }}</span>
                                <div>
                                    <b>{{ $s->heading }}</b>
                                    <small class="muted">{{ $s->setting ?: '—' }} · {{ $s->location ?: '—' }} · {{ $s->time_of_day ?: '—' }} · ≈ {{ $s->est_pages }} pg · {{ $s->dialogue_lines }} dialogue lines</small>
                                </div>
                            </div>
                            @if ($isEditable)
                                <div class="row">
                                    <button type="button" class="small" wire:click="startSceneEdit({{ $s->id }})">✎ Edit</button>
                                    <button type="button" class="small danger" wire:click="deleteScene({{ $s->id }})" wire:confirm="Remove {{ $s->code() }} from the breakdown? Use this only for parser mistakes.">Remove</button>
                                </div>
                            @endif
                        </div>
                        @if ($s->summary)<p class="scene-summary">{{ $s->summary }}</p>@endif
                        <div class="chips">
                            @forelse ($s->characters ?? [] as $c)<span class="chip-tag char">♙ {{ $c }}</span>@empty<span class="muted small-text">No characters</span>@endforelse
                            @foreach ($s->props ?? [] as $p)<span class="chip-tag prop">◇ {{ $p }}</span>@endforeach
                        </div>
                        @if ($s->notes)<p class="muted small-text">📝 {{ $s->notes }}</p>@endif
                    @endif
                </div>
            @endforeach
        </div>
    @endif

    {{-- ============================== CHARACTERS ============================== --}}
    @if ($tab === 'characters')
        <div class="panel table-scroll">
            <table class="table">
                <thead><tr><th>Character</th><th>Description from script</th><th>Scenes</th><th>Dialogue</th><th>First</th><th></th></tr></thead>
                <tbody>
                    @foreach ($characters as $c)
                        <tr wire:key="char-{{ $c->id }}" @class(['excluded' => ! $c->included])>
                            @if ($editCharacter === $c->id)
                                <td colspan="6">
                                    <form wire:submit="saveCharacter" class="grid2">
                                        <label class="field">Name<input type="text" wire:model="charName" maxlength="100">@error('charName')<span class="error">{{ $message }}</span>@enderror</label>
                                        <label class="field">Description<input type="text" wire:model="charDescription" maxlength="500"></label>
                                        <div class="row"><button type="submit" class="primary small">Save</button><button type="button" class="small" wire:click="$set('editCharacter', null)">Cancel</button></div>
                                    </form>
                                </td>
                            @else
                                <td><b>{{ $c->name }}</b>@unless ($c->included)<br><small class="limited">Excluded</small>@endunless</td>
                                <td class="muted">{{ $c->description ?: '—' }}</td>
                                <td>{{ $c->scene_count }}</td>
                                <td>{{ $c->dialogue_lines }}</td>
                                <td>{{ $c->first_scene ? 'SC' . str_pad($c->first_scene, 2, '0', STR_PAD_LEFT) : '—' }}</td>
                                <td>
                                    @if ($isEditable)
                                        <div class="row wrap">
                                            <button type="button" class="small" wire:click="startCharacterEdit({{ $c->id }})">✎</button>
                                            <button type="button" class="small" wire:click="toggleCharacter({{ $c->id }})">{{ $c->included ? 'Exclude' : 'Include' }}</button>
                                            @if ($characters->count() > 1)
                                                <select class="small-select" wire:model="mergeInto.{{ $c->id }}" aria-label="Merge {{ $c->name }} into">
                                                    <option value="">Merge into…</option>
                                                    @foreach ($characters->where('id', '!=', $c->id) as $o)<option value="{{ $o->id }}">{{ $o->name }}</option>@endforeach
                                                </select>
                                                <button type="button" class="small" wire:click="mergeCharacter({{ $c->id }})">Merge</button>
                                            @endif
                                        </div>
                                    @endif
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if ($isEditable)
            <form wire:submit="addCharacter" class="row inline-add">
                <input type="text" wire:model="newCharacter" placeholder="Add a character the parser missed" maxlength="100" aria-label="New character">
                <button type="submit" class="small">＋ Add</button>
            </form>
            @error('newCharacter')<span class="error">{{ $message }}</span>@enderror
            <p class="muted small-text">ⓘ Merge fixes duplicates such as “YOUNG MAYA” → “MAYA”. Exclude removes false detections (no folder will be created).</p>
        @endif
    @endif

    {{-- ============================== LOCATIONS & PROPS ============================== --}}
    @if ($tab === 'locations')
        <div class="grid2">
            <div class="panel">
                <h4>Locations</h4>
                @foreach ($locations as $l)
                    <div class="list-row" wire:key="loc-{{ $l->id }}">
                        @if ($editLocation === $l->id)
                            <form wire:submit="saveLocation" class="row">
                                <input type="text" wire:model="locationName" maxlength="150" aria-label="Location name">
                                <button type="submit" class="primary small">Save</button><button type="button" class="small" wire:click="$set('editLocation', null)">Cancel</button>
                            </form>
                        @else
                            <span><b>{{ $l->name }}</b><small class="muted"> · {{ $l->setting }} · {{ implode(', ', $l->times ?? []) ?: '—' }} · {{ $l->scene_count }} {{ \Illuminate\Support\Str::plural('scene', $l->scene_count) }}</small></span>
                            @if ($isEditable)<button type="button" class="small" wire:click="startLocationEdit({{ $l->id }})">✎ Rename</button>@endif
                        @endif
                    </div>
                @endforeach
                <p class="muted small-text">Renaming updates every scene. Renaming to an existing name merges the two locations.</p>
            </div>
            <div class="panel">
                <h4>Props</h4>
                @forelse ($props as $p)
                    <div class="list-row" wire:key="prop-{{ $p->id }}">
                        @if ($editProp === $p->id)
                            <form wire:submit="saveProp" class="row">
                                <input type="text" wire:model="propName" maxlength="100" aria-label="Prop name">
                                <button type="submit" class="primary small">Save</button><button type="button" class="small" wire:click="$set('editProp', null)">Cancel</button>
                            </form>
                        @else
                            <span><b>{{ $p->name }}</b><small class="muted"> · {{ $p->scene_count }} {{ \Illuminate\Support\Str::plural('scene', $p->scene_count) }}</small></span>
                            @if ($isEditable)
                                <span class="row"><button type="button" class="small" wire:click="startPropEdit({{ $p->id }})">✎</button>
                                    <button type="button" class="small danger" wire:click="deleteProp({{ $p->id }})">Remove</button></span>
                            @endif
                        @endif
                    </div>
                @empty
                    <p class="muted small-text">No props detected.</p>
                @endforelse
                @if ($isEditable)
                    <form wire:submit="addProp" class="row inline-add">
                        <input type="text" wire:model="newProp" placeholder="Add a prop" maxlength="100" aria-label="New prop">
                        <button type="submit" class="small">＋ Add</button>
                    </form>
                    @error('newProp')<span class="error">{{ $message }}</span>@enderror
                @endif
                <p class="muted small-text">ⓘ Props are detected from words in CAPITALS and common prop names. Remove false ones; add missing ones.</p>
            </div>
        </div>
    @endif

    {{-- ============================== CONTINUITY ============================== --}}
    @if ($tab === 'continuity')
        @if ($isEditable)
            <div class="row" style="margin-bottom:10px"><button type="button" class="small" wire:click="startNoteEdit">＋ Add continuity note</button></div>
        @endif
        @if ($editNote !== null)
            <form wire:submit="saveNote" class="panel">
                <h4>{{ $editNote ? 'Edit' : 'New' }} continuity note</h4>
                <div class="grid2">
                    <label class="field">Scene
                        <select wire:model="note.scene"><option value="">Whole film</option>@foreach ($scenes as $s)<option value="{{ $s->id }}">{{ $s->code() }} · {{ $s->location }}</option>@endforeach</select>
                    </label>
                    <label class="field">Category
                        <select wire:model="note.category">@foreach (\App\Models\AnalysisContinuityNote::CATEGORIES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
                    </label>
                </div>
                <label class="field">Subject (character, prop or location — optional)<input type="text" wire:model="note.subject" maxlength="100"></label>
                <label class="field">Note<textarea wire:model="note.text" rows="2" maxlength="500"></textarea>@error('note.text')<span class="error">{{ $message }}</span>@enderror</label>
                <div class="row"><button type="submit" class="primary small">Save note</button><button type="button" class="small" wire:click="$set('editNote', null)">Cancel</button></div>
            </form>
        @endif
        @forelse ($notes as $category => $group)
            <div class="panel">
                <h4>{{ \App\Models\AnalysisContinuityNote::CATEGORIES[$category] ?? $category }} <small class="muted">{{ $group->count() }}</small></h4>
                @foreach ($group as $n)
                    <div class="list-row" wire:key="note-{{ $n->id }}">
                        <span><span class="chip-tag">{{ $n->scene?->code() ?? 'All' }}</span> {{ $n->note }}
                            <small class="muted">{{ $n->source === 'user' ? '· added by you' : '· auto' }}</small></span>
                        @if ($isEditable)
                            <span class="row"><button type="button" class="small" wire:click="startNoteEdit({{ $n->id }})">✎</button>
                                <button type="button" class="small danger" wire:click="deleteNote({{ $n->id }})">Delete</button></span>
                        @endif
                    </div>
                @endforeach
            </div>
        @empty
            <div class="empty-state panel"><p class="muted">No continuity notes. Add notes about wardrobe, props, injuries, lighting or time of day.</p></div>
        @endforelse
    @endif

    {{-- ============================== APPROVE ============================== --}}
    @if ($tab === 'approve')
        <div class="grid2">
            <div class="panel">
                <h4>Review checklist</h4>
                <ul class="checklist">
                    <li>☷ {{ $scenes->count() }} scenes — numbers, INT/EXT, locations and times checked</li>
                    <li>♙ {{ $characters->where('included', true)->count() }} characters — duplicates merged, false detections excluded</li>
                    <li>◇ {{ $analysis->stats['locations'] ?? 0 }} locations and {{ $analysis->stats['props'] ?? 0 }} props reviewed</li>
                    <li>⇄ Continuity notes reviewed</li>
                </ul>
                @error('approve')<p class="error">{{ $message }}</p>@enderror
                @if ($analysis->status === 'ready')
                    <button type="button" class="primary" wire:click="approve" wire:confirm="Approve this breakdown? Folders will be created and the breakdown saved to the project.">✓ Approve breakdown</button>
                @elseif ($analysis->status === 'approved')
                    <div class="row wrap">
                        @if ($analysis->reportAsset)<a class="btn" href="{{ route('assets.show', [$project, $analysis->reportAsset]) }}" wire:navigate>≡ Breakdown report</a>@endif
                        @if ($analysis->breakdownAsset)<a class="btn" href="{{ route('assets.show', [$project, $analysis->breakdownAsset]) }}" wire:navigate>▦ Scene breakdown CSV</a>@endif
                        <button type="button" wire:click="reopen" wire:confirm="Reopen for corrections? The Breakdown stage goes back to pending until you approve again.">↺ Reopen for corrections</button>
                    </div>
                @endif
            </div>
            <div class="panel">
                <h4>What approval does</h4>
                <ul class="checklist">
                    <li>Creates character folders in <b>02 Characters</b>:
                        @foreach ($plan['characters'] as $f)<span @class(['chip-tag', 'exists' => in_array($f, $existingFolders, true)])>{{ $f }}</span>@endforeach</li>
                    <li>Creates scene folders in <b>04 Scenes &amp; Shots</b>:
                        @foreach ($plan['scenes'] as $f)<span @class(['chip-tag', 'exists' => in_array($f, $existingFolders, true)])>{{ $f }}</span>@endforeach</li>
                    <li>Saves a readable report and a CSV (opens in Excel / Google Sheets) to <b>01 Screenplay / Script Analysis</b>, linked to screenplay v{{ $analysis->version->version }}.</li>
                    <li>Marks the <b>Breakdown</b> stage approved in Production Overview.</li>
                    <li>Makes this the breakdown used by Characters, Storyboards and Shot planning. Any previously approved breakdown becomes history.</li>
                </ul>
                <p class="muted small-text">Folders that already exist (outlined) are reused, never duplicated or deleted.</p>
            </div>
        </div>
    @endif
</div>
