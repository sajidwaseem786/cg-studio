<div>
    <p class="eyebrow">PROJECT</p>
    <div class="pagehead">
        <div>
            <h1>Projects</h1>
            <p class="muted">See films, status, assets, storage and next action</p>
        </div>
        <a href="{{ route('projects.create') }}" wire:navigate class="btn primary">New project</a>
    </div>

    @php($pct = $limit ? min(100, round($used / $limit * 100)) : 0)
    <div class="stats">
        <div><small>Active projects</small><b>{{ $stats['active'] }}</b><small>{{ $stats['total'] }} in total</small></div>
        <div><small>Assets</small><b>{{ number_format($stats['assets']) }}</b><small>{{ $stats['review'] }} awaiting review</small></div>
        <a href="{{ route('storage.index') }}" wire:navigate><small>Storage</small><b>{{ $pct }}%</b>
            <div class="meter {{ $pct >= config('cgstudio.storage_warning_percent') ? 'warn' : '' }}"><i style="width: {{ $pct }}%"></i></div>
            <small>{{ \App\Support\Format::bytes($used) }} of {{ \App\Support\Format::bytes($limit) }}</small></a>
    </div>

    <div class="filters" role="group" aria-label="Filter projects">
        <input type="search" class="search-input" wire:model.live.debounce.300ms="q" placeholder="Search projects…" aria-label="Search projects">
        @foreach (['' => 'All', 'active' => 'Active', 'draft' => 'Draft', 'archived' => 'Archived'] as $value => $label)
            <button type="button" wire:click="$set('status', '{{ $value }}')"
                class="filter-button {{ $status === $value ? 'active' : '' }}"
                aria-pressed="{{ $status === $value ? 'true' : 'false' }}">
                {{ $label }}
            </button>
        @endforeach
    </div>

    <div class="dash-grid">
        <div>
            @if ($projects->isEmpty())
                <div class="empty-state panel">
                    @if ($q || $status)
                        <h2>No matching projects</h2>
                        <p class="muted">Try a different search or filter.</p>
                    @else
                        <h2>No projects yet</h2>
                        <p class="muted">Create your first project to start planning your production.</p>
                        <a href="{{ route('projects.create') }}" wire:navigate class="btn primary">Create your first project</a>
                    @endif
                </div>
            @endif

            <div class="project-grid">
                @foreach ($projects as $p)
                    <a href="{{ route('projects.show', $p) }}" wire:navigate wire:key="project-{{ $p->id }}"
                        class="project-card panel">
                        <div class="project-card-top">
                            <span class="eyebrow">{{ strtoupper($p->status) }} · {{ $p->code() }}</span>
                            <span class="project-progress">{{ $p->progressPercent() }}%</span>
                        </div>
                        <h2>{{ $p->title }}</h2>
                        <p class="project-meta">
                            {{ \App\Models\Project::TYPES[$p->type] ?? $p->type }} <span>·</span>
                            {{ $p->duration_minutes }} min <span>·</span>
                            {{ $p->aspect_ratio }} <span>·</span>
                            {{ $p->frame_rate }} fps
                        </p>
                        <div class="project-card-details">
                            <p>Next action <strong>{{ $p->nextAction() ?? 'All stages approved' }}</strong></p>
                            <p>Assets <strong>{{ $p->assets_count }}</strong></p>
                            <p>Budget target <strong>{{ number_format($p->target_budget_coins) }} coins</strong></p>
                        </div>
                        <span class="project-open">Open workspace <span aria-hidden="true">→</span></span>
                    </a>
                @endforeach
            </div>
        </div>

        <aside class="panel">
            <h4>Recent activity</h4>
            @forelse ($activity as $act)
                <p class="activity"><small class="muted">{{ $act->created_at->diffForHumans() }} · {{ $act->project?->title }}</small><br>{{ $act->description }}</p>
            @empty
                <p class="muted small-text">Activity from all your projects appears here.</p>
            @endforelse
        </aside>
    </div>
</div>
