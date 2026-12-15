<div>
    <x-admin.heading title="Recommendation rules" desc="Filter hard requirements first; rank only eligible endpoints. No permanent “best model”." />
    <x-admin.card title="Task defaults">
        <x-admin.table :headers="['Task', 'Suggested model', 'Fallback', 'Priority', 'State', 'Action']" :empty="! $rows">
            @foreach ($rows as $task => $r)
                <tr><td>{{ $r['label'] }}</td><td>{{ $r['model'] }}</td><td>{{ $r['fallback'] }}</td><td>{{ $r['policy'] }}</td><td><x-admin.tag :s="$r['enabled'] ? 'Enabled' : 'Review'" /></td><td><button type="button" wire:click="open('rec', '{{ $task }}')" @disabled(! $r['enabled'])><x-admin.icon n="edit" />Edit</button></td></tr>
            @endforeach
        </x-admin.table>
        <div class="note">Production ranking should use measured approval rate, cost per approved result, latency and language/rights constraints. The filmmaker can always choose another eligible model.</div>
    </x-admin.card>
    @if ($dialog === 'rec')
        <x-admin.dialog title="Default model · {{ $rows[$subject]['label'] ?? $subject }}" :save="$this->canWrite() ? 'saveRecommendation' : null" save-label="Save default">
            <label>Suggested model <select wire:model="model" @disabled(! $this->canWrite())>@foreach ($options as $id => $m)<option value="{{ $id }}">{{ $m['label'] ?? $id }}</option>@endforeach</select></label>
            @error('model')<p class="adm-error">{{ $message }}</p>@enderror
            <label>Reason (audit) <textarea wire:model="reason" rows="2" style="width:100%" @disabled(! $this->canWrite())></textarea></label>
            @error('reason')<p class="adm-error">{{ $message }}</p>@enderror
        </x-admin.dialog>
    @endif
</div>
