<div>
    <x-admin.heading title="DaVinci Resolve exports" desc="Monitor editable timeline packages, missing media and actual import-validation status." />
    <x-admin.card title="Editing integrations">
        <fieldset @disabled(! $this->canWrite()) style="border:0;padding:0;margin:0;display:grid;gap:8px">
            <label><input type="checkbox" wire:model="resolve"> DaVinci Resolve packages (FCPXML / EDL when validated, media, subtitles, markers, metadata)</label>
            <label><input type="checkbox" wire:model="invideo"> InVideo AI packages (media, script, subtitles, brief with branding, Director Vision, aspect, duration and objectives)</label>
            <label>Default InVideo editing objectives <textarea wire:model="objectives" rows="2" maxlength="2000" style="width:100%"></textarea></label>
            <label>Reason (audit) <textarea wire:model="reason" rows="2" style="width:100%"></textarea></label>
            @error('reason')<p class="adm-error">{{ $message }}</p>@enderror
            @if ($this->canWrite())<div><button type="button" class="primary" wire:click="saveIntegrations">Save integrations</button></div>@endif
        </fieldset>
        <div class="note">Neither DaVinci Resolve nor InVideo AI offers a direct API connection for this use: InVideo has no API keys (sign-in through its own MCP or CLI only) and Resolve has no cloud API. CG Studio builds packages; filmmakers import them and reimport edits as new Pending versions. Standard export is free.</div>
    </x-admin.card>
    <x-admin.card title="Handoff queue">
        <x-admin.table :headers="['Export', 'For', 'Project', 'FPS / scope', 'Gaps', 'State', 'Action']" :empty="$exports->isEmpty()">
            @foreach ($exports as $x)
                <tr><td>EXP-{{ $x->id }}</td><td>{{ ($x->target ?? 'resolve') === 'invideo' ? 'InVideo AI' : 'Resolve' }}</td><td>{{ $x->project?->title ?? '—' }}</td><td>{{ $x->project?->frame_rate ?? '—' }} · {{ $x->scope_label ?? $x->scope }}</td><td>{{ (int) $x->missing_count }}</td><td><x-admin.tag :s="ucfirst((string) $x->status)" /></td><td><button type="button" wire:click="open('inspect','{{ $x->id }}')"><x-admin.icon n="eye" />Inspect manifest</button></td></tr>
            @endforeach
        </x-admin.table>
        <div class="note">FCPXML, media and cue sheets are package content. Actual import validation in supported Resolve versions remains a release gate. No admin export of private footage without permission.</div>
    </x-admin.card>
    @if ($dialog === 'inspect' && $inspect)
        <x-admin.dialog title="EXP-{{ $inspect->id }} manifest">
            <div class="statline"><span>Project</span><strong>{{ $inspect->project?->title }}</strong></div>
            <div class="statline"><span>Scope</span><strong>{{ $inspect->scope_label ?? $inspect->scope }}</strong></div>
            <div class="statline"><span>Clips / missing</span><strong>{{ (int) $inspect->clips_total }} / {{ (int) $inspect->missing_count }}</strong></div>
            <div class="statline"><span>Target</span><strong>{{ ($inspect->target ?? 'resolve') === 'invideo' ? 'InVideo AI' : 'DaVinci Resolve' }}</strong></div>
            @if (! empty($inspect->report['validated']))<div class="statline"><span>Validated timelines</span><strong>@foreach ($inspect->report['validated'] as $fmt => $ok){{ strtoupper($fmt) }} {{ $ok ? '✓' : '✗ left out' }} @endforeach</strong></div>@endif
            <div class="statline"><span>Package size</span><strong>{{ $inspect->file_size ? number_format($inspect->file_size / 1048576, 1).' MB' : '—' }}</strong></div>
            <div class="statline"><span>Finished</span><strong>{{ $inspect->finished_at ?? '—' }}</strong></div>
            @if ($inspect->error)<p>{{ $inspect->error }}</p>@endif
            <div class="note">Media files are not downloadable from the Admin Panel.</div>
        </x-admin.dialog>
    @endif
</div>
