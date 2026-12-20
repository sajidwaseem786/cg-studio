<div>
    <x-pagehead title="Production Overview" lead="Plan and approve before production" :project="$project" />

    @php
        $open = [
            'story' => route('story.index', $project),
            'script' => route('screenplay.index', $project),
            'breakdown' => route('screenplay.index', $project),
            'storyboard' => route('storyboards.index', $project),
            'shot_planning' => route('shots.index', $project),
            'assets' => route('characters.index', $project),
        ];
        // Stages that no module approves by itself are approved here.
        $manual = ['script', 'assets']; // the story is approved on the Story & Synopsis page
        $stages = $project->stages->sortBy(fn ($s) => array_search($s->stage, array_keys(\App\Models\Project::STAGES), true));
    @endphp

    {{-- V1.41.2 AM-043: the five main workflow stages, readiness from real production data (shared readiness service). --}}
    @php $wf = \App\Services\Workflow\Readiness::for($project, auth()->user())->all(); @endphp
    <div class="panel">
        <div class="sc-kicker">Guided film production</div>
        <h3>Five main stages</h3>
        <div class="cg142-stages">
            @foreach ($wf as $st)
                <a class="cg142-stagecard cg142-st-{{ $st['status'] }}" href="{{ $st['destination'] }}" wire:navigate>
                    <small>STAGE {{ $st['number'] }}</small><b>{{ $st['name'] }}</b>
                    <span class="cg142-meter" aria-hidden="true"><i style="width: {{ $st['percent'] }}%"></i></span>
                    <small>{{ ['completed' => '✓ Completed', 'not_started' => 'Not started', 'blocked' => count($st['blocking_issues']).' item(s) missing', 'ready' => 'Ready to complete'][$st['status']] }} · {{ $st['percent'] }}%</small>
                </a>
            @endforeach
        </div>
        <p class="muted small-text">Progress counts real production records only. Use “Complete stage &amp; continue” at the bottom of a stage page; menu links never complete a stage.</p>
    </div>

    <div class="panel">
        <div class="sc-kicker">Production planning</div>
        <h3>Scene Workspace</h3>
        <p>Edit scenes, dialogue, shot plans and switch between screenplay, cards, storyboard and timeline.</p>
        <a class="btn primary" href="{{ route('shots.index', $project) }}" wire:navigate>Open Scene Workspace →</a>
    </div>

    <div class="panel">
        <h4>Readiness checklist</h4>
        @foreach ($stages as $s)
            <div class="checkline" wire:key="stage-{{ $s->stage }}">
                <span @class(['statusdot', 'done' => $s->status === 'approved'])></span>
                <span>{{ \App\Models\Project::STAGES[$s->stage] }}</span>
                @if (in_array($s->stage, $manual, true))
                    @if ($s->status === 'pending')
                        <button type="button" class="small" wire:click="setStage('{{ $s->stage }}', 'approved')">Approve</button>
                    @else
                        <button type="button" class="small" wire:click="setStage('{{ $s->stage }}', 'pending')">Reset</button>
                    @endif
                @endif
                <b>{{ $s->status === 'approved' ? 'Approved' : 'Pending' }}</b>
                @if ($open[$s->stage])
                    <a class="btn" href="{{ $open[$s->stage] }}" wire:navigate>Open →</a>
                @else
                    <button type="button" disabled title="The Story & Synopsis page is not built yet">Open →</button>
                @endif
            </div>
        @endforeach
    </div>

    <a class="btn primary" href="{{ route('storyboards.index', $project) }}" wire:navigate>Continue to storyboard</a>
</div>
