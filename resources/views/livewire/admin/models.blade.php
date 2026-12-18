<div>
    <x-admin.heading title="AI model catalogue" desc="One central entry per model: canonical ID, provider routes, lifecycle, inputs, constraints, eligibility, cost and coins. Enable a model only after rights, schema and pricing validation.">
        <button type="button" class="primary" disabled title="Live catalogue sync is to confirm (decision 34)"><x-admin.icon n="refresh" />Catalogue sync (to confirm)</button>
    </x-admin.heading>
    <x-admin.card title="Catalogue registry">
        <div class="toolbar"><input id="search" type="search" placeholder="Search name, canonical ID or endpoint…" wire:model.live.debounce.250ms="search" aria-label="Search">
            <select id="category" wire:model.live="category" aria-label="Category">@foreach (\App\Livewire\Admin\Models::CATEGORIES as $c)<option>{{ $c }}</option>@endforeach</select></div>
        <x-admin.table :headers="['Model / canonical ID', 'Category', 'Routes', 'Lifecycle', 'Execution', 'Cost (USD) / coins', 'Actions']" :empty="$rows->isEmpty()">
            @foreach ($rows as $key => $e)
                @php $st = ($over[$key] ?? 'enabled') === 'disabled' || ! $e->enabled ? 'Disabled' : ($e->usable() ? 'Enabled' : 'Hidden'); @endphp
                <tr wire:key="m-{{ md5($key) }}"><td><strong>{{ $e->label }}</strong><small>{{ $e->canonical_id }}</small></td><td>{{ $catLabel($e) }}@if ($e->is_default)<small>default</small>@endif</td>
                    <td>@foreach ($e->routes() as $i => [$prov, $ep])<small>{{ $i ? 'Secondary' : 'Primary' }}: {{ \App\Models\AiCatalogueModel::PROVIDERS[$prov] ?? $prov }} · {{ $ep }}@if ($prov === 'runware') · {{ $e->verified_at ? 'verified' : 'not verified' }}@endif</small>@endforeach</td>
                    <td>{{ \App\Models\AiCatalogueModel::LIFECYCLES[$e->lifecycle] ?? $e->lifecycle }}</td><td><x-admin.tag :s="$st" /></td>
                    <td>{{ $e->unit_cost !== null ? '$'.rtrim(rtrim(number_format($e->unit_cost, 4), '0'), '.').' / '.($e->cost_unit ?: 'run') : '—' }}<small>{{ $e->coins !== null ? number_format($e->coins).' coins (fixed)' : 'coins converted' }}</small></td>
                    <td><button type="button" wire:click="open('model', @js($key))"><x-admin.icon n="edit" />Inspect / configure</button></td></tr>
            @endforeach
        </x-admin.table>
        <div class="note">Every configured model has an entry. Enabled, active entries appear in the relevant Studio tools automatically; disabled, draft, deprecated or retired entries disappear. A Runware route is used only after its capability check is recorded here. Filmmakers see coins only — provider cost stays in the Admin Panel.</div>
    </x-admin.card>
    @if ($dialog === 'model' && $model)
        <x-admin.dialog :title="$model->label" :save="$this->canWrite() ? 'saveModel' : null" save-label="Save catalogue entry">
            <div class="statline"><span>Canonical ID</span><strong>{{ $model->canonical_id }}</strong></div>
            <div class="statline"><span>Category</span><strong>{{ $catLabel($model) }}</strong></div>
            <fieldset @disabled(! $this->canWrite()) style="border:0;padding:0;margin:0;display:grid;gap:8px">
                <label>Display name <input wire:model="label" maxlength="150"></label>
                <div class="two">
                    <label>Execution <select wire:model="execution"><option value="enabled">Enabled</option><option value="disabled">Disabled</option></select></label>
                    <label>Lifecycle <select wire:model="lifecycle">@foreach (\App\Models\AiCatalogueModel::LIFECYCLES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></label>
                </div>
                <label><input type="checkbox" wire:model="isDefault"> Default model for its category</label>
                <div class="two">
                    <label>Primary provider <select wire:model.live="primaryProvider">@foreach (\App\Models\AiCatalogueModel::PROVIDERS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></label>
                    <label>Primary endpoint / model ID <input wire:model="primaryEndpoint" maxlength="191"></label>
                    <label>Secondary provider <select wire:model.live="secondaryProvider"><option value="">None</option>@foreach (\App\Models\AiCatalogueModel::PROVIDERS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></label>
                    <label>Secondary endpoint / model ID <input wire:model="secondaryEndpoint" maxlength="191" placeholder="{{ $secondaryProvider === 'runware' ? 'e.g. bfl:flux@3-image-klein (AIR ID)' : '' }}"></label>
                </div>
                @error('primaryEndpoint')<p class="adm-error">{{ $message }}</p>@enderror
                @error('secondaryEndpoint')<p class="adm-error">{{ $message }}</p>@enderror
                @if ($primaryProvider === 'runware' || $secondaryProvider === 'runware')
                    <label><input type="checkbox" wire:model="verified"> Runware capability verified against the provider documentation (inputs, durations, frame mapping)</label>
                    <label>Verification note <input wire:model="verifiedNote" maxlength="500" placeholder="Link to the Runware model page or test reference"></label>
                    @error('verifiedNote')<p class="adm-error">{{ $message }}</p>@enderror
                @endif
                <div><span>Supported inputs</span><div class="row wrap">@foreach (\App\Models\AiCatalogueModel::INPUTS as $k => $l)<label><input type="checkbox" value="{{ $k }}" wire:model="inputs"> {{ $l }}</label>@endforeach</div></div>
                <div class="two">
                    <label>Durations (seconds) <input wire:model="durations" placeholder="5, 10"></label>
                    <div><label><input type="checkbox" wire:model="cameraMotion"> Accepts camera motion</label><label><input type="checkbox" wire:model="requiresEndFrame"> Requires end frame</label></div>
                </div>
                @error('durations')<p class="adm-error">{{ $message }}</p>@enderror
                <label>Preview / help text <input wire:model="preview" maxlength="300"></label>
                <div><span>Subscription eligibility (none ticked = every plan)</span><div class="row wrap">@foreach ($plans as $i => $p)<label><input type="checkbox" value="{{ $i }}" wire:model="eligibility"> {{ $p }}</label>@endforeach</div></div>
                <div class="two">
                    @if ($configured)
                        <div class="statline"><span>Provider rate (USD, admin only)</span><strong>{{ \App\Support\Admin\PriceBook::describe($configured['cfg']) }}</strong><small>Rates change in Pricing &amp; coins.</small></div>
                    @else
                        <label>Provider cost (USD, admin only) <input wire:model="unitCost" inputmode="decimal"> <small>per {{ $model->cost_unit ?: 'run' }}</small></label>
                    @endif
                    <label>Fixed coins per unit (empty = converted) <input wire:model="coins" inputmode="numeric"></label>
                </div>
                @error('unitCost')<p class="adm-error">{{ $message }}</p>@enderror
                @error('coins')<p class="adm-error">{{ $message }}</p>@enderror
                <label>Reason (audit) <textarea wire:model="reason" rows="2" style="width:100%"></textarea></label>
                @error('reason')<p class="adm-error">{{ $message }}</p>@enderror
            </fieldset>
        </x-admin.dialog>
    @endif
</div>
