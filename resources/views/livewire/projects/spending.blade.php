{{-- Spending Watch — V1.40 route 11. --}}
<div>
    <x-pagehead title="Spending Watch" lead="Manage project spending and work" :project="$project" />
    <aside class="cg25-pageguide" aria-label="How it works"><span class="cg25-i" aria-hidden="true">i</span><div><strong>How it works</strong><p>Estimate a single pass by multiplying asset quantities by example coin prices. Compare this benchmark with actual-spend input to plan for revisions and additional takes.</p></div></aside>
    <div class="panel" style="display:flex;justify-content:space-between;align-items:center;gap:12px;margin:12px 0">
        <div><b>Multi-camera generation estimates</b><p class="muted" style="margin:4px 0 0">Review per-angle and batch coin estimates before confirmation.</p></div>
        @if (Route::has('multicam.index'))<a class="btn" href="{{ route('multicam.index', $project) }}" wire:navigate>Open Multi-Camera Studio →</a>@endif
    </div>
    <div class="toolbar" style="margin:0 0 12px"><a class="btn" href="{{ route('wallet.index') }}" wire:navigate>Team spending &amp; transaction history</a><small class="muted">Review purchased-coin allocations separately from starting allowances.</small></div>
    <div class="v27"><div class="v27grid" style="grid-template-columns:repeat(3,minmax(0,1fr))">
        <div class="v27panel"><small>Single-pass benchmark</small><b class="v27stat">{{ number_format($bench) }}<x-coin /></b><small>Calculated</small></div>
        <div class="v27panel"><small>Actual spending</small><b class="v27stat">{{ number_format($actualN) }}<x-coin /></b><small>Your input · ledger shows {{ number_format($ledger) }}</small></div>
        <div class="v27panel"><small>Variance</small><b class="v27stat">{{ $variance >= 0 ? '+' : '' }}{{ number_format($variance) }}<x-coin /></b><small>actual minus benchmark</small></div>
    </div></div>
    <div class="panel" style="margin-top:12px">
        <h4>Spending Watch · editable illustrative estimates</h4>
        <table class="table" style="width:100%">
            <thead><tr><th style="text-align:left">Asset type</th><th style="text-align:left">Count</th><th style="text-align:left">Coins/unit</th></tr></thead>
            <tbody>
                @foreach ($rows as $k => $r)
                    <tr wire:key="sw-{{ $k }}"><td>{{ $r['label'] }}</td><td><input type="number" min="0" wire:model.live.debounce.400ms="rows.{{ $k }}.count" aria-label="{{ $r['label'] }} count"></td><td><input type="number" min="0" wire:model.live.debounce.400ms="rows.{{ $k }}.unit" aria-label="{{ $r['label'] }} coins per unit"></td></tr>
                @endforeach
            </tbody>
        </table>
        <label class="field">Actual spent (coins)<input type="number" min="0" wire:model.live.debounce.400ms="actual"></label>
        <button type="button" wire:click="useLedger">Use ledger spending</button>
        <div class="progress" style="height:8px;border-radius:6px;background:#22313d;margin:12px 0"><span style="display:block;height:100%;width:{{ $pct }}%;border-radius:6px;background:#e6c170"></span></div>
        <p class="muted">Illustrative coin prices. Review your quote before generating.</p>
    </div>
</div>
