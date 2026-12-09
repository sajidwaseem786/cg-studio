<div>
    @php
        $active = $projects->firstWhere('id', session('cg_active_project')) ?? $projects->first();
    @endphp
    <x-pagehead title="Projects" lead="See films, status, budget and next action" :eyebrow="$active ? 'PROJECT / '.mb_strtoupper($active->title) : 'PROJECT'" />

    @if ($projects->isEmpty())
        <div class="panel">
            @if ($q || $status)
                <h4>No matching projects</h4>
                <p class="muted">Try a different search or filter.</p>
            @else
                <h4>No projects yet</h4>
                <p class="muted">Create your first project to start planning your production.</p>
                <a href="{{ route('projects.create') }}" wire:navigate class="btn primary">Create your first project</a>
            @endif
        </div>
    @else
        <div class="tiles">
            @foreach ($projects as $i => $p)
                <a href="{{ route('projects.overview', $p) }}" wire:navigate wire:key="project-{{ $p->id }}"
                    @class(['tile', 'launch-card', 'project-card', 'selected' => $active?->id === $p->id])
                    aria-current="{{ $active?->id === $p->id ? 'true' : 'false' }}"
                    title="{{ \App\Models\Project::TYPES[$p->type] ?? $p->type }} · {{ $p->duration_minutes }} min · {{ $p->aspect_ratio }} · {{ $p->frame_rate }} fps · {{ ucfirst($p->status) }}">
                    @if ($cover = $p->coverVersion())<img src="{{ route('assets.file', $cover) }}" alt="" loading="lazy">@else @include('partials.scene-art', ['n' => $p->id]) @endif
                    <span>{{ $p->title }} · {{ $p->progressPercent() }}%</span>
                    <small>Open project →</small>
                </a>
            @endforeach
        </div>
    @endif

    <div class="data-rows">
        @if ($active)
            <div><span>{{ $active->title }}</span><strong>{{ ($n = $active->nextAction()) ? 'Next: '.mb_strtolower($n) : 'All stages approved' }}</strong></div>
            <div><span>Budget</span><strong>{{ number_format($active->target_budget_coins) }} coins target · {{ $active->assets_count }} assets</strong></div>
        @endif
        <div>
            <span>Project filter</span>
            <strong class="row" style="justify-content:flex-end;flex-wrap:wrap">
                <input type="search" wire:model.live.debounce.300ms="q" placeholder="Search projects…" aria-label="Search projects" style="width:180px;margin:0">
                @foreach (['' => 'All', 'active' => 'Active', 'draft' => 'Draft', 'archived' => 'Archived'] as $value => $label)
                    @if (! $loop->first)<span aria-hidden="true">·</span>@endif
                    <button type="button" class="link" wire:click="$set('status', '{{ $value }}')" aria-pressed="{{ $status === $value ? 'true' : 'false' }}"
                        style="{{ $status === $value ? 'text-decoration:underline' : 'opacity:.75' }}">{{ $label }}</button>
                @endforeach
            </strong>
        </div>
    </div>
    <a href="{{ route('projects.create') }}" wire:navigate class="btn primary">New project</a>
    <div class="toolbar">
        @if ($active)<a class="btn primary" href="{{ route('projects.overview', $active) }}" wire:navigate>Open active project →</a>@endif
        <a class="btn" href="{{ route('storage.index') }}" wire:navigate>Spending Watch</a>
    </div>
</div>
