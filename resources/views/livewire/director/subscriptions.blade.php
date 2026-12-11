{{-- Storage & Subscription Plans — V1.40 route subscriptions (v27 / v29 markup). Simulated plans only. --}}
<div>
    <x-pagehead title="Storage & Subscription Plans" lead="Monthly storage capacity and project retention benefits." eyebrow="CG STUDIO / V1.40" badge="Simulated plans" />
    <div class="v27" id="v27-subs">
        @if ($notice)<p class="v27hint" role="status">ⓘ {{ $notice }}</p>@endif
        <div class="v27panel">
            <div class="v27row"><span class="v27tag">CURRENT: {{ $plan['name'] }}</span><span class="grow"></span><a class="btn" href="{{ route('wallet.index') }}" wire:navigate>My wallet</a></div>
            <h2>Storage &amp; project retention</h2>
            <p class="v27hint">ⓘ Monthly subscriptions provide storage and retention; starting coins are a one-time, non-transferable allowance per eligible tier in this demo. Renewals do not grant additional coins. Pay-as-you-go purchases are separate.</p>
            <div class="v27grid">
                @foreach ($plans as $i => $x)
                    <div @class(['v27panel', 'v27active' => $i === (int) $u->plan])>
                        <h3>{{ $x['name'] }}</h3>
                        <b class="v27stat">${{ number_format($x['price'], 2) }}</b><small>CAD / month</small>
                        <p><b>{{ number_format($x['coins']) }}<x-coin q="starting" /></b> · non-shareable</p>
                        <p>{{ $x['storage'] }} GB storage<br>{{ \App\Services\CoinWallet::retentionLabel($x) }} from last project access<br>{{ $x['team'] }} team seats · {{ $x['dept'] }} per department<br>128 MB maximum per file<br>{{ $x['shared'] ? 'Shared project storage & collaboration' : 'Personal storage only · no shared projects' }}</p>
                        @if ($i === (int) $u->plan)
                            <span class="v27tag">Current plan</span>
                        @else
                            <button type="button" class="primary" wire:click="selectPlan({{ $i }})" wire:confirm="Simulate a change to the {{ $x['name'] }} plan? No payment is collected.">Simulate plan change</button>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
        <div class="v27panel">
            <h2>Retention &amp; storage policy</h2>
            <p>Current plan: {{ $plan['storage'] }} GB · {{ \App\Services\CoinWallet::retentionLabel($plan) }} from last authorized project access. Rejected and corrected versions consume storage; duplicate references should not duplicate file bytes.</p>
            <p>Reminder schedule: {{ $policy['reminders'] }} days before expiration where applicable. At expiry: read-only, export opportunity, {{ $policy['grace'] }}-day grace period before scheduled deletion.</p>
            <p class="v27hint">ⓘ No actual deletion or subscription renewal occurs in this local prototype. Retention notifications, authoritative inactivity clock, payment verification and cloud quota enforcement require backend implementation.</p>
            <a class="btn" href="{{ route('storage.index') }}" wire:navigate>View storage usage</a>
        </div>
        @if ($p)
            <div id="v29-retention" class="v29">
                <h3>Project inactivity retention</h3>
                <p>{{ $p->title }} · Last authorized project access: {{ $last?->format('n/j/Y, g:i:s A') ?? 'Not recorded' }}</p>
                <p>Estimated expiry: {{ $expiry?->format('n/j/Y') ?? '—' }}. Account login alone does not reset project inactivity.</p>
                <small>Retention reminders, exports and expiry enforcement are not automated yet — no project is ever deleted.</small>
            </div>
        @endif
    </div>
</div>
