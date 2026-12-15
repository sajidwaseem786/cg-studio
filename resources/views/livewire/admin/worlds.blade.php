<div>
    <x-admin.heading title="3D world sessions" desc="Observe realtime usage, prevent budget overruns and stop sessions safely." />
    <div class="grid">
        <x-admin.metric label="Active sessions" value="0" caption="No paid realtime provider connected" />
        <x-admin.metric label="World records" :value="$worlds->count()" caption="Local geometric rehearsal" />
        <x-admin.metric label="Observed usage" value="0 coins" caption="Local rehearsal is free" />
        <x-admin.metric label="Global cap" :value="$cap.' coins'" caption="Per session policy (Platform settings)" />
    </div>
    <x-admin.card title="Session monitor">
        <x-admin.table :headers="['Session / shot', 'Provider', 'State', 'Block revision', 'Usage / cap', 'Updated']" :empty="$worlds->isEmpty()">
            @foreach ($worlds as $w)
                <tr><td><strong>WLD-{{ $w->id }}</strong><small>{{ $titles[$w->project_id] ?? '—' }} · shot {{ $w->shot_id ?? '—' }}</small></td><td>Local rehearsal</td><td><x-admin.tag s="Local · free" /></td><td>{{ $w->block_rev }}</td><td>0 / {{ $cap }}</td><td>{{ $w->updated_at?->diffForHumans() }}</td></tr>
            @endforeach
        </x-admin.table>
        <div class="note">Provider pricing floors and session duration limits differ. Paid realtime world sessions are not connected in this build (to confirm); when they are, stop and reconcile controls apply here. Local geometric rehearsal is free.</div>
    </x-admin.card>
</div>
