<div>
    <section class="card">
        <div class="eyebrow">Administration / V1.40</div>
        <h1>Administrator sign in</h1>
        <p>For CG Studio platform administrators only. Filmmakers sign in to the Studio.</p>
        <form wire:submit="login" novalidate>
            <label for="adm-email">Email</label>
            <input id="adm-email" type="email" wire:model="email" autocomplete="username" required autofocus>
            <label for="adm-password">Password</label>
            <input id="adm-password" type="password" wire:model="password" autocomplete="current-password" required>
            @error('email')<p class="adm-error" role="alert">{{ $message }}</p>@enderror
            @error('password')<p class="adm-error" role="alert">{{ $message }}</p>@enderror
            <div class="actions"><button type="submit" class="primary" wire:loading.attr="disabled">Sign in to Admin Panel</button></div>
        </form>
        <div class="note">Access is limited to accounts with an administrator role and is checked on the server. Email passcode verification for administrators is to confirm (decision 31).</div>
    </section>
    <p class="caption"><a href="{{ route('login') }}">← Studio sign in</a></p>
</div>
