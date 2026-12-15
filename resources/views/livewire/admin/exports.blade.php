<div>
    <x-admin.heading title="DaVinci Resolve exports" desc="Monitor editable timeline packages, missing media and actual import-validation status." />
    <x-admin.card title="Handoff queue">
        <x-admin.table :headers="['Export', 'Project', 'FPS / scope', 'Gaps', 'State', 'Action']" :empty="$exports->isEmpty()">
            @foreach ($exports as $x)
                <tr><td>EXP-{{ $x->id }}</td><td>{{ $x->project?->title ?? '—' }}</td><td>{{ $x->project?->frame_rate ?? '—' }} · {{ $x->scope_label ?? $x->scope }}</td><td>{{ (int) $x->missing_count }}</td><td><x-admin.tag :s="ucfirst((string) $x->status)" /></td><td><button type="button" wire:click="open('inspect','{{ $x->id }}')"><x-admin.icon n="eye" />Inspect manifest</button></td></tr>
            @endforeach
        </x-admin.table>
        <div class="note">FCPXML, media and cue sheets are package content. Actual import validation in supported Resolve versions remains a release gate. No admin export of private footage without permission.</div>
    </x-admin.card>
    @if ($dialog === 'inspect' && $inspect)
        <x-admin.dialog title="EXP-{{ $inspect->id }} manifest">
            <div class="statline"><span>Project</span><strong>{{ $inspect->project?->title }}</strong></div>
            <div class="statline"><span>Scope</span><strong>{{ $inspect->scope_label ?? $inspect->scope }}</strong></div>
            <div class="statline"><span>Clips / missing</span><strong>{{ (int) $inspect->clips_total }} / {{ (int) $inspect->missing_count }}</strong></div>
            <div class="statline"><span>Package size</span><strong>{{ $inspect->file_size ? number_format($inspect->file_size / 1048576, 1).' MB' : '—' }}</strong></div>
            <div class="statline"><span>Finished</span><strong>{{ $inspect->finished_at ?? '—' }}</strong></div>
            @if ($inspect->error)<p>{{ $inspect->error }}</p>@endif
            <div class="note">Media files are not downloadable from the Admin Panel.</div>
        </x-admin.dialog>
    @endif
</div>
