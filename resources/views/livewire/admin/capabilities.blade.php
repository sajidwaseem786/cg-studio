<div>
    <x-admin.heading title="Model capability manager" desc="Native, reference-guided, prompt-guided or unavailable — one exact endpoint at a time." />
    <x-admin.card title="Capability profiles">
        <div class="toolbar"><input id="search" type="search" placeholder="Search model…" wire:model.live.debounce.250ms="search" aria-label="Search"></div>
        <x-admin.table :headers="['Model', 'Native / declared', 'Reference support', 'Schema reviewed', 'Actions']" :empty="$rows->isEmpty()">
            @foreach ($rows as $key => $m)
                <tr wire:key="c-{{ md5($key) }}"><td><strong>{{ $m['cfg']['label'] ?? $m['id'] }}</strong><small>{{ $m['id'] }}</small></td><td>{{ \App\Livewire\Admin\Capabilities::native($m['cfg']) }}</td><td>{{ \App\Livewire\Admin\Capabilities::refs($m['cfg']) }}</td>
                <td><x-admin.tag :s="($over[$key]->schema_reviewed ?? false) ? 'Reviewed' : 'Unverified'" /></td><td><button type="button" wire:click="open('cap', @js($key))"><x-admin.icon n="settings" />Edit capability</button></td></tr>
            @endforeach
        </x-admin.table>
        <div class="note">Pan, tilt and roll default OFF; disabled controls must not be transmitted. Reference-guided output is not geometric certainty.</div>
    </x-admin.card>
    @if ($dialog === 'cap' && $model)
        <x-admin.dialog :title="$model['cfg']['label'] ?? $model['id']" :save="$this->canWrite() ? 'saveCapability' : null" save-label="Save capability">
            <div class="statline"><span>Native / declared</span><strong>{{ \App\Livewire\Admin\Capabilities::native($model['cfg']) }}</strong></div>
            <div class="statline"><span>Reference support</span><strong>{{ \App\Livewire\Admin\Capabilities::refs($model['cfg']) }}</strong></div>
            <label><input type="checkbox" wire:model="schemaReviewed" @disabled(! $this->canWrite())> Endpoint schema reviewed against the provider</label>
            <label>Operator notes <textarea wire:model="notes" rows="3" style="width:100%" @disabled(! $this->canWrite())></textarea></label>
            <label>Reason (audit) <textarea wire:model="reason" rows="2" style="width:100%" @disabled(! $this->canWrite())></textarea></label>
            @error('reason')<p class="adm-error">{{ $message }}</p>@enderror
        </x-admin.dialog>
    @endif
</div>
