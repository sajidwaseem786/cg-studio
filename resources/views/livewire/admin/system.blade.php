<div>
    <x-admin.heading title="Platform settings" desc="Control proposed defaults and emergency generation availability." />
    <x-admin.card title="Platform policy">
        <div class="formgrid">
            <div><label for="sync">Catalogue sync interval (hours)</label><input id="sync" type="number" wire:model="form.catalogue_sync_hours" @disabled(! $this->canWrite())>@error('form.catalogue_sync_hours')<p class="adm-error">{{ $message }}</p>@enderror</div>
            <div><label for="maxImage">Image upload limit (MB)</label><input id="maxImage" type="number" value="{{ (int) config('cgstudio.max_upload_mb') }}" disabled title="Set on the server"></div>
            <div><label for="worldCap">World cap (coins)</label><input id="worldCap" type="number" wire:model="form.world_cap" @disabled(! $this->canWrite())>@error('form.world_cap')<p class="adm-error">{{ $message }}</p>@enderror</div>
            <div><label for="warning">Budget warning (%)</label><input id="warning" type="number" wire:model="form.budget_warning" @disabled(! $this->canWrite())>@error('form.budget_warning')<p class="adm-error">{{ $message }}</p>@enderror</div>
        </div>
        <label><input type="checkbox" id="kill" wire:model="form.kill_switch" @disabled(! $this->canWrite())> Emergency paid generation stop</label>
        <label><input type="checkbox" id="sharing" wire:model="form.public_sharing" @disabled(! $this->canWrite())> Public preset publishing enabled</label>
        <button type="button" class="primary" wire:click="confirmSave" @disabled(! $this->canWrite())><x-admin.icon n="settings" />Save settings</button>
        <div class="note">The emergency stop is enforced by the server before every quote and submit; jobs already sent to the provider continue and can be stopped in Generation jobs. Locale choices: EN, FR, HT, ES. Backups, SLOs and retention policy are pending.</div>
    </x-admin.card>
    <x-admin.card title="Companion documents"><p>Master Product Specification V1.40 · Filmmaker prototype V1.40 · Admin Panel prototype V1.40 (reference package, read-only).</p></x-admin.card>
    @if ($dialog === 'save')
        <x-admin.dialog title="Confirm platform settings" save="save" save-label="Confirm change">
            <p>Emergency stop: <strong>{{ $form['kill_switch'] ? 'ON — paid generation stops for everyone' : 'off' }}</strong> · Public preset publishing: <strong>{{ $form['public_sharing'] ? 'enabled' : 'closed' }}</strong></p>
            <label>Reason (audit) <textarea wire:model="reason" rows="2" style="width:100%"></textarea></label>
            @error('reason')<p class="adm-error">{{ $message }}</p>@enderror
        </x-admin.dialog>
    @endif
</div>
