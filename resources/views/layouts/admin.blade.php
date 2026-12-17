<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? 'Administration' }} · CG Studio Admin</title>
    @vite(['resources/css/admin.css'])
    @livewireStyles
</head>
{{-- Shell of reference/v1.40/CG_Studio_Admin_Panel_v1_40.html: aside.side (brand, grouped nav) + .shell > header.top + main.content. --}}
<body>
@php $me = auth()->user(); $current = request()->route()?->getName(); @endphp
<aside class="side">
    <div class="brand"><div class="logo">CG</div><div><strong>CG Studio</strong><small>ADMINISTRATION · V1.40</small></div></div>
    <nav id="nav" aria-label="Administration">
        @foreach (\App\Support\Admin\Access::GROUPS as $group => $items)
            <div class="navgroup">{{ $group }}</div>
            @foreach ($items as $key => [$label, $icon])
                <a class="navbtn {{ $current === 'admin.'.$key ? 'active' : '' }}" href="{{ route('admin.'.$key) }}" wire:navigate @if ($current === 'admin.'.$key) aria-current="page" @endif><x-admin.icon :n="$icon" />{{ $label }}</a>
            @endforeach
        @endforeach
    </nav>
    <div class="foot">CGFILMS DIGIVISUALS INC.<br>V1.40 · 09 Dec 2026</div>
</aside>
<div class="shell">
    <header class="top">
        <div><small>Administration / </small><strong id="crumb">{{ $title ?? 'Overview' }}</strong></div>
        <div class="row">
            <span class="status">● {{ \App\Support\Admin\Platform::killSwitch() ? 'Paid generation stopped' : (\App\Services\Ai\FalClient::configured() ? 'Live services' : 'Generation offline · no provider key') }}</span>
            <span class="tag" id="role" title="Your administrator role">{{ $me?->admin_role }}</span>
            <a href="{{ route('projects.index') }}">Studio ↗</a>
            <form method="POST" action="{{ route('admin.logout') }}" style="margin:0">@csrf<button type="submit">Sign out</button></form>
        </div>
    </header>
    <main class="content" id="content">
        <div class="note"><strong>V1.40 consolidated Admin Panel</strong> · Live platform records. Changes are audited and take effect in the Studio; no payment is collected and no paid provider call is made from this panel.</div>
        {{ $slot }}
        @isset($page)<div class="foot">V1.40 · Separate administrative backend · Every change is recorded in the audit trail · {{ $me?->admin_role }} {{ \App\Support\Admin\Access::canWrite($me, $page) ? '(write access)' : '(read-only on this page)' }}</div>@endisset
    </main>
</div>
@livewireScripts
</body>
</html>
