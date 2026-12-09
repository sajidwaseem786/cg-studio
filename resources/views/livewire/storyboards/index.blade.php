<div>
    <div class="pagehead">
        <div>
            <div class="eyebrow">PROJECT / {{ strtoupper($project->title) }}</div>
            <h1>Storyboard &amp; Animatic</h1>
            <p class="muted">Previsualize the story before creating shots. Approved panels stay visible while start and end frames are made.</p>
        </div>
        <span class="pagebadge">Project workspace</span>
    </div>
    <div class="steps-row" aria-label="Workflow">
        <span>1 · Create sequence from breakdown</span><span>2 · Edit panels &amp; shots</span><span>3 · Add images (upload, sketch or AI)</span><span>4 · Review &amp; approve</span><span>5 · Shot frames (Module 5)</span>
    </div>
    @if ($notice)<p class="note" role="status">{{ $notice }}</p>@endif

    @forelse ($boards as $b)
        @php($approvedCount = $b->panels->where('status', 'approved')->count())
        <a href="{{ route('storyboards.board', [$project, $b]) }}" wire:navigate class="panel board-row" wire:key="sb-{{ $b->id }}">
            <div class="row between wrap">
                <div>
                    <b class="board-name">{{ $b->name }}</b>
                    <small class="muted">{{ count($b->scene_numbers ?? []) }} scenes · {{ $b->panels->count() }} panels · {{ $approvedCount }} approved
                        · ≈ {{ rtrim(rtrim(number_format($b->panels->sum('duration_seconds'), 1), '0'), '.') }} s</small>
                </div>
                <span class="status status-{{ $b->status }}">{{ $b->status === 'approved' ? 'Approved' : 'In progress' }}</span>
            </div>
            <div class="meter"><i style="width: {{ $b->panels->count() ? round($approvedCount / $b->panels->count() * 100) : 0 }}%"></i></div>
            <div class="strip">
                @foreach ($b->panels->take(10) as $p)
                    <span class="strip-cell">@if ($p->asset?->currentVersion)<img src="{{ route('assets.file', $p->asset->currentVersion) }}" alt="" loading="lazy">@else<i>{{ $p->shotCode() }}</i>@endif</span>
                @endforeach
            </div>
        </a>
    @empty
        <div class="empty-state panel"><h2>No storyboards yet</h2><p class="muted">Create the first sequence from your approved screenplay breakdown below.</p></div>
    @endforelse

    <form wire:submit="create" class="panel">
        <h4>New storyboard sequence</h4>
        @if (! $analysis)
            <p class="muted small-text">Storyboards are built from the approved screenplay breakdown.</p>
            <a href="{{ route('screenplay.index', $project) }}" wire:navigate class="btn">≡ Go to Screenplay &amp; Analysis</a>
        @else
            <label class="field">Sequence name<input type="text" wire:model="name" maxlength="120">@error('name')<span class="error">{{ $message }}</span>@enderror</label>
            <p class="field">Scenes in this sequence</p>
            <div class="chips">
                @foreach ($analysis->scenes as $s)
                    <label class="chip-check"><input type="checkbox" wire:model="scenes" value="{{ $s->number }}"> {{ $s->code() }} · {{ \Illuminate\Support\Str::limit($s->heading, 40) }}</label>
                @endforeach
            </div>
            @error('scenes')<span class="error">{{ $message }}</span>@enderror
            <label class="check"><input type="checkbox" wire:model="starter"> Add starter panels for each scene (establishing wide, character coverage, prop insert) <span class="tip" title="A quick first pass you can edit, reorder or delete.">ⓘ</span></label>
            @error('create')<p class="error">{{ $message }}</p>@enderror
            <button type="submit" class="primary">＋ Create storyboard</button>
        @endif
    </form>
</div>
