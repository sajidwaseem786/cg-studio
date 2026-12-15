<div>
    <x-admin.heading title="Coin ledger & reconciliation" desc="Append-only local entries; reservations and adjustments must be reconciled to provider usage.">
        <button type="button" wire:click="export"><x-admin.icon n="download" />Export ledger</button>
    </x-admin.heading>
    <x-admin.card title="Ledger transactions">
        <div class="toolbar"><input id="search" type="search" placeholder="Search ledger / account…" wire:model.live.debounce.250ms="search" aria-label="Search"><button type="button" wire:click="open('credit')" @disabled(! $this->canWrite())><x-admin.icon n="plus" />Credit adjustment</button></div>
        <x-admin.table :headers="['Entry', 'Account', 'Type', 'Delta', 'Reference', 'Source']" :empty="$rows->isEmpty()">
            @foreach ($rows as $l)
                <tr><td>TX-{{ $l->id }}</td><td>{{ $names[$l->user_id] ?? 'user:'.$l->user_id }}</td><td>{{ $l->kind }}</td><td><span class="{{ $l->amount > 0 ? 'accent' : '' }}">{{ $l->amount > 0 ? '+' : '' }}{{ $l->amount }}</span></td><td class="wrap">{{ $l->detail }}</td><td><x-admin.tag :s="$l->source" /></td></tr>
            @endforeach
        </x-admin.table>
        <div class="note">No real payment. Coins are a local ledger. Production: balanced financial postings, verified webhooks, duplicate prevention, approval thresholds and settlement/refund policy (to confirm).</div>
    </x-admin.card>
    @if ($dialog === 'credit')
        <x-admin.dialog title="Credit adjustment" save="credit" save-label="Post adjustment">
            <p>Adjustments are non-transferable coins (never purchased, shareable coins) and are recorded in the ledger and the audit trail.</p>
            <div class="formgrid">
                <div><label>Account email <input type="email" wire:model="account" autocomplete="off"></label>@error('account')<p class="adm-error">{{ $message }}</p>@enderror</div>
                <div><label>Coins (+ credit / − debit) <input type="number" step="1" wire:model="amount"></label>@error('amount')<p class="adm-error">{{ $message }}</p>@enderror</div>
            </div>
            <label>Reason (audit) <textarea wire:model="reason" rows="2" style="width:100%"></textarea></label>
            @error('reason')<p class="adm-error">{{ $message }}</p>@enderror
        </x-admin.dialog>
    @endif
</div>
