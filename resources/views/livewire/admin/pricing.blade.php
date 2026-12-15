<div>
    <x-admin.heading title="Pricing & coins" desc="Versioned pricing, units and conversion policy. No hardcoded rate is commercially approved." />
    <div class="grid">
        <x-admin.metric label="Coin value" :value="'CA$'.number_format($coin, 3)" caption="From the top-up pack" />
        <x-admin.metric label="Coins per USD" :value="$coinsPerUsd" caption="Character Voice Studio quotes (to confirm)" />
        <x-admin.metric label="Markup" value="Not set" caption="Studio charge policy to confirm" />
        <x-admin.metric label="Price revisions" :value="$revisions->count()" caption="Recorded revisions" />
    </div>
    <x-admin.card title="Endpoint rate overrides">
        <div class="toolbar"><input id="search" type="search" placeholder="Search models…" wire:model.live.debounce.250ms="search" aria-label="Search"></div>
        <x-admin.table :headers="['Model', 'Billing unit', 'Rate in effect (USD)', 'Status', 'Action']" :empty="$rows->isEmpty()">
            @foreach ($rows as $key => $m)
                @php $cfg = $live[$m['group']][$m['id']] ?? null; $text = $cfg ? \App\Support\Admin\PriceBook::describe($cfg) : 'Disabled'; $unknown = $cfg && \App\Services\Generation\GenerationService::estimate($cfg, 1) === null; @endphp
                <tr wire:key="p-{{ md5($key) }}"><td><strong>{{ $m['cfg']['label'] ?? $m['id'] }}</strong><small>{{ $m['id'] }}</small></td><td>{{ $m['cfg']['price_unit'] ?? 'request' }}</td><td>{{ $text }}</td><td><x-admin.tag :s="! $cfg ? 'Disabled' : ($unknown ? 'Unknown — blocks generation' : 'Configured')" /></td>
                <td><button type="button" wire:click="open('price', @js($key))" @disabled(! $this->canWrite())><x-admin.icon n="edit" />Create revision</button></td></tr>
            @endforeach
        </x-admin.table>
        <div class="note">Live quote must include provider unit, quantity, resolution multipliers, minimum charge, FX timestamp, markup, expiry and max authorized coins. Unknown price blocks paid generation. A quote shown before a price change must be refreshed and confirmed again.</div>
    </x-admin.card>
    <x-admin.card title="Revision log">
        <x-admin.table :headers="['Endpoint', 'Previous', 'New', 'Effective', 'Reason', 'By']" :empty="$revisions->isEmpty()">
            @foreach ($revisions as $r)
                <tr><td>{{ explode('|', $r->model_key)[1] ?? $r->model_key }}{{ $r->variant ? ' ['.$r->variant.']' : '' }}</td><td>{{ $r->old_price ?? 'Unknown' }}</td><td>{{ $r->new_price ?? 'Unknown' }}</td><td>{{ $r->effective_at }}{{ $r->effective_at->isFuture() ? ' (scheduled)' : '' }}</td><td class="wrap">{{ $r->reason }}</td><td>{{ $r->author?->name }}</td></tr>
            @endforeach
        </x-admin.table>
    </x-admin.card>
    <x-admin.card title="Service pricing policy">
        <p>All services require an administrator-defined price unless explicitly designated Free. Model-specific provider cost plus the configured studio charge is calculated server-side. Filmmakers see only their final quote.</p>
        <div class="note">Unknown prices block generation. Free is an explicit policy, never a fallback. Studio markup, multi-camera quote rates and preset operation rates are to confirm (decision 35).</div>
    </x-admin.card>
    @if ($dialog === 'price' && $model)
        <x-admin.dialog title="Price revision · {{ $model['cfg']['label'] ?? $model['id'] }}" save="saveRevision" save-label="Create revision">
            <div class="statline"><span>Configured rate</span><strong>{{ \App\Support\Admin\PriceBook::describe($model['cfg']) }}</strong></div>
            <div class="formgrid">
                @if ($vs = \App\Support\Admin\PriceBook::variants($model['cfg']))
                    <div><label>Variant <select wire:model="variant"><option value="">All variants</option>@foreach ($vs as $v)<option value="{{ $v }}">{{ $v }}</option>@endforeach</select></label></div>
                @endif
                <div><label>New price (USD per {{ $model['cfg']['price_unit'] ?? 'request' }}) <input type="number" step="0.0001" min="0" wire:model="price" placeholder="Empty = unknown (blocks)"></label>@error('price')<p class="adm-error">{{ $message }}</p>@enderror</div>
                <div><label>Effective from <input type="datetime-local" wire:model="effective"></label>@error('effective')<p class="adm-error">{{ $message }}</p>@enderror</div>
            </div>
            <label>Reason (audit) <textarea wire:model="reason" rows="2" style="width:100%"></textarea></label>
            @error('reason')<p class="adm-error">{{ $message }}</p>@enderror
        </x-admin.dialog>
    @endif
</div>
