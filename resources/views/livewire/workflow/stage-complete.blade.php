<div class="cg142-stage" x-data="{ show: @entangle('open') }">
    <button type="button" class="btn primary" wire:click="complete" wire:loading.attr="disabled"
        title="Checks that stage {{ $r['number'] }} is ready, then records it as complete. Menu links never do this."
        aria-describedby="cg142-stage-{{ $stage }}">✓ Complete stage &amp; continue</button>
    <small id="cg142-stage-{{ $stage }}" class="cg142-stage-meta">
        Stage {{ $r['number'] }} · {{ $r['name'] }} ·
        @if ($r['status'] === 'completed') completed
        @elseif ($r['status'] === 'not_started') not started
        @else {{ $r['percent'] }}% ready @endif
        · <button type="button" class="cg142-linkbtn" @click="show = !show" :aria-expanded="show">checks</button>
    </small>
    <div class="cg142-readiness" x-show="show" x-cloak role="region" aria-label="Stage {{ $r['number'] }} readiness">
        @if ($error)<p class="cg142-bad" role="alert">{{ $error }}</p>@endif
        @if ($r['blocking_issues'] && $open)<p class="cg142-bad" role="alert">This stage is not ready yet. Fix the items marked ✕ first.</p>@endif
        <ul>
            @foreach ($r['checks'] as $c)
                <li class="cg142-{{ $c['status'] }}">
                    <span aria-hidden="true">{{ ['pass' => '✓', 'fail' => '✕', 'warn' => '!', 'na' => '–'][$c['status']] }}</span>
                    {{ $c['label'] }}
                    @if ($c['status'] === 'na')<small>(not needed here)</small>@endif
                    @if ($c['detail'] && $c['status'] !== 'pass')<small>{{ $c['detail'] }}</small>@endif
                    @if ($c['missing_shot_ids'] && $c['status'] !== 'pass')<small>{{ count($c['missing_shot_ids']) }} shot(s)</small>@endif
                    @if ($c['link'] && in_array($c['status'], ['fail', 'warn'], true))<a href="{{ $c['link'] }}" wire:navigate>Go to item →</a>@endif
                </li>
            @endforeach
        </ul>
        <small>Required permission: {{ $r['required_permission'] }}. Progress counts real production records only.</small>
    </div>
</div>
