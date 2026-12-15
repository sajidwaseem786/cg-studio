<div>
    <x-admin.heading title="Security & email passcodes" desc="Action-bound verification policy; no email is sent until a mail provider is approved." />
    <x-admin.card title="Verification policy">
        <div class="formgrid">
            <div><label for="otpRead">Code digits</label><input id="otpRead" type="number" wire:model="form.otp_digits" @disabled(! $this->canWrite())>@error('form.otp_digits')<p class="adm-error">{{ $message }}</p>@enderror</div>
            <div><label for="expiryRead">Expiry (minutes)</label><input id="expiryRead" type="number" wire:model="form.otp_expiry" @disabled(! $this->canWrite())>@error('form.otp_expiry')<p class="adm-error">{{ $message }}</p>@enderror</div>
            <div><label for="attemptsRead">Incorrect attempts</label><input id="attemptsRead" type="number" wire:model="form.otp_attempts" @disabled(! $this->canWrite())>@error('form.otp_attempts')<p class="adm-error">{{ $message }}</p>@enderror</div>
            <div><label for="confirmRead">Administrator re-confirmation (minutes)</label><input id="confirmRead" type="number" wire:model="form.admin_confirm_minutes" @disabled(! $this->canWrite())>@error('form.admin_confirm_minutes')<p class="adm-error">{{ $message }}</p>@enderror</div>
        </div>
        <p>Verified account email · single use · action / preset / version scope · resend invalidates old code · hash server-side · no passcode in audit logs.</p>
        <button type="button" class="primary" wire:click="save" @disabled(! $this->canWrite())><x-admin.icon n="shield" />Save policy</button>
        <div class="note">Enforced now: administrator password re-confirmation, attempt limit on it, suspension sign-out, CSRF, role-based access. Email passcodes, MFA for administrators, signed webhooks and dual approval for sensitive financial changes are to confirm (decision 31).</div>
    </x-admin.card>
</div>
