<div>
    <x-admin.heading title="Users & workspaces" desc="Account status and workspace metadata. Project content stays private to its team." />
    <x-admin.card title="Accounts">
        <div class="toolbar"><input id="search" type="search" placeholder="Search account…" wire:model.live.debounce.250ms="search" aria-label="Search"></div>
        <x-admin.table :headers="['ID', 'User', 'Workspace', 'Available coins', 'State', 'Admin role', 'Action']" :empty="$rows->isEmpty()">
            @foreach ($rows as $u)
                <tr wire:key="u-{{ $u->id }}"><td>U{{ $u->id }}</td><td><strong>{{ $u->name }}</strong><small>{{ $u->email }}</small></td><td>{{ $u->projects_count }} project(s) · {{ \App\Services\CoinWallet::plan($u)['name'] }}</td><td>{{ \App\Services\CoinWallet::balance($u) }}</td><td><x-admin.tag :s="$u->suspended_at ? 'Suspended' : 'Active'" /></td><td>{{ $u->admin_role ?? '—' }}</td>
                <td><button type="button" wire:click="open('user','{{ $u->id }}')"><x-admin.icon n="users" />Inspect / status</button></td></tr>
            @endforeach
        </x-admin.table>
        <div class="note">Suspension signs the account out and blocks sign-in; projects and media are kept. Only a Super Admin grants administrator roles. At least one active Super Admin always remains.</div>
    </x-admin.card>
    @if ($dialog === 'user' && $edit)
        <x-admin.dialog title="U{{ $edit->id }} · {{ $edit->name }}" :save="$this->canWrite() ? 'saveUser' : null" save-label="Save account">
            <div class="statline"><span>Joined</span><strong>{{ $edit->created_at?->toDateString() }}</strong></div>
            <div class="statline"><span>Plan</span><strong>{{ \App\Services\CoinWallet::plan($edit)['name'] }}</strong></div>
            <div class="formgrid">
                <div><label>Account state <select wire:model="state" @disabled(! $this->canWrite())><option value="active">Active</option><option value="suspended">Suspended</option></select></label></div>
                <div><label>Administrator role <select wire:model="role" @disabled(! $this->isSuper())><option value="">None (Studio user)</option>@foreach (\App\Support\Admin\Access::ROLES as $r)<option>{{ $r }}</option>@endforeach</select></label></div>
            </div>
            <label>Reason (audit) <textarea wire:model="reason" rows="2" style="width:100%" @disabled(! $this->canWrite())></textarea></label>
            @error('reason')<p class="adm-error">{{ $message }}</p>@enderror
        </x-admin.dialog>
    @endif
</div>
