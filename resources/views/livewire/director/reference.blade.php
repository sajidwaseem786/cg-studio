<div>
    <div class="pagehead">
        <div>
            <div class="eyebrow">PROJECT / {{ strtoupper($project->title) }}</div>
            <h1>H3 Max Reference Director</h1>
            <p class="muted">Direct a continuous shot in real time from reference images and text directions. You see the maximum duration and coin charge before anything starts; only the generated seconds are charged.</p>
        </div>
        <span class="pagebadge">Balance {{ $balance }}</span>
    </div>
    @unless ($live)
        <p class="note" role="status"><b>Simulation mode.</b> Live sessions open after the owner's authorization and a verified spending limit. Sessions here are simulated: no video is produced and only the local coin ledger is used.</p>
    @endunless
    @if ($error)<p class="error" role="alert">{{ $error }}</p>@endif

    <div class="grid2">
        <div class="panel">
            <h4>Reference images <small class="muted">({{ count($refs) }} / {{ config('v1412.h3.max_references') }})</small></h4>
            <div class="cg142-views">
                @foreach ($refs as $i => $r)
                    <div class="cg142-view" wire:key="ref-{{ $r['asset_id'] }}">
                        @if ($assets->get($r['asset_id'])?->currentVersion)<img src="{{ route('assets.file', $assets->get($r['asset_id'])->currentVersion) }}" alt="{{ $r['name'] }}">@endif
                        <label class="field">Reference name (ref-{{ $i + 1 }})<input type="text" wire:model.blur="refs.{{ $i }}.name" maxlength="64"></label>
                        <label class="field">Fidelity<select wire:model.live="refs.{{ $i }}.fidelity"><option value="high">High</option><option value="medium">Medium</option><option value="low">Low</option></select></label>
                        <x-icon-btn icon="remove" label="Remove reference {{ $r['name'] }}" wire:click="removeRef({{ $i }})">Remove</x-icon-btn>
                    </div>
                @endforeach
            </div>
            <button type="button" @disabled(count($refs) >= config('v1412.h3.max_references') || $session)
                @click="$dispatch('open-quick-load', {target: 'h3refs', type: 'image', multiple: true, tab: 'load'})">⚡ Quick Load references</button>
        </div>
        <div class="panel">
            <h4>Direction</h4>
            <label class="field">Prompt — what happens, who moves, how the camera behaves
                <textarea wire:model.live.debounce.600ms="prompt" rows="5" maxlength="50000" @disabled($session) placeholder="Maria (ref-1) steps back from the busy road, frightened; slow dolly-in."></textarea></label>
            <div class="grid2 tight">
                <label class="field">Aspect ratio<select wire:model.live="aspect" @disabled($session)>@foreach (config('v1412.h3.aspect_ratios') as $a)<option>{{ $a }}</option>@endforeach</select></label>
                <label class="field">Resolution<select wire:model.live="resolution" @disabled($session)>@foreach (config('v1412.h3.resolutions') as $r)<option>{{ $r }}</option>@endforeach</select></label>
            </div>
            <label class="field cg142-slider">Maximum generated seconds <output>{{ $seconds }} s</output>
                <input type="range" min="1" max="{{ config('v1412.h3.max_seconds') }}" wire:model.live="seconds" @disabled($session) aria-valuetext="{{ $seconds }} seconds"></label>
            <small class="muted">At most {{ config('v1412.h3.max_seconds') }} seconds per session. A session is never extended or restarted automatically.</small>
        </div>
    </div>

    <div class="panel">
        @if ($session && $session->isOpen())
            <div wire:poll.2s="heartbeat">
                <h4>Session running</h4>
                <div class="v35-track" style="height:8px;background:#344955;border-radius:99px;overflow:hidden"><i style="display:block;height:100%;background:var(--accent);width:{{ min(100, $session->consumed_seconds / max(1, $session->max_seconds) * 100) }}%"></i></div>
                <p>{{ number_format($session->consumed_seconds, 1) }} s of {{ $session->max_seconds }} s used · reserved {{ \App\Support\Coins::labelCoins($session->reserved_coins) }} · remaining allowance {{ number_format(max(0, $session->max_seconds - $session->consumed_seconds), 1) }} s</p>
                <div class="cg142-preview" aria-live="polite">{{ $live ? 'Live preview' : 'Simulated session — no video preview' }}</div>
                <button type="button" class="primary" wire:click="stop">■ Stop session</button>
            </div>
        @else
            <h4>Quotation</h4>
            @if ($quote)
                <p>Maximum duration <b>{{ $quote['max_seconds'] }} s</b> · maximum charge <span class="quoteamount" style="font-size:22px">{{ $quote['label'] }}</span> · your balance {{ $quote['balance'] }}</p>
                @if ($quote['enough'])
                    <button type="button" class="primary" wire:click="start" wire:confirm="Start a session of up to {{ $quote['max_seconds'] }} seconds for at most {{ $quote['label'] }}? The unused part is returned when it ends.">▶ Confirm and start session</button>
                @else <p class="error">Not enough coins for this session.</p> @endif
            @else
                <button type="button" wire:click="requestQuote">Get quotation</button>
            @endif
        @endif
    </div>

    <div class="panel">
        <h4>Session history</h4>
        @if ($history->isEmpty())<p class="muted small-text">No sessions yet.</p>
        @else
            <table class="cg142-table"><thead><tr><th>Started</th><th>Mode</th><th>Used</th><th>Charged</th><th>Ended because</th></tr></thead><tbody>
                @foreach ($history as $h)
                    <tr><td>{{ $h->created_at->format('Y-m-d H:i') }}</td><td>{{ $h->driver === 'mock' ? 'Simulated' : 'Live' }}</td><td>{{ number_format($h->consumed_seconds, 1) }} / {{ $h->max_seconds }} s</td>
                        <td>{{ $h->charged_coins === null ? 'reserved '.\App\Support\Coins::labelCoins($h->reserved_coins) : \App\Support\Coins::labelCoins($h->charged_coins) }}</td>
                        <td>{{ ['stopped_by_user' => 'Stopped by you', 'limit_reached' => 'Limit reached', 'disconnected' => 'Page disconnected', 'open_failed' => 'Could not start'][$h->end_reason] ?? ($h->isOpen() ? 'Running' : '—') }}</td></tr>
                @endforeach
            </tbody></table>
        @endif
        <p class="muted small-text">Saving the session output as a file appears here once the service provides a downloadable result.</p>
    </div>
    <livewire:media.quick-load :project-id="$project->id" wire:key="ql-h3-{{ $project->id }}" />
</div>
