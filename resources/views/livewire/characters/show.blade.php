@php($primary = $character->primaryReference())
<div @if (($running ?? false)) wire:poll.4s @endif>
    <p class="eyebrow"><a href="{{ route('characters.index', $project) }}" wire:navigate>← CHARACTERS</a></p>
    <div class="character-head">
        <div class="character-avatar">
            @if ($primary && $primary->asset->currentVersion)
                <img src="{{ route('assets.file', $primary->asset->currentVersion) }}" alt="{{ $character->name }}">
            @else
                <span aria-hidden="true">♙</span>
            @endif
        </div>
        <div style="min-width:0">
            <h1>{{ $character->name }} @if ($character->display_code)<small class="muted">{{ $character->display_code }}</small>@endif</h1>
            <p class="muted">{{ \App\Models\Character::ROLES[$character->role] ?? $character->role }}{{ $character->age_range ? ' · ' . $character->age_range : '' }}
                · {{ $references->count() }} references · {{ $looks->count() }} looks
                @if ($character->folder) · <a href="{{ route('folders.show', [$project, $character->folder]) }}" wire:navigate>▤ {{ $character->folder->name }} folder</a>@endif</p>
        </div>
        <span class="status status-{{ $character->status }}">{{ $character->statusLabel() }}</span>
    </div>

    @if ($notice)<p class="note" role="status">{{ $notice }}</p>@endif

    <nav class="tabs" role="tablist" aria-label="Character sections">
        @foreach (['profile' => '♙ Profile', 'references' => '▧ Reference images', 'looks' => '◐ Looks & wardrobe', 'continuity' => '⇄ Continuity', 'generate' => '✦ AI generation', 'approve' => '✓ Approve'] as $key => $label)
            <button type="button" role="tab" aria-selected="{{ $tab === $key ? 'true' : 'false' }}" class="{{ $tab === $key ? 'active' : '' }}" wire:click="$set('tab', '{{ $key }}')">{{ $label }}</button>
        @endforeach
    </nav>

    {{-- ============================== PROFILE ============================== --}}
    @if ($tab === 'profile')
        <form wire:submit="saveProfile" class="panel">
            <div class="grid2">
                <label class="field">Name<input type="text" wire:model="profile.name" maxlength="100">@error('profile.name')<span class="error">{{ $message }}</span>@enderror</label>
                <div class="grid2 tight">
                    <label class="field">Role <span class="tip" title="Lead and supporting characters usually need full reference sets; background characters may need only one image.">ⓘ</span>
                        <select wire:model="profile.role">@foreach (\App\Models\Character::ROLES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
                    </label>
                    <label class="field">Age range <span class="tip" title="Only what the story states, e.g. '30s' or 'teenager'.">ⓘ</span>
                        <input type="text" wire:model="profile.age_range" maxlength="40" placeholder="e.g. 30s">
                        <x-preset-field fields="asset|character|age" mode="replace" title="Apparent age / age range" />
                    </label>
                </div>
            </div>
            <label class="field">Description (from the screenplay)<textarea wire:model="profile.description" rows="3" maxlength="3000"></textarea></label>
            <div class="grid2">
                <label class="field">Personality <span class="tip" title="How they behave and speak. Helps casting, voice and performance later.">ⓘ</span><textarea wire:model="profile.personality" rows="4" maxlength="3000" placeholder="Reserved, observant, quietly stubborn…"></textarea><x-preset-field fields="asset|character|bio" title="Character biography and personality" /></label>
                <label class="field">Appearance <span class="tip" title="Visible features used in AI prompts: build, hair, distinctive marks, style. Describe the fictional character, not sensitive traits of a real person.">ⓘ</span><textarea wire:model="profile.appearance" rows="4" maxlength="3000" placeholder="Slim build, shoulder-length dark hair, freckles…"></textarea><x-preset-field :fields="['asset|character|kind', 'asset|character|build', 'asset|character|skin', 'asset|character|face', 'asset|character|eyes', 'asset|character|hair', 'asset|character|facialHair', 'asset|character|marks', 'asset|character|costume']" title="Appearance" /></label>
            </div>
            <label class="field">Continuity notes <span class="tip" title="Things that must stay the same across scenes: scars, rings, haircut, injuries…">ⓘ</span><textarea wire:model="profile.continuity_notes" rows="2" maxlength="3000"></textarea><x-preset-field :fields="['asset|character|continuity', 'asset|character|identity', 'asset|character|avoid']" title="Continuity notes" /></label>
            <p class="muted small-text">ⓘ Describe the character as written. Do not record sensitive personal information (health, religion, ethnicity, etc.) about real people.</p>
            <button type="submit" class="primary">Save profile</button>
        </form>
    @endif

    {{-- ============================== REFERENCES ============================== --}}
    @if ($tab === 'references')
        <div class="grid2">
            <form wire:submit="uploadReference" class="panel"
                x-data="{ p: 0, up: false }" x-on:livewire-upload-start="up = true" x-on:livewire-upload-finish="up = false" x-on:livewire-upload-error="up = false" x-on:livewire-upload-progress="p = $event.detail.progress">
                <h4>Upload a reference image</h4>
                <div class="role-picker" role="radiogroup" aria-label="Reference type">
                    @foreach (\App\Models\CharacterReference::ROLES as $key => [$label, $help])
                        <label class="role-option {{ $uploadRole === $key ? 'on' : '' }}" title="{{ $help }}">
                            <input type="radio" wire:model.live="uploadRole" value="{{ $key }}">
                            @include('partials.ref-role-icon', ['role' => $key])
                            <span>{{ $label }}</span>
                        </label>
                    @endforeach
                </div>
                <p class="muted small-text">ⓘ {{ \App\Models\CharacterReference::ROLES[$uploadRole][1] }}</p>
                <label class="field">Image<input type="file" wire:model="upload" accept="image/*"></label>
                <div class="meter" x-show="up"><i :style="`width:${p}%`"></i></div>
                <label class="field">For look
                    <select wire:model="uploadLook"><option value="">All looks (identity)</option>@foreach ($looks as $l)<option value="{{ $l->id }}">{{ $l->name }}</option>@endforeach</select>
                </label>
                <label class="check consent {{ $uploadRole === 'user_photo' ? 'required' : '' }}"><input type="checkbox" wire:model="consent">
                    I have the rights to this image{{ $uploadRole === 'user_photo' ? ' and the pictured person’s permission to use their likeness (required)' : '' }}.</label>
                @error('upload')<p class="error">{{ $message }}</p>@enderror
                <button type="submit" class="primary" wire:loading.attr="disabled" wire:target="upload,uploadReference">⇧ Add reference</button>
            </form>
            <form wire:submit="addFromLibrary" class="panel">
                <h4>Use an image already in the project</h4>
                <label class="field">Image from Asset Library
                    <select wire:model="libraryAsset"><option value="">Choose image…</option>@foreach ($libraryImages as $img)<option value="{{ $img->id }}">{{ $img->title }}</option>@endforeach</select>
                </label>
                @error('libraryAsset')<span class="error">{{ $message }}</span>@enderror
                <label class="field">Type
                    <select wire:model="libraryRole">@foreach (\App\Models\CharacterReference::ROLES as $key => [$label])<option value="{{ $key }}">{{ $label }}</option>@endforeach</select>
                </label>
                <button type="submit">＋ Link image</button>
                <p class="muted small-text">ⓘ The image stays in its folder; it is only linked to {{ $character->name }}.</p>
            </form>
        </div>

        @error('refs')<p class="error">{{ $message }}</p>@enderror
        <div class="filters">
            <button type="button" wire:click="$set('refLookFilter', '')" class="filter-button {{ $refLookFilter === '' ? 'active' : '' }}">All</button>
            @foreach ($looks as $l)
                <button type="button" wire:click="$set('refLookFilter', '{{ $l->id }}')" class="filter-button {{ $refLookFilter === (string) $l->id ? 'active' : '' }}">{{ $l->name }}</button>
            @endforeach
        </div>
        @php($shown = $refLookFilter === '' ? $references : $references->where('character_look_id', (int) $refLookFilter))
        @if ($shown->isEmpty())
            <div class="empty-state panel"><p class="muted">No reference images yet. Start with a front portrait — it becomes the main identity image.</p></div>
        @else
            <div class="ref-grid">
                @foreach ($shown as $r)
                    <div class="ref-card {{ $r->is_primary ? 'is-main' : '' }}" wire:key="ref-{{ $r->id }}">
                        <a href="{{ route('assets.show', [$project, $r->asset]) }}" wire:navigate class="ref-img">
                            @if ($r->asset->currentVersion)<img src="{{ route('assets.file', $r->asset->currentVersion) }}" alt="{{ $r->asset->title }}" loading="lazy">@endif
                            @if ($r->is_primary)<span class="badge">★ Main image</span>@endif
                            @if ($r->source === 'ai')<span class="badge ai">✦ AI</span>@endif
                        </a>
                        <div class="ref-body">
                            <b class="ellipsis">{{ $r->asset->title }}</b>
                            <div class="row between">@include('partials.status-chip', ['status' => $r->asset->status])<small class="muted">v{{ $r->asset->currentVersion?->version }}</small></div>
                            <select class="small-select" aria-label="Reference type" wire:change="updateReference({{ $r->id }}, 'role', $event.target.value)">
                                @foreach (\App\Models\CharacterReference::ROLES as $key => [$label])<option value="{{ $key }}" @selected($r->role === $key)>{{ $label }}</option>@endforeach
                            </select>
                            <select class="small-select" aria-label="Look" wire:change="updateReference({{ $r->id }}, 'look', $event.target.value)">
                                <option value="">All looks</option>
                                @foreach ($looks as $l)<option value="{{ $l->id }}" @selected($r->character_look_id === $l->id)>{{ $l->name }}</option>@endforeach
                            </select>
                            @if ($r->consent_confirmed_at)<small class="muted">✓ Permission confirmed {{ $r->consent_confirmed_at->format('Y-m-d') }}</small>@endif
                            <div class="row">
                                @unless ($r->is_primary)<button type="button" class="small" wire:click="updateReference({{ $r->id }}, 'primary')">★ Make main</button>@endunless
                                <button type="button" class="small danger" wire:click="removeReference({{ $r->id }})" wire:confirm="Unlink this image from {{ $character->name }}? It stays in the Asset Library.">Unlink</button>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    @endif

    {{-- ============================== LOOKS ============================== --}}
    @if ($pendingAssign && in_array($tab, ['looks', 'continuity'], true))
        <div class="cg142-conflict" role="alert">
            <b>Replace the existing look?</b>
            <ul>@foreach ($pendingAssign['affected'] as $a)<li>{{ $a['scope'] === 'shot' ? 'Shot' : 'Scene' }} {{ $a['scope'] === 'shot' ? ($project->shots()->find($a['key'])?->scene_number.'-'.$project->shots()->find($a['key'])?->shot_number) : $a['key'] }} currently uses “{{ $a['current'] }}”.</li>@endforeach</ul>
            <small class="muted">The character's identity (face, body, identity references) is not changed.</small>
            <div class="row"><button type="button" class="small primary" wire:click="confirmAssign">Replace</button><button type="button" class="small" wire:click="$set('pendingAssign', null)">Cancel</button></div>
        </div>
    @endif
    @if ($tab === 'looks')
        @error('looks')<p class="error panel">{{ $message }}</p>@enderror
        <div class="row" style="margin-bottom:10px"><button type="button" class="small" wire:click="startLook">＋ New look</button>
            <span class="muted small-text">A look is a wardrobe / hair / makeup version used in particular scenes, e.g. “Blue coat · dusk” or “Injured”.</span></div>
        @if ($editLook !== null)
            <form wire:submit="saveLook" class="panel">
                <h4>{{ $editLook ? 'Edit look' : 'New look' }}</h4>
                <div class="grid2">
                    <label class="field">Look name<input type="text" wire:model="look.name" maxlength="100" placeholder="e.g. Blue coat · dusk">@error('look.name')<span class="error">{{ $message }}</span>@enderror</label>
                    <label class="field">Description<input type="text" wire:model="look.description" maxlength="2000"></label>
                    <label class="field">Wardrobe <span class="tip" title="Clothes, colours, materials, condition (wet, torn…).">ⓘ</span><textarea wire:model="look.wardrobe" rows="2"></textarea></label>
                    <label class="field">Hair<textarea wire:model="look.hair" rows="2"></textarea></label>
                    <label class="field">Makeup / FX<textarea wire:model="look.makeup" rows="2"></textarea></label>
                    <label class="field">Accessories<textarea wire:model="look.accessories" rows="2"></textarea></label>
                    <label class="field">Facial hair<input type="text" wire:model="look.facial_hair" maxlength="191"></label>
                    <label class="field">Physical condition <span class="tip" title="Wet, injured, dirty, tired… The face and body identity stay the character's own.">ⓘ</span><input type="text" wire:model="look.conditions" maxlength="255" placeholder="e.g. wet hair, bandage"></label>
                </div>
                @if ($scenes->isNotEmpty())
                    <p class="field">Used in scenes</p>
                    <div class="chips">
                        @foreach ($scenes as $s)
                            <label class="chip-check"><input type="checkbox" wire:model="look.scenes" value="{{ $s->number }}"> {{ $s->code() }} · {{ \Illuminate\Support\Str::limit($s->location, 22) }}</label>
                        @endforeach
                    </div>
                @endif
                <div class="row" style="margin-top:10px"><button type="submit" class="primary small">Save look</button><button type="button" class="small" wire:click="$set('editLook', null)">Cancel</button></div>
            </form>
        @endif
        <div class="look-grid">
            @foreach ($looks as $l)
                @php($lp = $l->primaryReference())
                <div class="panel look-card" wire:key="look-{{ $l->id }}">
                    <div class="look-img">
                        @if ($lp && $lp->asset->currentVersion)<img src="{{ route('assets.file', $lp->asset->currentVersion) }}" alt="{{ $l->name }}" loading="lazy">@else<span>No image for this look</span>@endif
                    </div>
                    <div class="row between"><b>{{ $l->name }}</b><span class="status status-{{ $l->status }}">{{ ucfirst(str_replace('_', ' ', $l->status)) }}</span></div>
                    @if ($l->is_default)<small class="chip">Default look</small>@endif
                    <dl class="meta">
                        @foreach (['wardrobe' => 'Wardrobe', 'hair' => 'Hair', 'facial_hair' => 'Facial hair', 'makeup' => 'Makeup', 'accessories' => 'Accessories', 'conditions' => 'Condition'] as $k => $label)
                            @if ($l->{$k})<dt>{{ $label }}</dt><dd>{{ $l->{$k} }}</dd>@endif
                        @endforeach
                        <dt>Scenes</dt><dd>{{ collect($l->scenes ?? [])->map(fn ($n) => 'SC' . str_pad($n, 2, '0', STR_PAD_LEFT))->implode(', ') ?: '—' }}</dd>
                        <dt>Images</dt><dd>{{ $l->references->count() }}</dd>
                    </dl>
                    <div class="row wrap">
                        <button type="button" class="small" wire:click="startLook({{ $l->id }})">✎ Edit</button>
                        <button type="button" class="small" wire:click="duplicateLook({{ $l->id }})" title="Copy this look as a new draft">⧉ Duplicate</button>
                        @if ($l->status !== 'approved')<button type="button" class="small primary" wire:click="approveLook({{ $l->id }})" wire:confirm="Approve look “{{ $l->name }}”? Its main reference image will be approved too.">✓ Approve look</button>@endif
                        @unless ($l->is_default)
                            <button type="button" class="small" wire:click="makeDefault({{ $l->id }})">Make default</button>
                            <button type="button" class="small danger" wire:click="deleteLook({{ $l->id }})" wire:confirm="Delete look “{{ $l->name }}”? Its images stay with the character.">Delete</button>
                        @endunless
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    {{-- ============================== CONTINUITY ============================== --}}
    @if ($tab === 'continuity')
        @if ($rows === [])
            <div class="empty-state panel"><p class="muted">{{ $project->approvedAnalysis ? $character->name . ' does not appear in any scene of the approved breakdown.' : 'Approve a screenplay breakdown to see this character’s scenes.' }}</p></div>
        @else
            <div class="panel table-scroll">
                <table class="table">
                    <thead><tr><th>Scene</th><th>Look in this scene</th><th>Main image</th><th>Check</th></tr></thead>
                    <tbody>
                        @foreach ($rows as $row)
                            @php($l = $row['looks']->first())
                            @php($img = $l?->primaryReference())
                            <tr wire:key="cont-{{ $row['scene']->id }}">
                                <td><b>{{ $row['scene']->code() }}</b><br><small class="muted">{{ $row['scene']->heading }}</small></td>
                                <td>
                                    <select class="small-select" aria-label="Look for {{ $row['scene']->code() }}" wire:change="assignLook('{{ $row['scene']->number }}', $event.target.value)">
                                        <option value="">— none —</option>
                                        @foreach ($looks as $lk)<option value="{{ $lk->id }}" @selected($l && $l->id === $lk->id)>{{ $lk->name }}</option>@endforeach
                                    </select>
                                </td>
                                <td class="thumb-cell">@if ($img && $img->asset->currentVersion)<img class="cont-thumb" src="{{ route('assets.file', $img->asset->currentVersion) }}" alt="">@else—@endif</td>
                                <td>@if ($row['issue'])<span class="limited">⚠ {{ $row['issue'] }}</span>@else<span class="chip">✓ Consistent</span>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
        @if (! empty($shotRows) && $shotRows->isNotEmpty())
            <div class="panel table-scroll">
                <h4>Shot appearance <small class="muted">— a shot look overrides the scene look, which overrides the default look</small></h4>
                <table class="table"><thead><tr><th>Shot</th><th>Look in this shot</th><th>Comes from</th></tr></thead><tbody>
                    @foreach ($shotRows as $sr)
                        <tr wire:key="shotlook-{{ $sr['shot']->id }}"><td><b>{{ $sr['shot']->scene_number }}-{{ $sr['shot']->shot_number }}</b></td>
                            <td><select class="small-select" aria-label="Look for shot {{ $sr['shot']->scene_number }}-{{ $sr['shot']->shot_number }}" wire:change="assignShotLook('{{ $sr['shot']->id }}', $event.target.value)">
                                <option value="">— use scene / default —</option>
                                @foreach ($looks as $lk)<option value="{{ $lk->id }}" @selected($sr['effective']['source'] === 'shot' && $sr['effective']['look']?->id === $lk->id)>{{ $lk->name }}</option>@endforeach
                            </select></td>
                            <td>{{ $sr['effective']['look']?->name ?? '—' }} <small class="muted">({{ ['shot' => 'shot', 'scene' => 'scene', 'default' => 'default look'][$sr['effective']['source']] }})</small></td></tr>
                    @endforeach
                </tbody></table>
            </div>
        @endif
        <div class="panel">
            <h4>Continuity notes from the screenplay breakdown</h4>
            @forelse ($notes as $n)
                <p class="activity"><span class="chip-tag">{{ $n->scene?->code() ?? 'All' }}</span> {{ $n->note }}</p>
            @empty
                <p class="muted small-text">No notes mention {{ $character->name }}.</p>
            @endforelse
            @if ($character->continuity_notes)<p class="activity"><span class="chip-tag">Profile</span> {{ $character->continuity_notes }}</p>@endif
        </div>
    @endif

    {{-- ============================== AI GENERATION ============================== --}}
    @if ($tab === 'generate')
        @unless ($aiReady)
            <div class="panel ai-off">
                <h4><span class="limited">⚠</span> AI generation is not switched on yet</h4>
                <p class="muted small-text">{{ \App\Services\Generation\GenerationService::offMessage() }} Everything below is ready; nothing is sent for generation until then.</p>
                <p class="muted small-text">Until then, upload your own reference images in the Reference images tab.</p>
            </div>
        @endunless
        <div class="grid2">
            <form wire:submit="generate" class="panel">
                <h4>Generate reference images</h4>
                <div class="method-cards">
                    @foreach ($models as $id => $m)
                        <label class="method {{ $gen['model'] === $id ? 'on' : '' }}">
                            <span><input type="radio" wire:model.live="gen.model" value="{{ $id }}"> <b>{{ $m['label'] }}</b></span>
                            <small>{{ \App\Support\ProviderText::neutral($m['help']) }}</small>
                            <small>Price: {{ is_numeric($m['price'] ?? null) ? \App\Support\Coins::label((float) $m['price']) . ' per image' . (! empty($m['needs_references']) ? ' + ' . \App\Support\Coins::label((float) $m['price_extra_mp']) . ' per reference image' : '') : 'not set' }}</small>
                        </label>
                    @endforeach
                </div>
                <div class="grid2 tight">
                    <label class="field">View to create
                        <select wire:model.live="gen.view">@foreach (\Illuminate\Support\Arr::except(\App\Models\CharacterReference::ROLES, ['user_photo', 'other', 'hair', 'makeup', 'accessories']) as $key => [$label])<option value="{{ $key }}">{{ $label }}</option>@endforeach</select>
                    </label>
                    <label class="field">Look
                        <select wire:model.live="gen.look"><option value="">Identity only</option>@foreach ($looks as $l)<option value="{{ $l->id }}">{{ $l->name }}</option>@endforeach</select>
                    </label>
                    <label class="field">Image shape
                        <select wire:model="gen.image_size">@foreach (config('cgstudio.ai.image_sizes') as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
                    </label>
                    <label class="field">Variations
                        <select wire:model.live="gen.variations">@for ($i = 1; $i <= config('cgstudio.ai.max_variations'); $i++)<option value="{{ $i }}">{{ $i }}</option>@endfor</select>
                    </label>
                </div>
                @if ($models[$gen['model']]['needs_references'] ?? false)
                    <p class="field">Reference images to keep consistent <span class="tip" title="The AI matches the face and costume in these images. Use your approved main portrait.">ⓘ</span></p>
                    <div class="ref-pick">
                        @forelse ($references as $r)
                            <label class="ref-pick-item {{ in_array((string) $r->asset_id, $gen['refs'], true) ? 'on' : '' }}">
                                <input type="checkbox" wire:model.live="gen.refs" value="{{ $r->asset_id }}">
                                @if ($r->asset->currentVersion)<img src="{{ route('assets.file', $r->asset->currentVersion) }}" alt="">@endif
                                <small>{{ $r->roleLabel() }}</small>
                            </label>
                        @empty
                            <p class="muted small-text">Add a reference image first, or choose the text-only model.</p>
                        @endforelse
                    </div>
                @endif
                <label class="field">Director notes (optional)<textarea wire:model.live.debounce.500ms="gen.notes" rows="2" maxlength="1000" placeholder="e.g. tired eyes, wind in her hair"></textarea><x-preset-field :fields="['asset|character|expression', 'asset|character|pose', 'asset|character|gaze', 'asset|character|light', 'asset|character|style']" title="Director notes" /></label>
                <details><summary class="small-text">Prompt sent for generation (built automatically from the profile and look)</summary><p class="mono small-text prompt-preview">{{ $promptPreview }}</p></details>
                <p class="estimate">Estimated cost: <b>{{ $estimate !== null ? \App\Support\Coins::label($estimate) : 'no price set' }}</b> · results arrive as Draft images to review.</p>
                @error('generate')<p class="error">{{ $message }}</p>@enderror
                <button type="submit" class="primary" @disabled(! $aiReady) title="{{ $aiReady ? '' : 'AI generation is not set up yet' }}">✦ Generate {{ $gen['variations'] }} image(s)</button>
            </form>
            <div class="panel">
                <h4>Generation history</h4>
                @forelse ($generations as $g)
                    <div class="analysis-item" wire:key="gen-{{ $g->id }}">
                        <div class="row between wrap">
                            <span><b>#{{ $g->id }}</b> · {{ \App\Models\CharacterReference::ROLES[$g->params['view'] ?? 'other'][0] ?? '' }} <span class="status gen-{{ $g->status }}">{{ $g->statusLabel() }}</span></span>
                            @if ($g->isRunning())<button type="button" class="small" wire:click="cancelGeneration({{ $g->id }})">Cancel</button>@endif
                        </div>
                        <small class="muted">{{ \App\Support\ProviderText::model($g->model) }} · {{ $g->created_at->diffForHumans() }}{{ $g->estimated_cost !== null ? ' · est. ' . \App\Support\Coins::label($g->estimated_cost) : '' }}</small>
                        @if ($g->error)<p class="error">{{ \App\Support\ProviderText::neutral($g->error) }}</p>@endif
                        @if ($g->status === 'completed')<small class="muted">→ {{ count($g->result_asset_ids ?? []) }} image(s) added to Reference images as Draft.</small>@endif
                    </div>
                @empty
                    <p class="muted small-text">No AI generations yet.</p>
                @endforelse
            </div>
        </div>
    @endif

    {{-- ============================== APPROVE ============================== --}}
    @if ($tab === 'approve')
        @php($ok = [
            'Profile has a name and role' => filled($character->name) && filled($character->role),
            'Main reference image chosen' => (bool) $primary,
            'Default look (' . ($default?->name ?? '—') . ') approved' => $default && $default->status === 'approved',
            'Every scene has a look assigned' => collect(app(\App\Services\Characters\CharacterService::class)->continuity($character))->every(fn ($r) => $r['issue'] === null),
        ])
        <div class="grid2">
            <div class="panel">
                <h4>Approval checklist</h4>
                <ul class="checklist plain">
                    @foreach ($ok as $label => $pass)<li>{!! $pass ? '<span class="chip">✓</span>' : '<span class="limited">○</span>' !!} {{ $label }}</li>@endforeach
                </ul>
                @error('approve')<p class="error">{{ $message }}</p>@enderror
                <div class="row wrap">
                    @if ($character->status === 'draft')<button type="button" wire:click="setStatus('under_review')">Send for review</button>@endif
                    @if ($character->status !== 'approved')<button type="button" class="primary" wire:click="setStatus('approved')">✓ Approve character</button>
                    @else<button type="button" wire:click="setStatus('under_review')">↺ Reopen for changes</button>@endif
                </div>
                <p class="muted small-text">The last item is a warning, not a blocker: scenes can be assigned later.</p>
            </div>
            <div class="panel">
                <h4>What approval means</h4>
                <ul class="checklist">
                    <li>The character’s identity is locked for production. Editing the profile sends it back to review.</li>
                    <li>Approved looks and their approved images become the references used in <b>Storyboards</b> and <b>Shot creation</b>.</li>
                    <li>All images stay versioned in the Asset Library ({{ $character->folder?->name ?? '02 Characters' }} folder).</li>
                </ul>
            </div>
        </div>
    @endif
</div>
