<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? 'Projects' }} · CG Studio</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>

<body>
    {{-- Shell of the Studio Master V1.23 prototype: .shell > nav.docnav + main > header.topbar + .content --}}
    <div class="shell">
        <button class="nav-backdrop" type="button" aria-label="Close navigation" data-nav-close hidden></button>
        @include('partials.studio-nav')
        @php
            $stageNav = $GLOBALS['cgStageNav'] ?? [];
            $user = auth()->user();
            $initials = collect(preg_split('/\s+/', trim($user->name)))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('') ?: 'U';
        @endphp
        <main class="app-main">
            <header class="topbar">
                <div class="crumb">
                    <button aria-label="Open menu" class="menu-toggle" id="menu" type="button" aria-controls="primary-navigation" aria-expanded="false" data-nav-toggle>☰</button>
                    <span id="area">{{ request()->routeIs('quick.*') ? 'Quick Creation' : 'Project' }}</span><span class="crumbsep">/</span><b id="current">{{ $title ?? 'Projects' }}</b>
                </div>
                <div class="headtools">
                    <a class="btn" href="{{ route('wiki.index') }}" wire:navigate data-wiki18-open title="Contextual learning guide">? Tips &amp; Learn</a>
                    @if ($user->email === 'demo@cgstudio.test')<span class="demobadge">DEMO</span>@endif
                    <a id="wallet" href="{{ route('wallet.index') }}" wire:navigate class="btn" title="Coin balance — local ledger, no real payments"><b id="balance">{{ number_format(\App\Services\CoinWallet::balance($user)) }}</b><x-coin /></a>
                    <select aria-label="Interface language" id="locale" title="French, Kreyòl and Spanish interfaces are not translated yet">
                        <option>EN</option><option disabled>FR</option><option disabled>HT</option><option disabled>ES</option>
                    </select>
                    <details class="account-menu">
                        <summary id="account" title="Your account">{{ $initials }}</summary>
                        <div class="menu">
                            <b>{{ $user->name }}</b>
                            <small class="muted">{{ $user->email }}</small>
                            <a href="{{ route('storage.index') }}" wire:navigate class="btn">Storage</a>
                            <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit">Logout</button></form>
                        </div>
                    </details>
                </div>
            </header>
            @php $cguxWs = request()->attributes->get('cgux.workspace'); $cguxWs = $cguxWs && \App\Support\Workspaces::enabled($cguxWs) ? $cguxWs : null; @endphp
            <div class="content" id="content">
                {{-- V1.40 UX amendment: page wrapper (prototype .doc-page) holding the preset drawer and the workspace. --}}
                <div class="doc-page cgux-page" @if ($cguxWs) data-ux-workspace="{{ $cguxWs }}" @endif>
                    @if ($cguxWs)
                        <aside class="cgux-drawer" id="cgux-drawer" data-ux-route="{{ \App\Support\Workspaces::ALL[$cguxWs][0] }}" hidden aria-labelledby="cgux-title">
                            <div class="cgux-drawerhead"><div><small>UNIVERSAL PRESET MANAGER</small><h3 id="cgux-title">Apply an existing preset</h3></div><button type="button" class="cgux-close" aria-label="Close preset drawer">✕</button></div>
                            <livewire:presets.drawer :workspace="$cguxWs" :key="'cgux-'.$cguxWs" />
                        </aside>
                    @endif
                    <div class="studio-screen">{{ $slot }}</div>
                    @if (! empty($stageNav['prev']) || ! empty($stageNav['next']))
                        <nav class="stagefooter" aria-label="Stages">
                            @if (! empty($stageNav['prev']))<a class="btn" href="{{ $stageNav['prev'][2] }}" wire:navigate>← Previous stage</a>@else<span></span>@endif
                            @if (! empty($stageNav['next']))<a class="btn" href="{{ $stageNav['next'][2] }}" wire:navigate>Next stage →</a>@endif
                        </nav>
                    @endif
                </div>
            </div>
        </main>
    </div>
    @auth <livewire:presets.picker /> @endauth
    @livewireScripts
</body>

</html>
