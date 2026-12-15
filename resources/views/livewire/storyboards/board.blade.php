<div>
    <div class="pagehead">
        <div>
            <div class="eyebrow"><a href="{{ route('storyboards.index', $project) }}" wire:navigate>← STORYBOARDS</a></div>
            <h1>{{ $storyboard->name }}</h1>
            @if ($storyboard->description)<p class="board-desc">{{ $storyboard->description }}</p>@endif
            <p class="muted">{{ $panels->count() }} panels · {{ $panels->where('status', 'approved')->count() }} approved · ≈ {{ rtrim(rtrim(number_format($panels->sum('duration_seconds'), 1), '0'), '.') }} s total</p>
        </div>
        <div class="row">
            <span class="status status-{{ $storyboard->status }}">{{ $storyboard->status === 'approved' ? 'Approved' : 'In progress' }}</span>
            @unless ($editing)<button type="button" class="small" wire:click="openSettings">⚙ Sequence settings</button>@endunless
        </div>
    </div>
    <x-cgux-bar />

    @if ($editing)
        <form wire:submit="saveSettings" class="panel sb-settings">
            <h4>Sequence settings</h4>
            <div class="grid2 tight">
                <label class="field">Name<input type="text" wire:model="name" maxlength="120" required></label>
                <label class="field">Description <span class="muted">(optional)</span><textarea wire:model="description" rows="2" maxlength="2000" placeholder="What happens in this sequence"></textarea></label>
            </div>
            @error('name')<span class="error">{{ $message }}</span>@enderror
            @if ($allScenes->isNotEmpty())
                <p class="field">Scenes in this storyboard <span class="tip" title="Unticking a scene removes its panels from this storyboard. Panel images stay in the Asset Library.">ⓘ</span></p>
                <div class="chips">
                    @foreach ($allScenes as $sc)
                        <label class="chip-check"><input type="checkbox" wire:model="sceneSelection" value="{{ $sc->number }}"> {{ $sc->code() }} · {{ \Illuminate\Support\Str::limit($sc->heading, 40) }}
                            @if ($n = $groups->get((string) $sc->number)?->count())<small class="muted">({{ $n }} panels)</small>@endif</label>
                    @endforeach
                </div>
                <label class="check"><input type="checkbox" wire:model="starterForNew"> Add starter panels for newly added scenes</label>
            @endif
            @error('sceneSelection')<span class="error">{{ $message }}</span>@enderror
            @error('settings')<p class="error">{{ $message }}</p>@enderror
            <div class="row wrap">
                <button type="submit" class="primary" wire:loading.attr="disabled"
                    wire:confirm="Save settings? Panels of any scene you unticked will be removed from this storyboard (images stay in the Asset Library).">Save settings</button>
                <button type="button" wire:click="$set('editing', false)">Cancel</button>
            </div>
            <div class="danger-zone panel">
                <div class="row between wrap">
                    <div><b>Delete storyboard</b><br><small class="muted">Removes this sequence and its {{ $panels->count() }} panels. Panel images stay in the Asset Library (03 Storyboards).</small></div>
                    <button type="button" class="danger" wire:click="deleteBoard"
                        wire:confirm="Delete the storyboard “{{ $storyboard->name }}” and its {{ $panels->count() }} panels? Panel images stay in the Asset Library. This cannot be undone.">Delete storyboard</button>
                </div>
            </div>
        </form>
    @endif

    @if ($storyboard->isOutdated())
        <p class="note warn-note">⚠ The screenplay breakdown has changed since this storyboard was created. Check scenes and shots against the new breakdown.</p>
    @endif
    @if ($notice)<p class="note" role="status">{{ $notice }}</p>@endif

    {{-- Animatic: plays panel images in order with their durations (no editing, no audio). --}}
    <div class="panel animatic" x-data="{ frames: @js($animatic), i: 0, playing: false, timer: null,
            play() { if (!this.frames.length) return; this.playing = true; this.tick(); },
            tick() { clearTimeout(this.timer); this.timer = setTimeout(() => { if (this.i < this.frames.length - 1) { this.i++; this.tick(); } else { this.playing = false; } }, this.frames[this.i].ms); },
            stop() { this.playing = false; clearTimeout(this.timer); } }">
        <div class="row between wrap">
            <h4 style="margin:0">▶ Animatic preview <span class="tip" title="Plays the panels in order using each panel's duration. A timing check, not an edit.">ⓘ</span></h4>
            <div class="row">
                <button type="button" class="small" x-show="!playing" @click="i = 0; play()" :disabled="!frames.length">▶ Play</button>
                <button type="button" class="small" x-show="playing" @click="stop()">■ Stop</button>
                <button type="button" class="small" @click="stop(); i = Math.max(0, i - 1)">‹</button>
                <button type="button" class="small" @click="stop(); i = Math.min(frames.length - 1, i + 1)">›</button>
            </div>
        </div>
        <template x-if="frames.length">
            <div class="animatic-screen">
                <img :src="frames[i].src" alt="">
                <div class="animatic-caption"><b x-text="frames[i].code"></b> <span x-text="frames[i].action"></span> <small x-text="(i + 1) + ' / ' + frames.length"></small></div>
            </div>
        </template>
        <p class="muted small-text" x-show="!frames.length">Add images to panels to preview the animatic.</p>
    </div>

    <div class="row wrap board-actions">
        <button type="button" wire:click="sketchMissing" wire:loading.attr="disabled">✎ Quick sketch for panels without an image <span class="muted">(free)</span></button>
        <button type="button" class="primary" wire:click="approveBoard" @disabled($storyboard->status === 'approved')>✓ Approve storyboard</button>
    </div>
    @error('approve')<p class="error">{{ $message }}</p>@enderror

    @foreach ($storyboard->scene_numbers ?? [] as $num)
        @php($scene = $scenes->get($num))
        @php($list = $groups->get($num, collect()))
        <section class="scene-board" wire:key="scene-{{ $num }}">
            <div class="row between wrap scene-board-head">
                <div class="scene-head">
                    <span class="scene-code">SC{{ \App\Models\StoryboardPanel::pad((string) $num) }}</span>
                    <div><b>{{ $scene?->heading ?? 'Scene ' . $num }}</b><small class="muted">{{ $scene ? implode(', ', $scene->characters ?? []) : '' }}</small></div>
                </div>
                <div class="row">
                    <button type="button" class="small" wire:click="renumber('{{ $num }}')" title="Number shots 1, 2, 3… in this order">⇅ Renumber shots</button>
                    <button type="button" class="small" wire:click="addPanel('{{ $num }}')">＋ Panel</button>
                </div>
            </div>
            <div class="panel-grid">
                @forelse ($list as $p)
                    <div class="sb-card status-border-{{ $p->status }}" wire:key="panel-{{ $p->id }}">
                        <a href="{{ route('storyboards.panel', [$project, $storyboard, $p]) }}" wire:navigate class="sb-img">
                            @if ($p->asset?->currentVersion)
                                <img src="{{ route('assets.file', $p->asset->currentVersion) }}" alt="{{ $p->code() }}" loading="lazy">
                            @else
                                <span>No image yet</span>
                            @endif
                            <span class="badge">{{ $p->shotCode() }}</span>
                        </a>
                        <div class="sb-body">
                            <div class="row between">
                                <small><b>{{ \App\Models\StoryboardPanel::FRAMINGS[$p->framing][1] ?? '' }}</b> · {{ \App\Models\StoryboardPanel::MOVEMENTS[$p->movement] ?? '' }} · {{ rtrim(rtrim(number_format($p->duration_seconds, 1), '0'), '.') }}s</small>
                                <span class="status status-{{ $p->status }}">{{ $p->statusLabel() }}</span>
                            </div>
                            <p class="sb-action">{{ \Illuminate\Support\Str::limit($p->action, 110) ?: '—' }}</p>
                            @if ($p->characters)<small class="muted">♙ {{ implode(', ', $p->characters) }}</small>@endif
                            <div class="row sb-tools">
                                <button type="button" class="small" wire:click="move({{ $p->id }}, -1)" aria-label="Move earlier">‹</button>
                                <button type="button" class="small" wire:click="move({{ $p->id }}, 1)" aria-label="Move later">›</button>
                                <button type="button" class="small" wire:click="duplicate({{ $p->id }})" title="Duplicate">⧉</button>
                                <a class="btn small" href="{{ route('storyboards.panel', [$project, $storyboard, $p]) }}" wire:navigate>Edit</a>
                                <button type="button" class="small danger" wire:click="remove({{ $p->id }})" wire:confirm="Remove {{ $p->code() }}? Its image stays in the Asset Library.">×</button>
                            </div>
                        </div>
                    </div>
                @empty
                    <p class="muted small-text">No panels for this scene yet.</p>
                @endforelse
            </div>
        </section>
    @endforeach
</div>
