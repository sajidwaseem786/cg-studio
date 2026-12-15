<div>
    <x-admin.heading title="Plans & budgets" desc="Configure the four V1.40 plans, purchased coin top-ups, retention and spending safeguards. No live commercial terms activated." />
    <x-admin.card title="Project budget policy">
        <div class="statline"><span>Default project cap</span><strong>{{ $cap }} coins</strong></div>
        <div class="statline"><span>Budget warning</span><strong>{{ $warning }}%</strong></div>
        <div class="statline"><span>World session cap</span><strong>{{ $worldCap }} coins</strong></div>
        <button type="button" class="primary" wire:click="open('budget')" @disabled(! $this->canWrite())><x-admin.icon n="edit" />Edit budget</button>
        <div class="note">Plan defaults reflect approved V1.40 requirements. Payment vendor, refund terms and live commercial configuration still require approval.</div>
    </x-admin.card>
    <x-admin.card title="Subscription configuration · V1.40">
        <p>Starting coins are one-time, non-transferable grants per eligible tier. Renewals do not issue new grants.</p>
        <x-admin.table :headers="['Plan', 'CAD / month', 'Starting coins', 'Storage GB', 'Retention since last access', 'Team seats', 'Per department', 'Shared', 'Action']">
            @foreach ($plans as $i => $p)
                <tr><td>{{ $p['name'] }}</td><td>{{ number_format($p['price'], 2) }}</td><td>{{ $p['coins'] }}</td><td>{{ $p['storage'] }}</td><td>{{ \App\Services\CoinWallet::retentionLabel($p) }}</td><td>{{ $p['team'] }}</td><td>{{ $p['dept'] }}</td><td>{{ $p['shared'] ? 'Yes' : 'No' }}</td><td><button type="button" wire:click="open('plan','{{ $i }}')" @disabled(! $this->canWrite())><x-admin.icon n="edit" />Edit plan</button></td></tr>
            @endforeach
        </x-admin.table>
        <div class="note">Free must stay at $0 and personal-only. Retention starts at last authorized project access. Team seats include the owner. Existing grants and approved transactions are not reissued or changed.</div>
    </x-admin.card>
    <x-admin.card title="Pay-As-You-Go / retention policy">
        <x-admin.table :headers="['Setting', 'Current value']">
            <tr><td>Top-up price</td><td>CA${{ number_format($pack['price'], 2) }}</td></tr>
            <tr><td>Purchased coins per pack</td><td>{{ $pack['coins'] }}</td></tr>
            <tr><td>Grace period</td><td>{{ $policy['grace'] }} days</td></tr>
            <tr><td>Reminder days before expiry</td><td>{{ $policy['reminders'] }}</td></tr>
        </x-admin.table>
        <button type="button" class="primary" wire:click="open('topup')" @disabled(! $this->canWrite())><x-admin.icon n="edit" />Edit top-up &amp; retention policy</button>
        <p>At expiry: read-only, export opportunity, configured grace period before scheduled deletion. No real payment or deletion here.</p>
    </x-admin.card>
    @if ($dialog === 'plan')
        <x-admin.dialog title="Edit plan · {{ $form['name'] ?? '' }}" save="savePlan" save-label="Save plan">
            <div class="formgrid">
                <div><label>CAD / month <input type="number" step="0.01" min="0" wire:model="form.price"></label>@error('form.price')<p class="adm-error">{{ $message }}</p>@enderror</div>
                <div><label>Starting coins <input type="number" min="0" wire:model="form.coins"></label></div>
                <div><label>Storage GB <input type="number" min="1" wire:model="form.storage"></label></div>
                <div><label>Retention (days) <input type="number" min="1" wire:model="form.days"></label></div>
                <div><label>Team seats <input type="number" min="1" wire:model="form.team"></label></div>
                <div><label>Per department <input type="number" min="0" wire:model="form.dept"></label></div>
            </div>
            <label>Reason (audit) <textarea wire:model="reason" rows="2" style="width:100%"></textarea></label>
            @error('reason')<p class="adm-error">{{ $message }}</p>@enderror
        </x-admin.dialog>
    @elseif ($dialog === 'topup')
        <x-admin.dialog title="Top-up & retention policy" save="saveTopup" save-label="Save policy">
            <div class="formgrid">
                <div><label>Top-up price (CAD) <input type="number" step="0.01" wire:model="form.price"></label>@error('form.price')<p class="adm-error">{{ $message }}</p>@enderror</div>
                <div><label>Coins per pack <input type="number" wire:model="form.coins"></label>@error('form.coins')<p class="adm-error">{{ $message }}</p>@enderror</div>
                <div><label>Grace period (days) <input type="number" wire:model="form.grace"></label></div>
                <div><label>Reminder days <input type="text" wire:model="form.reminders" placeholder="30, 7, 1"></label>@error('form.reminders')<p class="adm-error">{{ $message }}</p>@enderror</div>
            </div>
            <label>Reason (audit) <textarea wire:model="reason" rows="2" style="width:100%"></textarea></label>
            @error('reason')<p class="adm-error">{{ $message }}</p>@enderror
        </x-admin.dialog>
    @elseif ($dialog === 'budget')
        <x-admin.dialog title="Budget policy" save="saveBudget" save-label="Save budget">
            <div class="formgrid">
                <div><label>Budget warning (%) <input type="number" wire:model="form.budget_warning"></label>@error('form.budget_warning')<p class="adm-error">{{ $message }}</p>@enderror</div>
                <div><label>World session cap (coins) <input type="number" wire:model="form.world_cap"></label></div>
            </div>
            <label>Reason (audit) <textarea wire:model="reason" rows="2" style="width:100%"></textarea></label>
            @error('reason')<p class="adm-error">{{ $message }}</p>@enderror
        </x-admin.dialog>
    @endif
</div>
