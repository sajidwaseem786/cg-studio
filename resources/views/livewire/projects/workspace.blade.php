<div>
    <div class="pagehead">
        <div>
            <div class="eyebrow">PROJECT WORKSPACE</div>
            <h1>{{ $project->title }}</h1>
            <p class="muted">{{ \App\Models\Project::TYPES[$project->type] ?? $project->type }} · {{ $project->duration_minutes }} min · {{ $project->aspect_ratio }} · {{ $project->frame_rate }} fps · {{ \App\Models\Project::LANGUAGES[$project->primary_language] ?? '' }}
                · <span class="status status-{{ $project->status === 'active' ? 'approved' : ($project->status === 'archived' ? 'rejected' : 'draft') }}">{{ ucfirst($project->status) }}</span></p>
        </div>
        <div class="row wrap">
            <a href="{{ route('projects.edit', $project) }}" wire:navigate class="btn">✎ Settings</a>
            <a href="{{ route('assets.index', $project) }}" wire:navigate class="btn primary">▧ Asset Library</a>
        </div>
    </div>

    <div class="stats">
        <div><small>Production readiness</small><b>{{ $project->progressPercent() }}%</b><small><a href="{{ route('projects.overview', $project) }}" wire:navigate>{{ $project->nextAction() ?? 'All stages approved' }} →</a></small></div>
        <div><small>Assets</small><b>{{ $statusCounts->sum() }}</b><small>{{ $statusCounts['under_review'] ?? 0 }} under review · {{ $statusCounts['approved'] ?? 0 }} approved</small></div>
        <div><small>Project storage</small><b>{{ \App\Support\Format::bytes($bytes) }}</b><small><a href="{{ route('storage.index') }}" wire:navigate>Storage overview →</a></small></div>
    </div>

    <h3>Project folders</h3>
    <div class="folder-grid">
        @foreach ($folders as $f)
            <a href="{{ route('folders.show', [$project, $f->folder]) }}" wire:navigate class="folder-card panel folder-link" wire:key="wf-{{ $f->folder->id }}">
                <span class="folder-icon" aria-hidden="true">▣</span>
                <b>{{ $f->folder->name }}</b>
                <small class="muted">{{ $f->count }} {{ \Illuminate\Support\Str::plural('asset', $f->count) }} · {{ \App\Support\Format::bytes($f->bytes) }}</small>
                <small class="muted">{{ $f->folder->purpose }}</small>
            </a>
        @endforeach
    </div>

    <div class="grid2" style="margin-top:14px">
        <div class="panel">
            <div class="row between"><h4>Recently updated assets</h4><a class="small-link" href="{{ route('assets.index', $project) }}" wire:navigate>All →</a></div>
            @if ($recentAssets->isEmpty())
                <p class="muted">No assets yet. <a href="{{ route('assets.index', $project) }}" wire:navigate>Upload your first files →</a></p>
            @else
                <div class="asset-grid compact">
                    @foreach ($recentAssets as $a) @include('partials.asset-card', ['asset' => $a]) @endforeach
                </div>
            @endif
        </div>
        <div class="panel">
            <h4>Recent activity</h4>
            @forelse ($activity as $act)
                <p class="activity"><small class="muted">{{ $act->created_at->diffForHumans() }} · {{ $act->user?->name }}</small><br>
                    @if ($act->asset_id)<a href="{{ route('assets.show', [$project, $act->asset_id]) }}" wire:navigate>{{ $act->description }}</a>@else{{ $act->description }}@endif
                </p>
            @empty
                <p class="muted">No activity yet.</p>
            @endforelse
        </div>
    </div>
</div>
