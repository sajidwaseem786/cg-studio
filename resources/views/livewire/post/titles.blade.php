<div @if ($running) wire:poll.5s @endif>
    <div class="pagehead">
        <div>
            <div class="eyebrow">PROJECT / {{ strtoupper($project->title) }}</div>
            <h1>Title animation</h1>
            <p class="muted">Animated title cards made by AI (text-to-video) or uploaded from a designer. Every take is a version of the title’s asset in 06 Final Production › Titles. Approved opening and end titles are placed in the DaVinci Resolve timeline automatically.</p>
        </div>
        <span class="pagebadge">Project workspace</span>
    </div>
    <x-cgux-bar />
    @include('partials.post-nav')
    @unless ($aiReady)<p class="note small-text ai-off-inline"><span class="limited">⚠</span> {{ \App\Services\Generation\GenerationService::offMessage() }} You can still upload title animations.</p>@endunless
    @if ($notice)<p class="note" role="status">{{ $notice }}</p>@endif

    <form class="panel" wire:submit="save">
        <h4 style="margin-top:0">{{ $editing ? 'Edit title card' : 'New title card' }}</h4>
        <div class="grid2 tight">
            <label class="field">Title text<input type="text" wire:model="form.title" maxlength="120">@error('form.title')<span class="error">{{ $message }}</span>@enderror</label>
            <label class="field">Second line (optional)<input type="text" wire:model="form.subtitle" maxlength="160" placeholder="e.g. A CG Films short">@error('form.subtitle')<span class="error">{{ $message }}</span>@enderror</label>
            <label class="field">Placement<select wire:model="form.placement">@foreach (\App\Models\TitleAnimation::PLACEMENTS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></label>
            <label class="field">Look<select wire:model="form.style">@foreach (\App\Models\TitleAnimation::STYLES as $k => [$l, $d])<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></label>
            <label class="field">Length (s)<input type="number" step="0.5" min="2" max="15" wire:model="form.duration_seconds">@error('form.duration_seconds')<span class="error">{{ $message }}</span>@enderror</label>
            <label class="field">Notes for the AI (optional)<input type="text" wire:model="form.notes" maxlength="1000" placeholder="e.g. sunflowers sway behind the letters"><x-preset-field :fields="['editorial|effect', 'editorial|title', 'asset|environment|weather', 'asset|environment|time']" mode="append" title="Notes for the AI" /></label>
        </div>
        <div class="row"><button type="submit" class="primary">{{ $editing ? 'Save' : '+ Add title card' }}</button>@if ($editing)<button type="button" wire:click="cancelEdit">Cancel</button>@endif</div>
    </form>

    @forelse ($titles as $t)
        @php($a = $t->asset)
        @php($o = $ai[$t->id])
        @php($cfg = $models[$o['model']] ?? null)
        <div class="panel title-card" wire:key="tc-{{ $t->id }}">
            <div class="row between wrap">
                <div>
                    <h3 style="margin:0">“{{ $t->title }}”@if ($t->subtitle) <small class="muted">/ {{ $t->subtitle }}</small>@endif</h3>
                    <small class="muted">{{ $t->placementLabel() }} · {{ $t->styleLabel() }} · {{ rtrim(rtrim(number_format($t->duration_seconds, 1), '0'), '.') }} s</small>
                </div>
                <div class="row">
                    @if ($a)@include('partials.status-chip', ['status' => $a->status])@endif
                    <button type="button" class="small" wire:click="edit({{ $t->id }})">Edit</button>
                    <button type="button" class="small danger" wire:click="remove({{ $t->id }})" wire:confirm="Remove this title card? Its animation stays in the Asset Library.">Remove</button>
                </div>
            </div>
            <div class="title-body">
                <div>
                    @if ($a?->currentVersion)
                        <video class="take-player" controls preload="metadata" src="{{ route('assets.file', $a->currentVersion) }}" wire:key="tv-{{ $a->current_version_id }}"></video>
                        <div class="row wrap">
                            @if ($a->status !== 'approved')<button type="button" class="primary small" wire:click="review({{ $t->id }}, 'approved')">✓ Approve</button>@endif
                            @if ($a->status !== 'rejected')<button type="button" class="danger small" wire:click="review({{ $t->id }}, 'rejected')">✕ Reject</button>@endif
                            <a class="btn small" href="{{ route('assets.show', [$project, $a]) }}" wire:navigate>Asset →</a>
                        </div>
                        <div class="take-strip">
                            @foreach ($a->versions as $v)
                                <button type="button" wire:key="tvv-{{ $v->id }}" @class(['take-chip', 'on' => $v->id === $a->current_version_id]) wire:click="useTake({{ $t->id }}, {{ $v->id }})" title="Make current">
                                    <b>v{{ $v->version }}</b>@if ($v->id === $a->approved_version_id)<span class="status status-approved">approved</span>@endif
                                    <small class="muted">{{ $v->generation ? 'AI' : 'upload' }}</small>
                                </button>
                            @endforeach
                        </div>
                    @else
                        <div class="title-empty muted">No animation yet</div>
                    @endif
                </div>
                <div class="stack">
                    <h4 style="margin:0">Generate with AI</h4>
                    <label class="field">Model<select wire:model.live="ai.{{ $t->id }}.model">@foreach ($models as $id => $m)<option value="{{ $id }}">{{ $m['label'] }}</option>@endforeach</select></label>
                    @if ($cfg)<small class="muted">{{ \App\Support\ProviderText::neutral($cfg['help']) }}</small>@endif
                    <div class="row wrap">
                        <label class="field compact">Length<select wire:model.live="ai.{{ $t->id }}.duration">@foreach ($cfg['durations'] ?? [] as $d)<option value="{{ $d }}">{{ $d }} s</option>@endforeach</select></label>
                        @if (($cfg['adapter'] ?? '') === 'veo_t2v')<label class="field compact">Size<select wire:model.live="ai.{{ $t->id }}.resolution"><option value="1080p">1080p</option><option value="720p">720p</option></select></label>@endif
                    </div>
                    @php($est = \App\Services\Generation\GenerationService::estimate($cfg, (int) $o['duration']))
                    <button type="button" class="primary" wire:click="generate({{ $t->id }})" @disabled(! $aiReady) wire:confirm="Generate a title animation for about {{ \App\Support\Coins::label((float) $est) }}?">✦ Generate · est. {{ \App\Support\Coins::label((float) $est) }}</button>
                    @error("ai.{$t->id}")<p class="error">{{ $message }}</p>@enderror
                    <h4 style="margin:8px 0 0">…or upload</h4>
                    <input type="file" wire:model="upload.{{ $t->id }}" accept="video/*">
                    @if (! empty($upload[$t->id]))<button type="button" class="small" wire:click="uploadTake({{ $t->id }})">Upload as new take</button>@endif
                    @error("upload.{$t->id}")<p class="error">{{ $message }}</p>@enderror
                </div>
            </div>
        </div>
    @empty
        <div class="empty-state panel"><h2>No title cards yet</h2><p class="muted">Add the opening title above.</p></div>
    @endforelse

    @if ($jobs->isNotEmpty())
        <h3 class="section-title">Title animation jobs</h3>
        <div class="panel">@include('partials.ai-jobs', ['jobs' => $jobs, 'showSubject' => true])</div>
    @endif
</div>
