{{-- Generation Overview — V1.40 route generation (cg35 Universal Generation Center + readiness table). --}}
<div @if ($running) wire:poll.10s @endif>
    <x-pagehead title="Generation" lead="Track shot readiness, takes and audio; open the existing generation tools." eyebrow="CG STUDIO / PRODUCTION CONTROL" badge="V1.40" />
    <aside class="cg25-pageguide" aria-label="How it works"><span class="cg25-i" aria-hidden="true">i</span><div><strong>How it works</strong><p>Use this overview to identify shots that still need approved frames or takes. Open an individual shot to generate in Final Shot Image or Final Video, or prepare voices separately. Every paid job is quoted and confirmed in its own workspace.</p></div></aside>

    <div class="cg35">
        <div class="panel" style="margin:12px 0">
            <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap">
                <div>
                    <div class="eyebrow">CG STUDIO / V1.40 · UNIFIED INTELLIGENT FILM PRODUCTION</div>
                    <h2 style="margin:4px 0">{{ $project->title }}</h2>
                    <small class="muted">{{ $shots->count() }} shots · {{ rtrim(rtrim(number_format($seconds, 1), '0'), '.') }} seconds</small>
                    <div class="row" style="gap:10px;margin-top:6px">
                        <label>Mode<br><select wire:model.live="mode"><option>Guided</option><option>Professional</option></select></label>
                        <label>Scope<br><select wire:model.live="scope"><option value="all">All shots</option>@foreach ($scenes as $sc)<option value="{{ $sc->id }}">{{ $sc->folderName() }}</option>@endforeach</select></label>
                    </div>
                </div>
                <div class="toolbar" style="align-self:flex-start">
                    @if (Route::has('wiki.index'))<a class="btn" href="{{ route('wiki.index') }}" wire:navigate>Learn / Mini Wiki</a>@endif
                    <a class="btn" href="{{ route('projects.overview', $project) }}" wire:navigate>Production dashboard</a>
                </div>
            </div>
        </div>

        <div class="v27"><div class="v27grid">
            @foreach ($counts as $k => $n)
                <div class="v27panel"><small>{{ $k }}</small><b class="v27stat" @if ($k === 'Blocked' && $n) style="color:#f08c8c" @endif>{{ $n }}</b></div>
            @endforeach
        </div></div>

        <div class="panel" style="margin:12px 0">
            <h3 style="margin-top:0">Universal Generation Center</h3>
            <p class="muted">Ready frames and videos at a glance. Dependent jobs wait for approval. {{ $mode === 'Guided' ? 'Guided mode shows the reason each job is blocked.' : 'Professional mode shows model estimates for every job.' }}</p>
            <select wire:model.live="filter" aria-label="Filter operations"><option>All</option><option>Ready</option><option>Blocked</option><option>Review</option><option>Approved</option><option>Specialist</option></select>
            <div class="toolbar" style="margin:8px 0"><button type="button" wire:click="selectAllReady">Select all ready</button><button type="button" wire:click="$set('selected', [])">Clear</button></div>
            <div class="table-scroll" style="max-height:560px;overflow:auto">
                <table class="table" style="width:100%">
                    <thead><tr><th></th><th>Shot / operation</th><th>Status</th><th>Estimate</th><th>Action</th></tr></thead>
                    <tbody>
                        @forelse ($ops as $o)
                            <tr wire:key="op-{{ $o['key'] }}">
                                <td><input type="checkbox" value="{{ $o['key'] }}" wire:model.live="selected" @disabled($o['status'] !== 'Ready') aria-label="Select {{ $o['shot']->code() }} {{ $o['op'] }}"></td>
                                <td>{{ $o['shot']->shotCode() }} · {{ $o['op'] }}<br><small class="muted">{{ \Illuminate\Support\Str::limit($o['shot']->purpose ?: $o['shot']->action, 40) }}</small></td>
                                <td>{{ $o['status'] }}<br><small class="muted">{{ $o['why'] }}</small></td>
                                <td>{{ $o['usd'] !== null ? \App\Support\Coins::label($o['usd']) : '—' }}</td>
                                <td><a class="btn small" href="{{ $o['url'] }}" wire:navigate>Open</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="muted">No operations at this filter.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div style="display:flex;justify-content:space-between;align-items:center;margin-top:10px;gap:10px;flex-wrap:wrap">
                <div><b>{{ count($selected) }} selected · {{ \App\Support\Coins::label($selTotal) }} est.</b><br><small class="muted">fal.ai list prices; each job shows its exact quote before you confirm it.</small></div>
                <button type="button" class="primary" wire:click="$set('confirming', true)" @disabled(! $selected)>Review &amp; confirm generation</button>
            </div>
            @if ($confirming && $selected)
                <div class="v35-panel" role="dialog" aria-label="Batch quotation" style="margin-top:10px">
                    <b>Confirm {{ count($selected) }} paid fal.ai job(s) · about {{ \App\Support\Coins::label($selTotal) }}</b>
                    <p class="muted">Frames use the default frame model from AI presets (text-only when a shot has no reference images); videos use the default final-video model at the nearest supported duration. Each job is sent once — no automatic retries. Every result arrives as a new pending version for review.</p>
                    @unless (\App\Services\Ai\FalClient::configured())<p class="error">{{ \App\Services\Generation\GenerationService::offMessage() }}</p>@endunless
                    <div class="toolbar"><button type="button" class="primary" wire:click="confirmBatch" wire:confirm="Spend about {{ \App\Support\Coins::label($selTotal) }} on {{ count($selected) }} fal.ai job(s)?" @disabled(! \App\Services\Ai\FalClient::configured())>Confirm &amp; generate</button><button type="button" wire:click="$set('confirming', false)">Cancel</button></div>
                </div>
            @endif
            @if ($batchReport)<div class="note" role="status">@foreach ($batchReport as $r)<div>{{ $r }}</div>@endforeach</div>@endif
        </div>

        <div class="panel" style="margin:12px 0">
            <h3 style="margin-top:0">Other generation operations</h3>
            <p class="muted">Use the existing specialist tools for provider-specific or multi-input operations.</p>
            <div class="toolbar">
                <a class="btn" href="{{ route('characters.index', $project) }}" wire:navigate>Characters, props, environments</a>
                <a class="btn" href="{{ route('storyboards.index', $project) }}" wire:navigate>Storyboard</a>
                <a class="btn" href="{{ route('generation.voices', $project) }}" wire:navigate>Voice / lip sync</a>
                <a class="btn" href="{{ route('post.titles', $project) }}" wire:navigate>Sound &amp; music</a>
                @if (Route::has('multicam.index'))<a class="btn" href="{{ route('multicam.index', $project) }}" wire:navigate>Multi-camera</a>@endif
                <a class="btn" href="{{ route('world.index', $project) }}" wire:navigate>3D assets</a>
                <a class="btn" href="{{ route('presets.ai') }}" wire:navigate>AI presets &amp; models</a>
            </div>
        </div>
    </div>

    @include('partials.generation-nav')
    <div class="stat-row">
        <div class="panel stat"><b>{{ $shots->filter->framesApproved()->count() }} / {{ $shots->count() }}</b><small>Frame readiness</small></div>
        <div class="panel stat"><b>{{ $shots->filter(fn ($s) => $s->videoAsset)->count() }}</b><small>Shots with takes</small></div>
        <div class="panel stat"><b>{{ $approvedTakes }}</b><small>Approved takes</small></div>
        <div class="panel stat"><b>{{ \App\Services\Ai\FalClient::configured() ? 'Connected' : 'Not connected' }}</b><small>Live jobs · fal.ai</small></div>
    </div>
    @include('livewire.generation.partials.shot-table')
</div>
