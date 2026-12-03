<div>
    <p class="eyebrow">PROJECT</p>
    <div class="row between">
        <div>
            <h1>Projects</h1>
            <p class="muted">See films, status, budget and next action</p>
        </div>
        <a href="{{ route('projects.create') }}" wire:navigate class="btn primary">New project</a>
    </div>

    <div class="row" style="margin:14px 0">
        @foreach (['' => 'All', 'active' => 'Active', 'draft' => 'Draft', 'archived' => 'Archived'] as $value => $label)
            <button type="button" wire:click="$set('status', '{{ $value }}')"
                class="{{ $status === $value ? 'primary' : '' }}">
                {{ $label }}
            </button>
        @endforeach
    </div>

    @if ($projects->isEmpty())
        <p class="muted">No projects yet. Create your first one.</p>
    @endif

    <div class="grid3">
        @foreach ($projects as $p)
            <a href="{{ route('projects.overview', $p) }}" wire:navigate wire:key="project-{{ $p->id }}" class="panel">
                <h3 style="margin-bottom:4px">{{ $p->title }} · {{ $p->progressPercent() }}%</h3>
                <p class="muted">
                    {{ \App\Models\Project::TYPES[$p->type] ?? $p->type }} · {{ $p->duration_minutes }} min ·
                    {{ $p->aspect_ratio }} · {{ $p->frame_rate }} fps
                </p>
                <p class="muted">Next: <span class="chip">{{ $p->nextAction() ?? 'All stages approved' }}</span></p>
                <p class="muted">Budget target: {{ number_format($p->target_budget_coins) }} coins</p>
                <span class="chip">Open project →</span>
            </a>
        @endforeach
    </div>
</div>