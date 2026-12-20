@props(['gen' => null])
{{--
    V1.41 AM-002 shared generation progress. Collapsed by default; expands on click and on error.
    Shows the current activity and elapsed time; a percentage only when the provider reports one.
    State is read from the persisted job, so it survives navigation and reload (other work stays possible).
--}}
@if ($gen)
    @php
        $failed = in_array($gen->status, ['failed', 'cancelled'], true);
        $done = $gen->status === 'completed';
        $stages = \App\Models\AiGeneration::STAGES;
        $reached = collect($gen->stage_log ?? [])->pluck('stage')->all();
        $now = $done ? 'ready' : ($gen->stage ?? 'quote_confirmed');
        $label = $failed ? ($gen->status === 'cancelled' ? 'Cancelled' : 'Failed') : ($stages[$now] ?? 'Working');
        $start = ($gen->submitted_at ?? $gen->created_at)?->timestamp;
        $end = $gen->finished_at?->timestamp;
    @endphp
    <details class="v141-progress {{ $failed ? 'failed' : '' }}" @if ($failed) open @endif wire:key="prog-{{ $gen->id }}-{{ $gen->status }}"
        @if ($gen->isRunning()) wire:poll.5s @endif>
        <summary>
            <span class="v141-mono">{{ $gen->display_id }}</span>
            <b>{{ $label }}</b>
            @if (! $done && ! $failed)
                <span @class(['v141-bar', 'indet' => $gen->progress === null])><i @if ($gen->progress !== null) style="width:{{ $gen->progress }}%" @endif></i></span>
                @if ($gen->progress !== null)<span>{{ $gen->progress }}%</span>@endif
            @endif
            <span class="v141-elapsed" x-data="{ s: {{ (int) $start }}, e: {{ $end ? (int) $end : 'null' }}, t: '' }"
                x-init="const f = () => { const d = Math.max(0, (e ?? Math.floor(Date.now()/1000)) - s); t = Math.floor(d/60) + ':' + String(d%60).padStart(2,'0') }; f(); if (!e) setInterval(f, 1000)"
                x-text="t"></span>
        </summary>
        <ol class="v141-stages" aria-label="Generation stages">
            @foreach ($stages as $key => $text)
                <li @class(['done' => in_array($key, $reached, true) && $key !== $now || ($done && $key === 'ready'), 'now' => $key === $now && ! $done && ! $failed])>{{ $text }}</li>
            @endforeach
        </ol>
        @if ($failed && $gen->error)<p class="note" style="margin:0 12px 12px">{{ \App\Support\ProviderText::neutral($gen->error) }}</p>@endif
        @if (($gen->params['queue_position'] ?? null) !== null && $gen->status === 'submitted')<p class="v141-muted" style="margin:0 14px 10px">Queue position {{ $gen->params['queue_position'] }}</p>@endif
    </details>
@endif
