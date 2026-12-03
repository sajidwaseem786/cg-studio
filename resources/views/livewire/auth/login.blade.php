<div class="panel" style="width:380px">
    <p class="eyebrow">CG STUDIO</p>
    <h2>Sign in</h2>

    <form wire:submit="login">
        <label class="field">Email
            <input type="email" wire:model="email" autofocus>
            @error('email') <span class="error">{{ $message }}</span> @enderror
        </label>
        <label class="field">Password
            <input type="password" wire:model="password">
            @error('password') <span class="error">{{ $message }}</span> @enderror
        </label>
        <label class="field row"><input type="checkbox" wire:model="remember" style="width:auto;margin:0"> Remember
            me</label>
        <button type="submit" class="primary" wire:loading.attr="disabled">Sign in</button>
    </form>

    <p class="muted" style="margin-top:14px">
        No account? <a href="{{ route('register') }}" wire:navigate class="chip">Register</a>
    </p>
</div>