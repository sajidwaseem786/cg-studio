<div>
    <x-admin.heading title="Roles & audit" desc="Least-privilege role controls, enforced on the server for every page and action.">
        <button type="button" wire:click="export"><x-admin.icon n="download" />Export audit</button>
    </x-admin.heading>
    <x-admin.card title="Role matrix">
        <x-admin.table :headers="['Role', 'Permitted write areas', 'Holders']">
            @foreach ($matrix as $role => $areas)
                <tr><td>{{ $role }}</td><td class="wrap">{{ $areas }}</td><td>{{ ($holders[$role] ?? collect())->map(fn ($u) => $u->name.($u->suspended_at ? ' (suspended)' : ''))->implode(', ') ?: '—' }}</td></tr>
            @endforeach
        </x-admin.table>
        <div class="note">Every administrator can read operational metadata on every page. Studio users have no access to the Admin Panel. Roles are granted in Users &amp; workspaces by a Super Admin.</div>
    </x-admin.card>
    <x-admin.card title="Audit trail">
        <div class="toolbar"><input id="search" type="search" placeholder="Search actor, action or target…" wire:model.live.debounce.250ms="search" aria-label="Search"></div>
        <x-admin.table :headers="['UTC', 'Actor', 'Action', 'Target', 'Reason']" :empty="$audit->isEmpty()">
            @foreach ($audit as $a)
                <tr><td>{{ $a->created_at?->utc()->format('Y-m-d H:i:s') }}</td><td>{{ $a->user?->name ?? 'System' }}<small>{{ $a->role }}</small></td><td>{{ $a->action }}</td><td>{{ $a->target }}</td><td class="wrap">{{ $a->reason }}</td></tr>
            @endforeach
        </x-admin.table>
        <div class="note">The audit trail is append-only: entries cannot be edited or deleted from the application.</div>
    </x-admin.card>
</div>
