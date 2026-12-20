<div>
    <div class="pagehead">
        <div>
            <div class="eyebrow">PROJECT / {{ strtoupper($project->title) }}</div>
            <h1>Assignments &amp; Assets</h1>
            <p class="muted">Identify everything needed for production — characters, their looks and voices.</p>
        </div>
        <span class="pagebadge">Project workspace</span>
    </div>

    <div class="steps-row" aria-label="Workflow">
        <span>1 · Profile</span><span>2 · Reference images</span><span>3 · Looks &amp; wardrobe</span><span>4 · Approve look</span><span>5 · Use in storyboards &amp; shots</span>
    </div>

    @if ($notice)<p class="note" role="status">{{ $notice }}</p>@endif

    <div class="grid2">
        <div class="panel">
            <h4>From the screenplay</h4>
            @if ($analysis)
                <p class="muted small-text">Approved breakdown: {{ $analysis->title ?: $analysis->asset->title }} (v{{ $analysis->version->version }}).
                    {{ $toImport ? $toImport . ' character(s) not imported yet.' : 'All characters imported.' }}</p>
                <button type="button" class="{{ $toImport ? 'primary' : '' }}" wire:click="importFromBreakdown" @disabled(! $toImport)>⇩ Import characters from breakdown</button>
                <p class="muted small-text" style="margin-top:8px">ⓘ Existing images tagged with a character’s name (e.g. in 02 Characters / Maya) are linked automatically.</p>
            @else
                <p class="muted small-text">No approved screenplay breakdown yet.</p>
                <a href="{{ route('screenplay.index', $project) }}" wire:navigate class="btn">≡ Go to Screenplay &amp; Analysis</a>
            @endif
            @error('import')<p class="error">{{ $message }}</p>@enderror
        </div>
        <form class="panel" wire:submit="create">
            <h4>Add a character manually</h4>
            <div class="grid2 tight">
                <label class="field">Name<input type="text" wire:model="newName" maxlength="100" placeholder="e.g. Harbour master">@error('newName')<span class="error">{{ $message }}</span>@enderror</label>
                <label class="field">Role
                    <select wire:model="newRole">@foreach (\App\Models\Character::ROLES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
                </label>
            </div>
            <button type="submit">＋ Create character</button>
        </form>
    </div>

    <div class="filters" role="group" aria-label="Filter characters">
        @foreach (['' => 'All'] + \App\Models\Character::STATUSES as $value => $label)
            <button type="button" wire:click="$set('status', '{{ $value }}')" class="filter-button {{ $status === $value ? 'active' : '' }}" aria-pressed="{{ $status === $value ? 'true' : 'false' }}">{{ $label }}</button>
        @endforeach
    </div>

    @if ($characters->isEmpty())
        <div class="empty-state panel"><h2>No characters yet</h2><p class="muted">Import them from the approved screenplay breakdown, or add one manually.</p></div>
    @else
        <div class="character-grid">
            @foreach ($characters as $c)
                @php($ref = $c->primaryReference())
                <a href="{{ route('characters.show', [$project, $c]) }}" wire:navigate class="character-card" wire:key="ch-{{ $c->id }}">
                    <div class="character-portrait">
                        @if ($ref && $ref->asset->currentVersion)
                            <img src="{{ route('assets.file', $ref->asset->currentVersion) }}" alt="{{ $c->name }}" loading="lazy">
                        @else
                            <span aria-hidden="true">♙</span><small>No reference image</small>
                        @endif
                    </div>
                    <div class="character-card-body">
                        <div class="row between"><b>{{ $c->label() }}</b><span class="status status-{{ $c->status }}">{{ $c->statusLabel() }}</span></div>
                        <small class="muted">{{ \App\Models\Character::ROLES[$c->role] ?? $c->role }}{{ $c->age_range ? ' · ' . $c->age_range : '' }}</small>
                        <small class="muted">{{ $c->references->count() }} {{ \Illuminate\Support\Str::plural('reference', $c->references->count()) }} · {{ $c->looks->count() }} {{ \Illuminate\Support\Str::plural('look', $c->looks->count()) }} · {{ $c->looks->where('status', 'approved')->count() }} approved</small>
                    </div>
                </a>
            @endforeach
        </div>
    @endif
</div>
