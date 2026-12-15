<div>
    <x-admin.heading title="Confirm administrator access" desc="Re-enter your password to open the Admin Panel. Confirmation lasts {{ (int) \App\Support\Admin\Platform::get('admin_confirm_minutes') }} minutes." />
    <x-admin.card title="Administrator verification" style="max-width:460px">
        <form wire:submit="confirm">
            <label>Password <input type="password" wire:model="password" autocomplete="current-password" required autofocus></label>
            @error('password')<p class="adm-error">{{ $message }}</p>@enderror
            <button type="submit" class="primary">Confirm</button>
        </form>
        <div class="note">Email passcode verification for administrators is proposed in V1.40 and requires a mail provider (to confirm). Signed in as {{ auth()->user()->name }} · {{ auth()->user()->admin_role }}.</div>
    </x-admin.card>
</div>
