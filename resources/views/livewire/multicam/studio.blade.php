{{-- Multi-Camera Studio — V1.40 route multicam (mc-* markup). --}}
<div>
    <x-pagehead title="Multi-Camera Studio" lead="One master performance, two to five independent camera sources." :project="$project" />
    @if ($notice)<p class="note" role="status">{{ $notice }}</p>@endif

    <section class="mc-panel panel">
        <div class="v27row" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center"><span class="v27tag">V1.40 / MASTER PERFORMANCE ENGINE</span><span style="flex:1"></span>
            @if ($h)<a class="btn" href="{{ route('generation.shot', [$project, $h]) }}" wire:navigate>Single Camera workspace</a>@endif
            <a class="btn" href="{{ route('protection.index', $project) }}" wire:navigate>Department briefs</a>
            <a class="btn" href="{{ route('wallet.index') }}" wire:navigate>Team wallet</a></div>
        <p class="v27hint">ⓘ Choose one approved performance, then reproduce it from independent perspectives. Matching timecode does not guarantee identical movements; review every angle before editing.</p>
        <label class="field">Shot<select wire:model.live="shot">@foreach ($shots as $x)<option value="{{ $x->id }}">{{ $x->code() }} · {{ \Illuminate\Support\Str::limit($x->purpose ?: $x->action, 50) }}</option>@endforeach</select></label>
    </section>

    @if ($h)
    <section class="mc-panel panel">
        <h3>1 · Master performance &amp; common timing</h3>
        <p class="v27hint">ⓘ Camera A is the master. Choose an existing take or upload a source you have permission to use. Lock the performance, duration, frame rate and audio before requesting new angles. Unlocking creates a new reference revision and makes older approvals stale.</p>
        <div class="split">
            <div>
                @if ($sources[0])<video src="{{ route('assets.file', $sources[0]) }}" controls playsinline preload="metadata" style="width:100%"></video>@else<div class="frame-preview"><span>No video attached</span></div>@endif
                <label class="field">Existing production take
                    <select wire:change="chooseMaster($event.target.value)" @disabled($s?->master_locked)><option value="">Choose existing take</option>@foreach ($masters as $v)<option value="{{ $v->id }}" @selected($masterVersion === $v->id)>{{ $v->asset->title }} · v{{ $v->version }} · {{ \App\Models\Asset::STATUSES[$v->asset->status] ?? '' }}</option>@endforeach</select></label>
                <form wire:submit="uploadMaster"><label class="field">Upload master performance (128 MB max)<input type="file" wire:model="masterUpload" accept="video/*" @disabled($s?->master_locked)></label>@error('masterUpload')<span class="error">{{ $message }}</span>@enderror<button class="small" @disabled($s?->master_locked)>Upload</button></form>
            </div>
            <div>
                <label class="field">Duration (1–30 seconds)<input type="number" min="1" max="30" step="0.1" wire:model.blur="duration" @disabled($s?->master_locked)></label>
                <label class="field">Common frame rate<select wire:model.live="fps" @disabled($s?->master_locked)><option value="24">24 fps</option><option value="25">25 fps</option><option value="30">30 fps</option></select></label>
                <label class="field">Shared action and continuity notes<textarea wire:model.blur="sharedNotes" rows="3" maxlength="3000"></textarea></label>
                <label><input type="checkbox" wire:model="permission" style="width:auto"> I have permission to use these references.</label>
                <div class="toolbar">
                    @if ($s?->master_locked)
                        <span class="v27tag">Locked · revision {{ $s->master_revision }}</span><button type="button" wire:click="unlockMaster" wire:confirm="Unlock the master? Older camera takes become stale.">Unlock master</button>
                    @else
                        <button type="button" class="primary" wire:click="lockMaster">Approve &amp; lock master</button><span class="v27tag">Draft</span>
                    @endif
                </div>
            </div>
        </div>
    </section>

    <section class="mc-panel panel">
        <div style="display:flex;justify-content:space-between;align-items:center"><h3>2 · Configure camera angles</h3>
            <label>Camera count<select wire:change="setCount($event.target.value)">@for ($n = 2; $n <= 5; $n++)<option @selected(count($cameras) === $n)>{{ $n }}</option>@endfor</select></label></div>
        <p class="v27hint">ⓘ Each camera keeps independent framing, motion and notes. Camera geometry is schematic and provider support must be verified; unsupported controls become prompt guidance. Camera A is the reference source.</p>
        <div class="split">
            <div>
                <svg viewBox="0 0 400 300" style="width:100%;background:#0f1d27;border-radius:8px" role="img" aria-label="Top view of camera positions">
                    @foreach ([40, 80, 120] as $r)<circle cx="200" cy="150" r="{{ $r }}" fill="none" stroke="#2c4250" stroke-dasharray="4 4"/>@endforeach
                    <path d="M20 150H380M200 10V290" stroke="#22343f"/>
                    <circle cx="200" cy="150" r="13" fill="#e6c170"/><text x="200" y="128" fill="#c8d6dc" font-size="11" text-anchor="middle">Subject</text>
                    @foreach ($cameras as $i => $c)
                        @php($rad = deg2rad((float) $c['angle'] + 90)) @php($d = min(130, 18 * (float) $c['distance'] + 20))
                        @php($cx = 200 + cos($rad) * $d) @php($cy = 150 + sin($rad) * $d)
                        <g wire:click="$set('active', {{ $i }})" style="cursor:pointer"><path d="M{{ $cx }} {{ $cy }}L200 150" stroke="{{ $i === $active ? '#79dfc2' : '#4d6b7a' }}" stroke-dasharray="3 3"/><rect x="{{ $cx - 11 }}" y="{{ $cy - 9 }}" width="22" height="18" rx="3" fill="{{ $i === $active ? '#79dfc2' : '#4d6b7a' }}"/><text x="{{ $cx }}" y="{{ $cy + 4 }}" font-size="11" text-anchor="middle" fill="#0c1119">{{ chr(65 + $i) }}</text></g>
                    @endforeach
                </svg>
                <div class="toolbar">@foreach ($cameras as $i => $c)<button type="button" wire:click="$set('active', {{ $i }})" @class(['primary' => $i === $active])>CAM {{ chr(65 + $i) }}</button>@endforeach</div>
                <div class="toolbar"><a class="btn" href="{{ route('shots.show', [$project, $h, 'tab' => 'camera']) }}" wire:navigate>Open full Director Vision</a><a class="btn" href="{{ route('world.index', $project) }}" wire:navigate>Open 3D World, Blocking &amp; Camera Rehearsal</a><a class="btn" href="{{ route('shots.show', [$project, $h, 'tab' => 'frames']) }}" wire:navigate>Open frame creation</a></div>
            </div>
            @php($c = $cameras[$active] ?? null)
            @if ($c)
            <div wire:key="cam-{{ $c['id'] }}">
                <h4>CAM {{ chr(65 + $active) }} · {{ $c['name'] }}</h4>
                <label class="field">Camera name<input wire:model.blur="cameras.{{ $active }}.name" maxlength="60"></label>
                <div class="v27two" style="grid-template-columns:repeat(3,1fr)">
                    <label>Angle (degrees)<input type="number" wire:model.blur="cameras.{{ $active }}.angle"></label>
                    <label>Lens (mm)<input type="number" wire:model.blur="cameras.{{ $active }}.lens"></label>
                    <label>Height (m)<input type="number" step="0.1" wire:model.blur="cameras.{{ $active }}.height"></label>
                    <label>Distance (m)<input type="number" step="0.1" wire:model.blur="cameras.{{ $active }}.distance"></label>
                    <label>Tilt (degrees)<input type="number" wire:model.blur="cameras.{{ $active }}.tilt"></label>
                    <label>Roll (degrees)<input type="number" wire:model.blur="cameras.{{ $active }}.roll"></label>
                </div>
                @error('cameras.*')<span class="error">{{ $message }}</span>@enderror
                <label class="field">Shot size<select wire:model.live="cameras.{{ $active }}.size">@foreach (\App\Livewire\Multicam\Studio::SIZES as $x)<option>{{ $x }}</option>@endforeach</select></label>
                <label class="field">Movement<select wire:model.live="cameras.{{ $active }}.movement">@foreach (\App\Livewire\Multicam\Studio::MOVES as $x)<option>{{ $x }}</option>@endforeach</select></label>
                <label class="field">Director Vision Notes<textarea wire:model.blur="cameras.{{ $active }}.notes" rows="2" maxlength="2000"></textarea></label>
                @if ($active > 0)
                    <form wire:submit="importCamera"><label class="field">Import camera video (128 MB max)<input type="file" wire:model="cameraUpload" accept="video/*"></label>@error('cameraUpload')<span class="error">{{ $message }}</span>@enderror<button class="small">Import take</button></form>
                    @if ($c['take_asset_id'] && $s && $c['master_revision'] !== $s->master_revision)<p class="error small-text">Take made against an older master revision — review again.</p>@endif
                @endif
            </div>
            @endif
        </div>
    </section>

    <section class="mc-panel panel">
        <h3>3 · Generation &amp; take review</h3>
        <p class="v27hint">ⓘ Each request is quoted before anything runs. No automatic retries.</p>
        <label class="field">Candidate model<select wire:model.live="quoteModel">@foreach ($models as $id => $m)<option value="{{ $id }}">{{ $m['label'] ?? $id }}</option>@endforeach</select></label>
        <div class="toolbar"><button type="button" class="primary" wire:click="quoteCameras('selected')" @disabled($active === 0)>Quote selected camera</button><button type="button" wire:click="quoteCameras('missing')">Quote missing angles</button></div>
        @if ($quote)<p class="note">{{ $quote }}</p>
            @if ($quoteWhich)<div class="toolbar"><button type="button" class="primary" wire:click="confirmCameras" wire:confirm="Confirm the paid fal.ai camera request(s)? {{ $quote }}" @disabled(! \App\Services\Ai\FalClient::configured())>Confirm &amp; generate</button><button type="button" wire:click="$set('quote', '')">Cancel</button></div>
                @unless (\App\Services\Ai\FalClient::configured())<p class="v27hint">ⓘ {{ \App\Services\Generation\GenerationService::offMessage() }}</p>@endunless
            @endif
        @endif
    </section>

    <section class="mc-panel panel" x-data="{ t: 0, vids() { return [...$el.querySelectorAll('video[data-cam]')] }, play() { const t = this.vids()[0]?.currentTime || 0; this.vids().forEach(v => { v.currentTime = t; v.play().catch(() => {}) }) }, pause() { this.vids().forEach(v => v.pause()) } }"
        @timeupdate.capture="if ($event.target.dataset.cam === '0') t = $event.target.currentTime">
        <h3>4 · Multicam editorial preview</h3>
        <p class="v27hint">ⓘ All configured camera monitors are shown; only actual imported or selected media plays. Time-aligned playback is a local preview, not frame-accurate sync. Cut selections do not modify source footage.</p>
        <div class="v31-monitors">
            @foreach ($cameras as $i => $c)
                <div class="v31-monitor" wire:key="mon-{{ $c['id'] }}">
                    @if ($sources[$i])<video data-cam="{{ $i }}" src="{{ route('assets.file', $sources[$i]) }}" playsinline preload="metadata" muted style="width:100%"></video>@else<div class="frame-preview"><span>No video attached</span></div>@endif
                    <b>CAM {{ chr(65 + $i) }}</b> <small class="muted">{{ $sources[$i] ? ($i === 0 ? 'Master' : (\App\Models\Asset::STATUSES[$sources[$i]->asset->status] ?? '')) : 'Awaiting source' }}</small>
                    <button type="button" class="small" @click="$wire.addCut(t, {{ $i }})">Cut to CAM {{ chr(65 + $i) }} here</button>
                </div>
            @endforeach
        </div>
        <div class="toolbar"><button type="button" @click="play()">Play together</button><button type="button" @click="pause()">Pause</button><b x-text="t.toFixed(2) + ' s'"></b></div>
        @forelse ($s?->cuts ?? [] as $i => $cut)
            <div class="v29-row"><span>{{ number_format($cut['t'], 2) }} s → CAM {{ chr(65 + $cut['camera']) }}</span><button type="button" class="small" wire:click="removeCut({{ $i }})">Remove</button></div>
        @empty
            <p>No cuts yet — seek and choose a camera.</p>
        @endforelse
        @if ($s)
            <label><input type="checkbox" style="width:auto" wire:click="toggleReviewed" @checked($s->cuts_reviewed)> I reviewed timing, action continuity and audio sync.</label>
            <div class="toolbar">
                <a class="btn primary" href="{{ route('multicam.export', [$project, $s, 'json']) }}">Export camera / cut manifest</a>
                <a class="btn" href="{{ route('multicam.export', [$project, $s, 'csv']) }}">Export edit decision CSV</a>
                <a class="btn" href="{{ route('post.review', $project) }}" wire:navigate>Existing timeline</a>
                <a class="btn" href="{{ route('post.export', $project) }}" wire:navigate>DaVinci Resolve export workspace</a>
            </div>
            <p class="v27hint">ⓘ Manifest and CSV contain camera files, matching start timecode and cut positions for manual relinking in Resolve. They are not a native Resolve multicam clip or a rendered film.</p>
        @endif
    </section>
    @else
        <p class="note">This project has no shots yet.</p>
    @endif
</div>
