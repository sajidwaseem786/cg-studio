<div>
    <x-admin.heading title="Projects & production assets" desc="Operational metadata, quota and readiness only; no unauthorized private media access." />
    <x-admin.card title="Project registry">
        <div class="toolbar"><input id="search" type="search" placeholder="Search project / workspace…" wire:model.live.debounce.250ms="search" aria-label="Search"></div>
        <x-admin.table :headers="['ID', 'Project / owner', 'Approved shots', 'Storage', 'Stage', 'Action']" :empty="$rows->isEmpty()">
            @foreach ($rows as $p)
                <tr><td>{{ $p->code() }}</td><td><strong>{{ $p->title }}</strong><small>{{ $p->user?->name }}</small></td><td>{{ $p->approved_count }} / {{ $p->shots_count }}</td><td>{{ number_format($p->storageBytes() / 1073741824, 2) }} GB</td><td><x-admin.tag :s="ucfirst((string) $p->status)" /></td><td><button type="button" wire:click="open('inspect','{{ $p->id }}')"><x-admin.icon n="eye" />Inspect metadata</button></td></tr>
            @endforeach
        </x-admin.table>
        <div class="note">Admin media access must be permission-checked, purpose-bound and audited (to confirm); the Admin Panel shows metadata only. Reference policies and immutable generation snapshots are project-owned.</div>
    </x-admin.card>
    @if ($dialog === 'inspect' && $inspect)
        <x-admin.dialog title="{{ $inspect->code() }} · {{ $inspect->title }}">
            <div class="statline"><span>Owner</span><strong>{{ $inspect->user?->name }}</strong></div>
            <div class="statline"><span>Type / language</span><strong>{{ $inspect->type }} · {{ strtoupper($inspect->primary_language) }}</strong></div>
            <div class="statline"><span>Format</span><strong>{{ $inspect->aspect_ratio }} · {{ $inspect->frame_rate }} fps</strong></div>
            <div class="statline"><span>Shots / assets / characters</span><strong>{{ $inspect->shots_count }} / {{ $inspect->assets_count }} / {{ $inspect->characters_count }}</strong></div>
            <div class="statline"><span>Budget</span><strong>{{ $inspect->target_budget_coins }} coins</strong></div>
            <div class="statline"><span>Visibility</span><strong>{{ $inspect->visibility }}</strong></div>
            <div class="statline"><span>Created / updated</span><strong>{{ $inspect->created_at?->toDateString() }} / {{ $inspect->updated_at?->diffForHumans() }}</strong></div>
        </x-admin.dialog>
    @endif
</div>
