<div>
    <x-admin.heading title="Operations overview" desc="A single control centre for AI generation, production assets, budgets and platform safety." />
    <div class="grid">
        <x-admin.metric label="Generation jobs" :value="$jobCount" caption="All recorded AI jobs" />
        <x-admin.metric label="3D world records" :value="$worldCount" caption="Local rehearsal worlds (no paid realtime)" />
        <x-admin.metric label="Eligible endpoints" :value="$endpoints" caption="Configured and not disabled" />
        <x-admin.metric label="Jobs in progress" :value="$running" caption="Queued, sent or generating" />
    </div>
    <div class="two">
        <x-admin.card title="Generation queue">
            <x-admin.table :headers="['Job', 'Task', 'State']" :empty="$jobs->isEmpty()">
                @foreach ($jobs as $j)<tr><td>JOB-{{ $j->id }}</td><td>{{ $j->purposeLabel() }}</td><td><x-admin.tag :s="$j->statusLabel()" /></td></tr>@endforeach
            </x-admin.table>
            <a class="btn" href="{{ route('admin.jobs') }}" wire:navigate><x-admin.icon n="jobs" />Open generation jobs</a>
        </x-admin.card>
        <x-admin.card title="Operational alerts">
            @if ($kill)<div class="listline"><strong>Emergency stop active</strong><p>Paid generation is stopped for every Studio user.</p></div>@endif
            @if (! $configured)<div class="listline"><strong>Provider disconnected</strong><p>No fal.ai key is configured on the server (or the emergency stop is on). Generation is offline.</p></div>@endif
            @if ($failed)<div class="listline"><strong>{{ $failed }} failed job(s) in 24 h</strong><p>Review failures before any retry. Retries are never automatic.</p></div>@endif
            @if ($disabled)<div class="listline"><strong>{{ $disabled }} model(s) disabled</strong><p>Hidden from the Studio until re-enabled.</p></div>@endif
            @if (! $kill && $configured && ! $failed && ! $disabled)<div class="listline"><strong>No alerts</strong><p>Provider connected; no failures in the last 24 hours.</p></div>@endif
            <a class="btn" href="{{ route('admin.models') }}" wire:navigate><x-admin.icon n="model" />Review model catalogue</a>
        </x-admin.card>
    </div>
    <div class="two">
        <x-admin.card title="World sessions & caps">
            @forelse ($worlds as $w)
                <div class="listline"><div class="row spread"><strong>WLD-{{ $w->id }} · project {{ $w->project_id }}</strong><x-admin.tag s="Local rehearsal" /></div><small class="caption">Block revision {{ $w->block_rev }} · free (no realtime provider)</small></div>
            @empty<p>No world sessions recorded.</p>@endforelse
            <a class="btn" href="{{ route('admin.worlds') }}" wire:navigate><x-admin.icon n="world" />Manage world sessions</a>
        </x-admin.card>
        <x-admin.card title="Production health">
            @forelse ($projects as $p)
                <div class="listline"><div class="row spread"><strong>{{ $p->title }}</strong><span>{{ $p->approved_count }}/{{ $p->shots_count }} approved</span></div><div class="bar"><span style="width:{{ $p->shots_count ? round($p->approved_count / $p->shots_count * 100) : 0 }}%"></span></div></div>
            @empty<p>No projects yet.</p>@endforelse
            <a class="btn" href="{{ route('admin.projects') }}" wire:navigate><x-admin.icon n="folder" />Open projects</a>
        </x-admin.card>
    </div>
</div>
