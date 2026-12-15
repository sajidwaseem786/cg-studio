<div>
    <x-admin.heading title="AI model catalogue" desc="Discover all fal.ai endpoints; approve execution only after rights, schema and pricing validation.">
        <button type="button" class="primary" disabled title="Live catalogue sync is to confirm (decision 34)"><x-admin.icon n="refresh" />Catalogue sync (to confirm)</button>
    </x-admin.heading>
    <x-admin.card title="Catalogue registry">
        <div class="toolbar"><input id="search" type="search" placeholder="Search name, task or endpoint…" wire:model.live.debounce.250ms="search" aria-label="Search">
            <select id="category" wire:model.live="category" aria-label="Category">@foreach (\App\Livewire\Admin\Models::CATEGORIES as $c)<option>{{ $c }}</option>@endforeach</select></div>
        <x-admin.table :headers="['Model / endpoint', 'Category', 'Execution', 'Provider rate (USD)', 'Actions']" :empty="$rows->isEmpty()">
            @foreach ($rows as $key => $m)
                @php $st = ($over[$key] ?? 'enabled') === 'disabled' ? 'Disabled' : 'Enabled'; @endphp
                <tr wire:key="m-{{ md5($key) }}"><td><strong>{{ $m['cfg']['label'] ?? $m['id'] }}</strong><small>{{ $m['id'] }}</small></td><td>{{ $m['category'] }}</td><td><x-admin.tag :s="$st" /></td><td>{{ \App\Support\Admin\PriceBook::describe($m['cfg']) }}</td>
                <td><button type="button" wire:click="open('model', @js($key))"><x-admin.icon n="edit" />Inspect / configure</button></td></tr>
            @endforeach
        </x-admin.table>
        <div class="note">The registry lists the endpoints configured on the server. Live catalogue pagination, region checks, schema fetching and license validation are to confirm. Disabling an endpoint hides it from the Studio immediately; prices change only through Pricing &amp; coins.</div>
    </x-admin.card>
    @if ($dialog === 'model' && $model)
        <x-admin.dialog :title="$model['cfg']['label'] ?? $model['id']" :save="$this->canWrite() ? 'saveModel' : null" save-label="Save execution status">
            <div class="statline"><span>Endpoint</span><strong>{{ $model['id'] }}</strong></div>
            <div class="statline"><span>Category</span><strong>{{ $model['category'] }}</strong></div>
            <div class="statline"><span>Configured rate</span><strong>{{ \App\Support\Admin\PriceBook::describe($model['cfg']) }}</strong></div>
            @if (! empty($model['cfg']['help']))<p>{{ $model['cfg']['help'] }}</p>@endif
            <label>Execution <select wire:model="execution" @disabled(! $this->canWrite())><option value="enabled">Enabled</option><option value="disabled">Disabled</option></select></label>
            <label>Reason (audit) <textarea wire:model="reason" rows="2" style="width:100%" @disabled(! $this->canWrite())></textarea></label>
            @error('reason')<p class="adm-error">{{ $message }}</p>@enderror
        </x-admin.dialog>
    @endif
</div>
