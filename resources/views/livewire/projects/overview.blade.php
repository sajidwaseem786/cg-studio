<div>
    <p class="eyebrow">PROJECT / {{ strtoupper($project->title) }}</p>
    <h1>Production Overview</h1>
    <p class="muted">Plan and approve before production</p>

    <div class="panel">
        <p class="eyebrow">PRODUCTION PLANNING</p>
        <h3>Scene Workspace</h3>
        <p class="muted">Edit scenes, dialogue, shot plans and switch between screenplay, cards, storyboard and
            timeline.</p>
        <button type="button" class="primary" disabled>Open Scene Workspace → (next module)</button>
    </div>

    <div class="panel">
        <h4>Readiness checklist · {{ $project->progressPercent() }}%</h4>

        @foreach ($project->stages as $s)
            <div wire:key="stage-{{ $s->stage }}" class="row between"
                style="padding:10px 0;border-bottom:1px solid var(--line)">
                <span>{{ $s->status === 'approved' ? '●' : '○' }} {{ \App\Models\Project::STAGES[$s->stage] }}</span>
                <div class="row">
                    <span class="chip {{ $s->status === 'pending' ? 'pending' : '' }}">
                        {{ $s->status === 'approved' ? 'Approved' : 'Pending' }}
                    </span>

                    @if ($s->status === 'pending')
                        <button type="button" wire:click="setStage('{{ $s->stage }}', 'approved')">Approve (test)</button>
                    @else
                        <button type="button" wire:click="setStage('{{ $s->stage }}', 'pending')">Reset</button>
                    @endif

                    @if (in_array($s->stage, ['script', 'breakdown'], true))
                        <a href="{{ route('screenplay.index', $project) }}" wire:navigate class="btn">Open →</a>
                    @elseif ($s->stage === 'storyboard')
                        <a href="{{ route('storyboards.index', $project) }}" wire:navigate class="btn">Open →</a>
                    @else
                        <button type="button" disabled title="Arrives with a later module">Open →</button>
                    @endif
                </div>
            </div>
        @endforeach
    </div>

    <button type="button" class="primary" disabled>Continue to storyboard</button>
</div>