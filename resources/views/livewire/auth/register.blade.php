<div class="panel" style="width:380px">
    <p class="eyebrow">CG STUDIO</p>
    <h2>Create account</h2>

    <form wire:submit="register">
        <label class="field">Name
            <input type="text" wire:model="name" autofocus>
            @error('name') <span class="error">{{ $message }}</span> @enderror
        </label>
        <label class="field">Email
            <input type="email" wire:model="email">
            @error('email') <span class="error">{{ $message }}</span> @enderror
        </label>
        <label class="field">Password
            <input type="password" wire:model="password">
            @error('password') <span class="error">{{ $message }}</span> @enderror
        </label>
        <label class="field">Confirm password
            <input type="password" wire:model="password_confirmation">
        </label>
        <button type="submit" class="primary" wire:loading.attr="disabled">Register</button>
    </form>

    <p class="muted" style="margin-top:14px">
        Already registered? <a href="{{ route('login') }}" wire:navigate class="chip">Sign in</a>
    </p>
</div>