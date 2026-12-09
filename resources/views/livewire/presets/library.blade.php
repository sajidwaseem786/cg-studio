{{-- Preset Settings / creative library — layout, labels and classes of the V1.23 prototype (p20 / pm18). --}}
<div>
    <x-pagehead title="Preset Settings" eyebrow="PRESET SETTINGS / CREATIVE LIBRARY" lead="Create once. Select anywhere. No production prompts.">
        @if ($directorVision)
            <a href="{{ $directorVision }}" wire:navigate class="btn">◎ Director Vision</a>
        @else
            <button type="button" disabled title="Open a project with shots first">◎ Director Vision</button>
        @endif
    </x-pagehead>

    @if (session('status'))
        <div class="note" style="margin:0 0 12px">{{ session('status') }}</div>
    @endif

    <div class="p20-rule">
        <span style="font-size:28px;color:#79dfc2">▦</span>
        <div>
            <b>Visual-first studio · click, select, link and reuse</b>
            <div class="p20-muted">Standard presets are free. Create custom instructions here only. Production references are loaded from the selected shot and approved assets.</div>
        </div>
    </div>

    <div class="p20-shell">
        <aside class="p20-side">
            <div class="p20-kicker">PRESET CATEGORIES</div>
            @foreach ($categories as $key => [$icon, $label])
                <button type="button" wire:click="setCategory('{{ $key }}')" aria-pressed="{{ ! $manage && $cat === $key ? 'true' : 'false' }}"><span style="font-size:19px">{{ $icon }}</span> {{ $label }}</button>
            @endforeach
            <button type="button" wire:click="showMovements">▷ Animated movement library</button>
            @if ($directorVision)
                <a href="{{ $directorVision }}" wire:navigate class="btn" style="text-align:left;display:flex;align-items:center;gap:10px;min-height:43px">◎ Director Vision</a>
            @else
                <button type="button" disabled>◎ Director Vision</button>
            @endif
            <a href="{{ route('presets.ai') }}" wire:navigate class="btn" style="text-align:left;display:flex;align-items:center;gap:10px;min-height:43px">✦ AI Generation Presets</a>
        </aside>

        <section class="p20-panel">
            @if ($manage)
                <div class="pm18-manage">
                    <div class="p20-toolbar">
                        <div style="flex:1">
                            <div class="p20-kicker">YOUR REUSABLE CREATIVE LIBRARY</div>
                            <h2>Manage custom presets</h2>
                            <p class="p20-muted">Private by default. Share with other studio users when a preset is ready.</p>
                        </div>
                        <button type="button" wire:click="$set('manage', false)">← Browse presets</button>
                    </div>
                    <div class="p20-toolbar">
                        <button type="button" wire:click="$set('manageFilter', 'mine')" aria-pressed="{{ $manageFilter === 'mine' ? 'true' : 'false' }}">My presets</button>
                        <button type="button" wire:click="$set('manageFilter', 'public')" aria-pressed="{{ $manageFilter === 'public' ? 'true' : 'false' }}">Public · shared</button>
                        <input type="search" wire:model.live.debounce.300ms="manageSearch" placeholder="Search custom presets…">
                    </div>
                    <div class="pm18-list">
                        @forelse ($mine as $p)
                            <div class="pm18-item" wire:key="m{{ $p->id }}">
                                <div class="pm18-preview">{!! $p->visual() !!}</div>
                                <div class="pm18-info">
                                    <b>{{ $p->name }}</b>
                                    <small>{{ $p->field_label }} · {{ $categories[$p->category][1] ?? $p->category }}</small>
                                    <small>{{ $p->user_id === auth()->id() ? ($p->is_public ? 'Shared with all studio users' : 'Private · only you') : 'Shared by '.($p->user?->name ?? 'a studio user') }}</small>
                                </div>
                                @if ($p->user_id === auth()->id())
                                    <div class="pm18-actions">
                                        <button type="button" wire:click="edit({{ $p->id }})">✎ Edit</button>
                                        <button type="button" wire:click="togglePublic({{ $p->id }})">⇪ {{ $p->is_public ? 'Unpublish' : 'Share' }}</button>
                                        <button type="button" class="pm18-danger" wire:click="delete({{ $p->id }})" wire:confirm="Delete “{{ $p->name }}”? It disappears from browsing; past generations keep their history." aria-label="Delete {{ $p->name }}">🗑 Delete</button>
                                    </div>
                                @endif
                            </div>
                        @empty
                            <div class="pm18-empty">No custom presets here yet. Create one from the visual library.</div>
                        @endforelse
                    </div>
                    <p class="p20-muted">Only the preset instruction is shared, never project files. Delete removes the preset from browsing without deleting existing generation history.</p>
                </div>
            @else
                <div class="p20-toolbar">
                    <div style="flex:1">
                        <div class="p20-kicker">FREE BROWSING</div>
                        <h2>{{ $categories[$cat][1] }}</h2>
                    </div>
                    <button type="button" wire:click="$set('manage', true)">▣ My custom presets</button>
                    <button type="button" class="primary" wire:click="create">＋ Create preset</button>
                </div>
                <div class="p20-toolbar">
                    <input type="search" wire:model.live.debounce.300ms="search" placeholder="⌕ Search name, tags or preset…">
                    <select wire:model.live="field">
                        <option value="">All control groups</option>
                        @foreach ($controls as $id => $label)
                            <option value="{{ $id }}">{{ $label }} · {{ explode('|', $id)[1] ?? '' }}</option>
                        @endforeach
                    </select>
                </div>

                @if ($form)
                    <div class="p20-panel" style="background:#0d1923;margin:15px 0">
                        <div class="p20-toolbar">
                            <h3 style="flex:1">{{ $form['id'] ? 'Edit custom preset' : 'Create custom preset' }}</h3>
                            <button type="button" wire:click="cancel">× Cancel</button>
                        </div>
                        <div class="p20-form">
                            <label class="wide">Apply to control
                                <select wire:model="form.field">
                                    @foreach ($formControls as $id => $label)
                                        <option value="{{ $id }}">{{ $label }} · {{ explode('|', $id)[1] ?? '' }}</option>
                                    @endforeach
                                </select>
                                @error('form.field')<small class="error">{{ $message }}</small>@enderror
                            </label>
                            <label>Preset name
                                <input wire:model="form.name" placeholder="Short visual label">
                                @error('form.name')<small class="error">{{ $message }}</small>@enderror
                            </label>
                            <label>Search tags (comma-separated)
                                <input wire:model="form.tags" placeholder="e.g. rain, suspense">
                            </label>
                            <label class="wide">Custom creative instruction / text
                                <textarea wire:model="form.value" rows="4" placeholder="Author the reusable instruction here only"></textarea>
                                @error('form.value')<small class="error">{{ $message }}</small>@enderror
                            </label>
                        </div>
                        @php $editingPreset = $form['id'] ? \App\Models\LibraryPreset::find($form['id']) : null; @endphp
                        <div class="p20-refstrip">
                            <div class="p20-kicker">REFERENCE MEDIA (OPTIONAL)</div>
                            <div class="p20-form" style="grid-template-columns:repeat(3,minmax(0,1fr))">
                                @foreach (['image' => ['▧', 'Reference image', 'image/jpeg,image/png,image/webp', 'JPG, PNG or WebP · up to 10 MB'], 'audio' => ['♫', 'Reference audio', 'audio/*', 'MP3, WAV, M4A · up to 20 MB'], 'video' => ['▷', 'Animated preview', 'video/mp4,video/quicktime,video/webm', 'MP4, MOV or WebM · up to 50 MB']] as $kind => [$icon, $label, $accept, $hint])
                                    <label>{{ $icon }} {{ $label }}
                                        <input type="file" wire:model="uploads.{{ $kind }}" accept="{{ $accept }}">
                                        <small class="p20-muted">{{ $hint }}</small>
                                        <span wire:loading wire:target="uploads.{{ $kind }}" class="p20-muted">Uploading…</span>
                                        @if ($uploads[$kind]) <small class="p20-selected">✓ {{ $uploads[$kind]->getClientOriginalName() }}</small>
                                        @elseif ($editingPreset?->mediaUrl($kind))
                                            <small class="p20-selected">✓ Attached · <a href="#" wire:click.prevent="removeMedia('{{ $kind }}')">Remove</a></small>
                                        @endif
                                        @error('uploads.'.$kind)<small class="error">{{ $message }}</small>@enderror
                                    </label>
                                @endforeach
                            </div>
                        </div>
                        <p class="p20-muted">Uploaded reference media is stored with this preset. Browsing and reusing it is free.</p>
                        <button type="button" class="primary" wire:click="save">✓ Save</button>
                    </div>
                @endif

                @if ($cat === 'camera')
                    <div class="p20-toolbar">
                        <button type="button" wire:click="showMovements">▶ Browse all animated camera movements</button>
                        <button type="button" wire:click="openProfile" @disabled($shots->isEmpty()) title="{{ $shots->isEmpty() ? 'Open a project with shots first' : 'Save a shot’s camera, lens, lighting and exposure' }}">＋ Save current Director Vision as preset</button>
                    </div>
                    @if ($profile)
                        <div class="p20-panel" style="background:#0d1923;margin:15px 0">
                            <div class="p20-toolbar"><h3 style="flex:1">Save Director Vision as preset</h3><button type="button" wire:click="$set('profile', null)">× Cancel</button></div>
                            <div class="p20-form">
                                <label>Shot ({{ $project?->title }})
                                    <select wire:model="profile.shot">
                                        @foreach ($shots as $s)<option value="{{ $s->id }}">{{ $s->code() }} · {{ \App\Support\CameraPresetMap::describe($s) }}</option>@endforeach
                                    </select>
                                    @error('profile.shot')<small class="error">{{ $message }}</small>@enderror
                                </label>
                                <label>Profile name
                                    <input wire:model="profile.name" placeholder="e.g. Warm low tracking">
                                    @error('profile.name')<small class="error">{{ $message }}</small>@enderror
                                </label>
                                <label class="wide" style="flex-direction:row;align-items:center"><input type="checkbox" wire:model="profile.public" style="width:auto"> Share with all studio users</label>
                            </div>
                            <p class="p20-muted">Saves the shot size, angle, movement, lens, lighting and exposure. Apply it to any shot later.</p>
                            <button type="button" class="primary" wire:click="saveProfile">✓ Save profile</button>
                        </div>
                    @endif
                    @if ($profiles->isNotEmpty())
                        <h3>Saved Director Vision profiles</h3>
                        <div class="p20-grid">
                            @foreach ($profiles as $p)
                                <div class="pm18-card" wire:key="pf{{ $p->id }}">
                                    <button type="button" class="p20-card" wire:click="openDetail({{ $p->id }})">{!! $p->visual() !!}<b>{{ $p->name }}</b><small>Apply reusable camera profile</small></button>
                                    <small class="pm18-scope">{{ $p->user_id === auth()->id() ? ($p->is_public ? 'Shared' : 'Private · only you') : 'Shared by '.($p->user?->name ?? 'a studio user') }}</small>
                                </div>
                            @endforeach
                        </div>
                    @endif
                @endif

                <div>
                    @forelse ($groups as $fid => $items)
                        <div style="margin:18px 0" wire:key="g{{ md5($fid) }}">
                            <h3>{{ $controls[$fid] ?? $items->first()->field_label }} <small class="p20-muted">{{ $items->count() }}</small></h3>
                            <div class="p20-grid">
                                @foreach ($items as $p)
                                    @if ($p->isStandard())
                                        <button type="button" class="p20-card" wire:key="p{{ $p->id }}" wire:click="openDetail({{ $p->id }})">{!! $p->visual() !!}<b>{{ $p->name }}</b><small>Standard · free</small></button>
                                    @else
                                        <div class="pm18-card" wire:key="p{{ $p->id }}">
                                            <button type="button" class="p20-card" wire:click="openDetail({{ $p->id }})">{!! $p->visual() !!}<b>{{ $p->name }}</b><small>{{ $p->tags ? implode(' · ', $p->tags) : 'Custom preset' }}</small></button>
                                            <small class="pm18-scope">{{ $p->user_id === auth()->id() ? ($p->is_public ? 'Shared' : 'Private · only you') : 'Shared by '.($p->user?->name ?? 'a studio user') }}</small>
                                        </div>
                                    @endif
                                @endforeach
                            </div>
                        </div>
                    @empty
                        <p class="p20-muted" style="margin:18px 0">
                            {{ $search !== '' ? 'No preset matches “'.$search.'”.' : 'No standard presets in this category yet. Create your own with ＋ Create preset.' }}
                        </p>
                    @endforelse
                </div>
            @endif
        </section>
    </div>

    @if ($detail)
        <dialog class="p20-picker" x-data x-init="$el.showModal()" @close="$wire.closeDetail()" wire:key="d{{ $detail->id }}">
            <div class="p20-toolbar">
                <h2 style="flex:1">{{ $detail->name }}</h2>
                <button type="button" wire:click="closeDetail">× Close</button>
            </div>
            <div style="max-width:500px">{!! $detail->visual() !!}</div>
            <p class="p20-muted">{{ $detail->field_label }} · {{ $categories[$detail->category][1] ?? $detail->category }}</p>
            @if ($detail->mediaUrl('video'))<video controls width="100%" src="{{ $detail->mediaUrl('video') }}"></video>@endif
            @if ($detail->mediaUrl('audio'))<audio controls src="{{ $detail->mediaUrl('audio') }}" style="width:100%"></audio>@endif
            <p>{{ $detail->value }}</p>
            @if ($detail->tags)
                <div class="p20-tags">@foreach ($detail->tags as $t)<span>{{ $t }}</span>@endforeach</div>
            @endif
            <div class="p20-toolbar">
                <button type="button" wire:click="cloneDetail">＋ Create variation</button>
                @if ($detail->user_id === auth()->id())
                    <button type="button" wire:click="edit({{ $detail->id }})">✎ Edit preset</button>
                    <div class="pm18-actions">
                        <button type="button" wire:click="togglePublic({{ $detail->id }})">⇪ {{ $detail->is_public ? 'Unpublish' : 'Share' }}</button>
                        <button type="button" class="pm18-danger" wire:click="delete({{ $detail->id }})" wire:confirm="Delete “{{ $detail->name }}”?">🗑 Delete</button>
                    </div>
                @endif
            </div>
            @if (str_starts_with($detail->field, 'camera|'))
                <div class="p20-toolbar">
                    @if ($shots->isNotEmpty())
                        <select wire:model="targetShot" aria-label="Shot to apply to">
                            @foreach ($shots as $s)<option value="{{ $s->id }}">Shot {{ $s->code() }}{{ $s->subject ? ' · '.\Illuminate\Support\Str::limit($s->subject, 30) : '' }}</option>@endforeach
                        </select>
                        <button type="button" class="primary" wire:click="applyToShot">◎ Use in Director Vision</button>
                        <small class="p20-muted">{{ $project?->title }} · shot size, angle, movement and lens update the shot; other choices go into the director notes.</small>
                    @else
                        <button type="button" disabled>◎ Use in Director Vision</button><small class="p20-muted">Open a project with shots first.</small>
                    @endif
                    @error('targetShot')<small class="error">{{ $message }}</small>@enderror
                </div>
            @endif
            <p class="p20-muted">Standard preset references and browsing are free. Actual model capabilities are validated in Director Vision.</p>
        </dialog>
    @endif
</div>
