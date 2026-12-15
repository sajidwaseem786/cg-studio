<div>
    <x-admin.heading title="Collaboration & lock monitor" desc="Read-only operational metadata. Only the project Owner or designated Director may force-release a project lease in the filmmaker workspace." />
    <div class="grid">
        <x-admin.metric label="Active leases" :value="$active" caption="Unexpired section leases" />
        <x-admin.metric label="Lease duration" value="5 min" caption="Proposed" />
        <x-admin.metric label="Heartbeat" value="30 sec" caption="Proposed" />
        <x-admin.metric label="Admin override" value="None" caption="Project role required" />
    </div>
    <x-admin.card title="Editing leases">
        <div class="toolbar"><input id="search" type="search" placeholder="Search project, resource or editor…" wire:model.live.debounce.250ms="search" aria-label="Search"></div>
        <x-admin.table :headers="['Lease', 'Project', 'Resource', 'Editor', 'State', 'Expiry']" :empty="$locks->isEmpty()">
            @foreach ($locks as $l)
                <tr><td>LCK-{{ $l->id }}</td><td>{{ $titles[$l->project_id] ?? '—' }}</td><td>{{ $l->section }}</td><td>{{ $names[$l->user_id] ?? '—' }}</td><td><x-admin.tag :s="$l->until > now() ? 'Active' : 'Expired'" /></td><td>{{ $l->until }}</td></tr>
            @endforeach
        </x-admin.table>
        <div class="note">Normal Done, sign-out and detected browser closure release the owning session. Unexpected disconnects expire via server lease. No admin force-unlock, no bypass.</div>
    </x-admin.card>
    <x-admin.card title="Lock audit history">
        <x-admin.table :headers="['Time', 'Actor', 'Action', 'Resource', 'Reason']" :empty="$events->isEmpty()">
            @foreach ($events as $e)
                <tr><td>{{ $e->created_at }}</td><td>{{ $e->actor }}</td><td>Released ({{ $e->owner }})</td><td>{{ $titles[$e->project_id] ?? '—' }} · {{ $e->section }}</td><td>{{ $e->reason }}</td></tr>
            @endforeach
        </x-admin.table>
    </x-admin.card>
</div>
