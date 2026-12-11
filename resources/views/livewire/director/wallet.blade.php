{{-- Project Coins & Team Wallet — V1.40 route team-wallet (v27 markup). Local ledger; no payment is processed. --}}
<div>
    <x-pagehead title="Project Coins & Team Wallet" lead="Separate starting allowances, purchased coins and allocations." eyebrow="CG STUDIO / V1.40" badge="Local ledger" />
    <div class="v27" id="v27-wallet">
        @if ($notice)<p class="v27hint" role="status">ⓘ {{ $notice }}</p>@endif
        <div class="v27grid">
            <div class="v27panel"><small>Personal balance</small><b class="v27stat">{{ number_format($balance) }}<x-coin /></b><small></small></div>
            <div class="v27panel"><small>Starting allowance</small><b class="v27stat">{{ number_format($u->starter_coins) }}<x-coin /></b><small>Non-transferable · used first</small></div>
            <div class="v27panel"><small>Purchased coins</small><b class="v27stat">{{ number_format($u->purchased_coins) }}<x-coin /></b><small>Available to share</small></div>
            <div class="v27panel"><small>Allocated to all projects</small><b class="v27stat">{{ number_format($allocated) }}<x-coin /></b><small>Unspent team funds</small></div>
        </div>

        <div class="v27panel">
            <h2>Pay-As-You-Go / Top-Up</h2>
            <p class="v27hint">ⓘ Only separately purchased coins may be shared. Starting allowances never become transferable. This is a simulated purchase; no payment is processed.</p>
            <div class="v27row">
                <b>{{ number_format($pack['coins']) }}<x-coin /> · CAD ${{ number_format($pack['price'], 2) }}</b>
                <button type="button" class="primary" wire:click="topUp">Simulate top-up</button>
                <a class="btn" href="{{ route('subscriptions.index') }}" wire:navigate>Subscription plans</a>
            </div>
        </div>

        <div class="v27panel">
            <h2>Project allocation · {{ $p?->title ?? 'No project' }}</h2>
            @if (! $p)
                <p class="v27hint">ⓘ Create or open a project to allocate coins.</p>
            @elseif ($paid)
                <form wire:submit="allocate">
                    <div class="v27two">
                        <label>Allocation type<select wire:model="alloc.kind"><option>Team member</option><option>Department</option><option>Assignment</option></select></label>
                        <label>Recipient / department / assignment ID<input wire:model="alloc.recipient" required placeholder="Exact name or assignment reference">@error('alloc.recipient')<span class="error">{{ $message }}</span>@enderror</label>
                        <label>Coins<input wire:model="alloc.amount" type="number" min="1" max="{{ $u->purchased_coins }}" required>@error('alloc.amount')<span class="error">{{ $message }}</span>@enderror</label>
                        <label>Approval threshold per generation (coins)<input wire:model="alloc.threshold" type="number" min="0" required></label>
                    </div>
                    <button class="primary" @disabled($u->purchased_coins <= 0)>Allocate purchased coins</button>
                </form>
            @else
                <p class="v27hint">ⓘ Shared wallets require an active paid collaboration plan.</p>
            @endif
            <p class="v27hint">ⓘ Allocations remain project-owned. They cannot be spent on other projects or transferred to another member. Unused coins may be reclaimed.</p>
            @forelse ($rows as $x)
                <div class="v27list" wire:key="alloc-{{ $x->id }}"><div>
                    <b>{{ $x->recipient }} · {{ $x->kind }}</b>
                    <p>{{ number_format($x->remaining) }}<x-coin /> remaining · {{ number_format($x->used) }}<x-coin /> used · approval above {{ number_format($x->threshold) }}<x-coin /></p>
                    <div class="v27row">
                        <button type="button" wire:click="openAsk('team-spend', {{ $x->id }})">Simulate assigned generation</button>
                        <button type="button" wire:click="openAsk('coin-request', {{ $x->id }})">Request more coins</button>
                        <button type="button" wire:click="reclaim({{ $x->id }})" @disabled(! $x->remaining)>Reclaim unused</button>
                    </div>
                    @if ($ask && in_array($ask[0], ['team-spend', 'coin-request'], true) && $ask[1] === $x->id)
                        <form wire:submit="submitAsk" class="v27two" style="margin-top:8px">
                            <label>{{ $ask[0] === 'team-spend' ? 'Demo generation coin cost' : 'Additional coins requested' }}<input type="number" min="1" wire:model="askAmount" required>@error('askAmount')<span class="error">{{ $message }}</span>@enderror</label>
                            <label>Assignment / model / take / reason (demo audit)<input wire:model="askReason" maxlength="200" required>@error('askReason')<span class="error">{{ $message }}</span>@enderror</label>
                            <div class="v27row"><button class="primary">Confirm</button><button type="button" wire:click="$set('ask', null)">Cancel</button></div>
                        </form>
                    @endif
                </div></div>
            @empty
                <p>No project allocations.</p>
            @endforelse
        </div>

        <div class="v27panel">
            <h2>Coin requests</h2>
            @forelse ($requests as $r)
                <div class="v27list" wire:key="req-{{ $r->id }}"><div>
                    <b>{{ $allocNames[$r->coin_allocation_id] ?? '—' }} · {{ number_format($r->amount) }}<x-coin /></b>
                    <p>{{ $r->reason }} · {{ $r->status }}</p>
                    @if ($r->status === 'Pending')
                        <div class="v27row">
                            <button type="button" wire:click="approveRequest({{ $r->id }})">Approve</button>
                            <button type="button" wire:click="openAsk('coin-adjust', {{ $r->id }})">Adjust amount</button>
                            <button type="button" wire:click="denyRequest({{ $r->id }})">Decline</button>
                        </div>
                        @if ($ask && $ask[0] === 'coin-adjust' && $ask[1] === $r->id)
                            <form wire:submit="submitAsk" class="v27row" style="margin-top:8px">
                                <label>Adjusted amount<input type="number" min="1" wire:model="askAmount" required>@error('askAmount')<span class="error">{{ $message }}</span>@enderror</label>
                                <button class="primary">Approve adjusted</button><button type="button" wire:click="$set('ask', null)">Cancel</button>
                            </form>
                        @endif
                    @endif
                </div></div>
            @empty
                <p>No requests.</p>
            @endforelse
        </div>

        <div class="v27panel">
            <h2>Transaction history / Spending Watch</h2>
            <div class="v27scroll"><table>
                <thead><tr><th>Date</th><th>Transaction</th><th>Source</th><th>Coins</th><th>Project / details</th></tr></thead>
                <tbody>
                    @foreach ($ledger as $l)
                        <tr><td>{{ $l->created_at->format('n/j/Y, g:i:s A') }}</td><td>{{ $l->kind }}</td><td>{{ $l->source }}</td><td>{{ $l->amount > 0 ? '+' : '' }}{{ number_format($l->amount) }}<x-coin /></td><td>{{ $projects[$l->project_id] ?? 'Account' }} · {{ $l->detail }}</td></tr>
                    @endforeach
                </tbody>
            </table></div>
        </div>
    </div>
</div>
