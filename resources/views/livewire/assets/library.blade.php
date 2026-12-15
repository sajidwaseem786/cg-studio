<div>
    <div class="pagehead">
        <div>
            <div class="eyebrow">PROJECT / {{ strtoupper($project->title) }}</div>
            <h1>Production Assets</h1>
            <p class="muted">Build the approved visual and audio world. Every screenplay, reference, frame, audio file and output of this project.</p>
        </div>
        <a href="{{ route('folders.show', $project) }}" wire:navigate class="btn">▤ Folder view</a>
    </div>
    <x-cgux-bar />

    <livewire:assets.uploader :project="$project" />

    <div class="panel toolbar">
        <input type="search" wire:model.live.debounce.300ms="q" placeholder="Search title, generated or original filename, tags, scene, shot…" aria-label="Search assets">
        <select wire:model.live="folder" aria-label="Folder">
            <option value="">All folders</option>
            @foreach ($folderOptions as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
        </select>
        <select wire:model.live="type" aria-label="Type">
            <option value="">All types</option>
            @foreach (config('cgstudio.asset_types') as $key => $t)<option value="{{ $key }}">{{ $t['label'] }}</option>@endforeach
        </select>
        <select wire:model.live="status" aria-label="Status">
            <option value="">All statuses</option>
            @foreach (\App\Models\Asset::STATUSES as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
        </select>
        <select wire:model.live="context" aria-label="Context">
            <option value="">All contexts</option>
            @foreach (\App\Models\Asset::CONTEXTS as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
        </select>
        <select wire:model.live="sort" aria-label="Sort">
            <option value="newest">Recently updated</option>
            <option value="oldest">Oldest first</option>
            <option value="name">Title A–Z</option>
        </select>
        <div class="row">
            <button type="button" wire:click="$set('view','grid')" aria-pressed="{{ $view === 'grid' ? 'true' : 'false' }}" class="{{ $view === 'grid' ? 'filter-button active' : '' }}">▦ Grid</button>
            <button type="button" wire:click="$set('view','list')" aria-pressed="{{ $view === 'list' ? 'true' : 'false' }}" class="{{ $view === 'list' ? 'filter-button active' : '' }}">≡ List</button>
        </div>
    </div>

    <p class="muted small-text">{{ $assets->total() }} {{ \Illuminate\Support\Str::plural('asset', $assets->total()) }}
        @if ($q || $type || $status || $folder || $context) · <button type="button" class="link" wire:click="clearFilters">Clear filters</button>@endif
    </p>

    @if ($assets->isEmpty())
        <div class="empty-state panel"><h2>No assets found</h2><p class="muted">Drop files into the uploader above, or change the filters.</p></div>
    @elseif ($view === 'list')
        <div class="panel table-wrap">
            <table class="table">
                <thead><tr><th></th><th>Title / generated name</th><th>Original filename</th><th>Folder</th><th>Status</th><th>Version</th><th>Size</th><th>Updated</th></tr></thead>
                <tbody>
                    @foreach ($assets as $a)
                        <tr wire:key="row-{{ $a->id }}">
                            <td class="thumb-cell">@include('partials.asset-thumb', ['asset' => $a])</td>
                            <td><a href="{{ route('assets.show', [$project, $a]) }}" wire:navigate><b>{{ $a->title }}</b></a><br><small class="muted">{{ $a->currentVersion?->generatedFilename() }}</small></td>
                            <td class="muted">{{ $a->original_filename }}</td>
                            <td>{{ $a->folder?->name }}</td>
                            <td>@include('partials.status-chip', ['status' => $a->status])</td>
                            <td>v{{ $a->currentVersion?->version }}</td>
                            <td>{{ \App\Support\Format::bytes($a->currentVersion?->size_bytes ?? 0) }}</td>
                            <td class="muted">{{ $a->updated_at->diffForHumans() }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @else
        <div class="asset-grid">
            @foreach ($assets as $a)
                @include('partials.asset-card', ['asset' => $a])
            @endforeach
        </div>
    @endif

    <div style="margin-top:14px">{{ $assets->links() }}</div>
</div>
