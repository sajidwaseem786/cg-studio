@php
    $navProject = request()->route('project');
    if ($navProject && ! is_object($navProject)) { $navProject = \App\Models\Project::find($navProject); }
    if ($navProject && auth()->user()?->cannot('view', $navProject)) { $navProject = null; }
@endphp
@if ($navProject)
    <div class="nav-label clip" title="{{ $navProject->title }}">{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::limit($navProject->title, 26)) }}</div>
    <a href="{{ route('projects.show', $navProject) }}" wire:navigate class="{{ request()->routeIs('projects.show') ? 'on' : '' }}">◈ Workspace</a>
    <a href="{{ route('screenplay.index', $navProject) }}" wire:navigate class="{{ request()->routeIs('screenplay.*') ? 'on' : '' }}">≡ Screenplay &amp; Analysis</a>
    <a href="{{ route('characters.index', $navProject) }}" wire:navigate class="{{ request()->routeIs('characters.*') ? 'on' : '' }}">♙ Characters</a>
    <a href="{{ route('storyboards.index', $navProject) }}" wire:navigate class="{{ request()->routeIs('storyboards.*') ? 'on' : '' }}">▦ Storyboards</a>
    <a href="{{ route('shots.index', $navProject) }}" wire:navigate class="{{ request()->routeIs('shots.*') ? 'on' : '' }}">◎ Scenes &amp; Shots</a>
    <a href="{{ route('generation.index', $navProject) }}" wire:navigate class="{{ request()->routeIs('generation.*') ? 'on' : '' }}">◇ Generation</a>
    <a href="{{ route('post.index', $navProject) }}" wire:navigate class="{{ request()->routeIs('post.*') ? 'on' : '' }}">▶ Review &amp; Post</a>
    <a href="{{ route('folders.show', $navProject) }}" wire:navigate class="{{ request()->routeIs('folders.show') ? 'on' : '' }}">▤ Folders</a>
    <a href="{{ route('assets.index', $navProject) }}" wire:navigate class="{{ request()->routeIs('assets.*') ? 'on' : '' }}">▧ Asset Library</a>
    <a href="{{ route('projects.overview', $navProject) }}" wire:navigate class="{{ request()->routeIs('projects.overview') ? 'on' : '' }}">☷ Production Overview</a>
    <a href="{{ route('projects.edit', $navProject) }}" wire:navigate class="{{ request()->routeIs('projects.edit') ? 'on' : '' }}">✎ Project settings</a>
@endif
