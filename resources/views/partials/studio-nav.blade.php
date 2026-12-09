@php
    // Sidebar of the Studio Master V1.23 prototype (same groups, order, labels and icons),
    // wired to the screens that exist. Items whose module is not built yet stay visible, marked "Soon".
    $navProject = request()->route('project');
    if ($navProject && ! is_object($navProject)) { $navProject = \App\Models\Project::find($navProject); }
    if ($navProject && auth()->user()?->cannot('view', $navProject)) { $navProject = null; }
    // Like the prototype, the sidebar always has an active project: the last one opened, else the most recent.
    $navProject ??= (session('cg_active_project') ? \App\Models\Project::where('user_id', auth()->id())->find(session('cg_active_project')) : null)
        ?? \App\Models\Project::where('user_id', auth()->id())->latest('updated_at')->first();
    if ($navProject) { session(['cg_active_project' => $navProject->id]); }

    $tab = request()->query('tab');
    $firstShot = $navProject?->shots()->orderBy('position')->first();
    $approved = $navProject ? $navProject->stages()->where('status', 'approved')->pluck('stage')->all() : [];
    $p = $navProject;
    $r = fn ($name, $params = []) => $p ? route($name, array_merge([$p], $params)) : null;
    $shotLink = fn ($t) => $firstShot ? route('shots.show', [$p, $firstShot, 'tab' => $t]) : $r('shots.index');
    $is = fn (...$patterns) => request()->routeIs(...$patterns);
    $shotTabs = ['camera', 'lighting', 'exposure', 'calibration'];

    // [icon, label, url|null (null = not built yet), active, stage key for ✓]
    $groups = [
        'PROJECT WORKSPACE' => [
            ['▣', 'Projects', route('projects.index'), $is('projects.index'), null],
            ['＋', 'New Project', route('projects.create'), $is('projects.create'), null],
            ['◈', 'Spending Watch', route('storage.index'), $is('storage.index'), null],
            ['☷', 'Production Overview', $r('projects.overview'), $is('projects.overview', 'projects.show'), null],
        ],
        'PRE-PRODUCTION' => [
            ['✎', 'Story & Synopsis', $r('story.index'), $is('story.*'), 'story'],
            ['≡', 'Script', $r('screenplay.index'), $is('screenplay.*'), 'script'],
            ['☷', 'Scene Workspace', $r('shots.index'), $is('shots.index') || ($is('shots.show') && ! in_array($tab, array_merge($shotTabs, ['frames']), true)), 'breakdown'],
            ['▦', 'Storyboard & Animatic', $r('storyboards.index'), $is('storyboards.*'), 'storyboard'],
            ['◎', 'Director Vision', $p ? $shotLink('camera') : null, $is('shots.show') && in_array($tab, $shotTabs, true), 'shot_planning'],
            ['◇', '3D World & Action Previz', $r('world.index'), $is('world.*'), null],
            ['✓', 'Assignments & Assets', $r('characters.index'), $is('characters.*'), 'assets'],
        ],
        'PRODUCTION' => [
            ['▧', 'Production Assets', $r('assets.index'), $is('assets.*', 'folders.show'), null],
            ['▧', 'Final Shot Image', $p ? $shotLink('frames') : null, $is('shots.show') && $tab === 'frames', null],
            ['♫', 'Dialogue & Performance', $r('generation.voices'), $is('generation.voices') || ($is('generation.shot') && in_array($tab, ['audio', 'performance'], true)), null],
            ['▷', 'Final Video', $r('generation.index'), $is('generation.index', 'generation.jobs') || ($is('generation.shot') && ! in_array($tab, ['audio', 'performance'], true)), null],
        ],
        'POST-PRODUCTION' => [
            ['⇄', 'Sequence Continuity', $r('shots.bridges'), $is('shots.bridges'), null],
            ['≡', 'Timeline & Visual Guides', $r('post.review'), $is('post.review', 'post.review.*'), null],
            ['⇩', 'Export for DaVinci Resolve', $r('post.export'), $is('post.export'), null],
            ['◐', 'Finishing (optional)', $r('post.index'), $is('post.index', 'post.titles', 'post.proxies'), null],
            ['⇩', 'Delivery (optional)', $r('post.upscale'), $is('post.upscale', 'post.upscale.jobs'), null],
        ],
        'PRESET SETTINGS' => [
            ['▦', 'Preset Settings', route('presets.index'), $is('presets.index'), null],
            ['✦', 'AI Generation Presets', route('presets.ai'), $is('presets.ai'), null],
        ],
    ];
    if (! $p) {
        // Without a project only the workspace group links anywhere; project tools need a project first.
        foreach ($groups as $g => $items) {
            if ($g !== 'PROJECT WORKSPACE') { $groups[$g] = array_map(fn ($i) => [$i[0], $i[1], null, false, null, 'project'], $items); }
        }
        $groups['PROJECT WORKSPACE'][3][2] = null;
        $groups['PRESET SETTINGS'][0] = ['▦', 'Preset Settings', route('presets.index'), $is('presets.index'), null]; // the libraries need no project
        $groups['PRESET SETTINGS'][1] = ['✦', 'AI Generation Presets', route('presets.ai'), $is('presets.ai'), null];
        $groups['PROJECT WORKSPACE'][3][5] = 'project';
    }
    // Stage-to-stage footer ("← Previous stage / Next stage →") follows this order.
    $flat = collect($groups)->flatten(1)->filter(fn ($i) => $i[2])->values();
    $at = $flat->search(fn ($i) => $i[3]);
    $GLOBALS['cgStageNav'] = ($p && $at !== false && $at > 2) ? ['prev' => $flat[$at - 1] ?? null, 'next' => $flat[$at + 1] ?? null, 'area' => collect($groups)->search(fn ($items) => collect($items)->contains(fn ($i) => $i[3]))] : ['area' => collect($groups)->search(fn ($items) => collect($items)->contains(fn ($i) => $i[3]))];
@endphp
<nav aria-label="Studio navigation" class="docnav" id="primary-navigation">
    <div class="brand"><div class="brandmark">CG</div><div>CG STUDIO<small>FILMMAKER WORKSPACE</small></div></div>
    <div class="mainnav">
        <a href="#" class="soon" title="Quick Creation (standalone tools) is not built yet" aria-disabled="true" onclick="return false">✦ &nbsp; Quick Creation</a>
        <a href="{{ route('projects.index') }}" wire:navigate class="area-active">▣ &nbsp; Project</a>
    </div>
    @if ($p)
        <a class="projectctx" href="{{ route('projects.overview', $p) }}" wire:navigate>
            <small>ACTIVE PROJECT</small>
            <b class="ellipsis" title="{{ $p->title }}">{{ $p->title }}</b>
            <span>{{ count($approved) }} {{ \Illuminate\Support\Str::plural('stage', count($approved)) }} reviewed</span>
        </a>
    @endif
    <input aria-label="Find a tool" class="search" id="search" placeholder="Find a tool…" data-nav-search autocomplete="off">
    @foreach ($groups as $label => $items)
        <div class="navgroup" data-scope="project">
            <div class="label">{{ $label }}</div>
            @foreach ($items as [$icon, $text, $url, $active, $stage])
                @if ($url)
                    <a href="{{ $url }}" wire:navigate @class(['active' => $active]) data-nav-item>
                        <span class="navicon">{{ $icon }}</span>{{ $text }}<span class="navcheck">{{ $stage && in_array($stage, $approved, true) ? '✓' : '' }}</span>
                    </a>
                @else
                    <a href="#" class="soon" aria-disabled="true" onclick="return false" data-nav-item
                        title="{{ $p ? 'Not built yet — planned in a later module' : 'Open a project first' }}">
                        <span class="navicon">{{ $icon }}</span>{{ $text }}<span class="navcheck">{{ $stage && in_array($stage, $approved, true) ? '✓' : ($p ? 'SOON' : '') }}</span>
                    </a>
                @endif
            @endforeach
        </div>
    @endforeach
    <div class="navgroup" data-scope="project">
        <div class="label">RESOURCES</div>
        <a href="{{ route('presets.index', ['category' => 'camera', 'control' => 'camera|movement']) }}" wire:navigate data-nav-item @class(['area-active' => request()->routeIs('presets.index') && request('control') === 'camera|movement'])>◎ &nbsp; Camera movements</a>
        <a href="{{ route('storage.index') }}" wire:navigate data-nav-item>◔ &nbsp; Storage</a>
    </div>
    <div class="wiki18-nav">
        <a href="#" class="soon" aria-disabled="true" onclick="return false" data-nav-item title="Not built yet">♙ Team &amp; Collaboration</a>
        <a href="#" class="soon" aria-disabled="true" onclick="return false" data-nav-item title="Not built yet">? &nbsp; CG Studio Mini Wiki</a>
    </div>
    <p class="no-results" hidden data-nav-empty>No tool matches.</p>
    <div class="sidefoot">V1.23 · Live AI through fal.ai · coins &amp; payments arrive with Module 8</div>
</nav>
