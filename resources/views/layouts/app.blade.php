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
    <div class="shell">
        <nav class="side">
            <div class="brand"><span class="mark">CG</span> CG STUDIO</div>
            <div class="nav-label">PROJECT WORKSPACE</div>
            <a href="{{ route('projects.index') }}" wire:navigate
                class="{{ request()->routeIs('projects.index') ? 'on' : '' }}">▣ Projects</a>
            <a href="{{ route('projects.create') }}" wire:navigate
                class="{{ request()->routeIs('projects.create') ? 'on' : '' }}">＋ New Project</a>
        </nav>

        <div>
            <header class="top">
                <span class="muted">Project / {{ $title ?? 'Projects' }}</span>
                <div class="row">
                    <span class="coins">◈ 1,250 coins</span>
                    <span class="muted">{{ auth()->user()->name }}</span>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit">Logout</button>
                    </form>
                </div>
            </header>
            <main class="content">
                {{ $slot }}
            </main>
        </div>
    </div>
    @livewireScripts
</body>

</html>