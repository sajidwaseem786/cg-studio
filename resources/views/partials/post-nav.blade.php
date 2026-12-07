<nav class="tabs gen-nav" aria-label="Post-production">
    <a href="{{ route('post.index', $project) }}" wire:navigate @class(['btn', 'tab', 'on' => request()->routeIs('post.index')])>Overview</a>
    <a href="{{ route('post.review', $project) }}" wire:navigate @class(['btn', 'tab', 'on' => request()->routeIs('post.review*')])>Review</a>
    <a href="{{ route('post.upscale', $project) }}" wire:navigate @class(['btn', 'tab', 'on' => request()->routeIs('post.upscale')])>Upscale</a>
    <a href="{{ route('post.upscale.jobs', $project) }}" wire:navigate @class(['btn', 'tab', 'on' => request()->routeIs('post.upscale.jobs')])>Upscaling jobs</a>
    <a href="{{ route('post.proxies', $project) }}" wire:navigate @class(['btn', 'tab', 'on' => request()->routeIs('post.proxies')])>Proxies (Method A)</a>
    <a href="{{ route('post.titles', $project) }}" wire:navigate @class(['btn', 'tab', 'on' => request()->routeIs('post.titles')])>Title animation</a>
    <a href="{{ route('post.export', $project) }}" wire:navigate @class(['btn', 'tab', 'on' => request()->routeIs('post.export')])>DaVinci Resolve</a>
</nav>
