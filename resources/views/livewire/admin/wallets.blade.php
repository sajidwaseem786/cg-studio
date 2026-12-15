<div>
    <x-admin.heading title="Team wallet oversight" desc="Monitor coin origin, allocation, consumption and reclamation. Project-side sharing stays in the filmmaker studio." />
    <x-admin.card title="Origin-aware balances">
        <div class="toolbar"><input id="search" type="search" placeholder="Search project, member or origin…" wire:model.live.debounce.250ms="search" aria-label="Search"></div>
        <x-admin.table :headers="['Record', 'Project', 'Member / department', 'Origin', 'Available', 'Used', 'Transfer rule']" :empty="$rows->isEmpty()">
            @foreach ($rows as $a)
                <tr><td>ALC-{{ $a->id }}</td><td>{{ $titles[$a->project_id] ?? '—' }}</td><td>{{ $a->recipient }} <small>{{ $a->kind }}</small></td><td>Purchased allocation</td><td>{{ $a->remaining }}</td><td>{{ $a->used }}</td><td><x-admin.tag s="Reclaim unused eligible amount" /></td></tr>
            @endforeach
        </x-admin.table>
        <div class="note">Starting/bonus/subscription allowances must not be transferred. Only verified purchased coins can be allocated. This administrative view is read-only; no privileged transfer or force unlock is exposed.</div>
    </x-admin.card>
    <x-admin.card title="Allocation requests">
        <x-admin.table :headers="['Request', 'Project', 'Type', 'Coins', 'Reason', 'State']" :empty="$requests->isEmpty()">
            @foreach ($requests as $r)
                <tr><td>REQ-{{ $r->id }}</td><td>{{ $titles[$r->project_id] ?? '—' }}</td><td>{{ ucfirst($r->kind) }}</td><td>{{ $r->amount }}</td><td class="wrap">{{ $r->reason }}</td><td><x-admin.tag :s="$r->status" /></td></tr>
            @endforeach
        </x-admin.table>
    </x-admin.card>
</div>
