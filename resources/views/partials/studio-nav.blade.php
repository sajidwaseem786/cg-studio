@php
    // Sidebar of the Studio Master V1.40 baseplate (same groups, order, labels and icons),
    // wired to the screens that exist. Items whose module is not built yet stay visible, marked "Soon".
    $navProject = request()->route('project');
    if ($navProject && ! is_object($navProject)) { $navProject = \App\Models\Project::find($navProject); }
    if ($navProject && auth()->user()?->cannot('view', $navProject)) { $navProject = null; }
    // Like the prototype, the sidebar always has an active project: the last one opened, else the most recent.
    if ($navProject && $navProject->kind === 'quick') { $navProject = null; }
    $navProject ??= (session('cg_active_project') ? \App\Models\Project::where('user_id', auth()->id())->where('kind', 'film')->find(session('cg_active_project')) : null)
        ?? \App\Models\Project::where('user_id', auth()->id())->where('kind', 'film')->latest('updated_at')->first();
    if ($navProject) { session(['cg_active_project' => $navProject->id]); }

    $tab = request()->query('tab');
    $firstShot = $navProject?->shots()->orderBy('position')->first();
    $approved = $navProject ? $navProject->stages()->where('status', 'approved')->pluck('stage')->all() : [];
    $p = $navProject;
    $r = fn ($name, $params = []) => $p ? route($name, array_merge([$p], $params)) : null;
    $shotLink = fn ($t) => $firstShot ? route('shots.show', [$p, $firstShot, 'tab' => $t]) : $r('shots.index');
    $is = fn (...$patterns) => request()->routeIs(...$patterns);
    $shotTabs = ['camera', 'lighting', 'exposure', 'calibration'];

    // V1.40 sidebar (CG_Studio_Studio_Master_v1_40.html): same groups, order, labels and icons.
    // A link whose route does not exist yet stays visible, marked "Soon". Items without a project need one first.
    $has = fn ($name) => \Illuminate\Support\Facades\Route::has($name);
    $pr = fn ($name, $params = []) => ($p && $has($name)) ? route($name, array_merge([$p], $params)) : null;
    $gr = fn ($name, $params = []) => $has($name) ? route($name, $params) : null;
    // [icon, label, url|null, active, stage key for ✓, plain (no .navicon span — prototype "icon &nbsp; label" items)]
    $groups = [
        'PROJECT WORKSPACE' => [
            ['▣', 'Projects', route('projects.index'), $is('projects.index'), null],
            ['＋', 'New Project', route('projects.create'), $is('projects.create'), null],
            ['▣', 'Workspace Overview', $pr('projects.show'), $is('projects.show'), null, true],
            ['⚙', 'Project Settings', $pr('projects.edit'), $is('projects.edit'), null, true],
            ['◈', 'Spending Watch', $pr('spending.index'), $is('spending.index'), null],
            ['☷', 'Production Overview', $pr('projects.overview'), $is('projects.overview'), null],
        ],
        'PRE-PRODUCTION' => [
            ['✎', 'Story & Synopsis', $pr('story.index'), $is('story.*'), 'story'],
            ['≡', 'Screenplay & Analysis', $pr('screenplay.index'), $is('screenplay.analysis'), null, true],
            ['♙', 'Characters', $pr('characters.index'), $is('characters.*'), null, true],
            ['◇', 'Environments', $pr('environments.index'), $is('environments.*'), null, true], // V1.41.2 AM-022
            ['▦', 'Storyboard Sequences', $pr('storyboards.index'), $is('storyboards.index'), null, true],
            ['≡', 'Script', $pr('screenplay.index'), $is('screenplay.index'), 'script'],
            ['☷', 'Scene Workspace', $pr('shots.index'), $is('shots.index') || ($is('shots.show') && ! in_array($tab, array_merge($shotTabs, ['frames']), true)), 'breakdown'],
            ['▦', 'Storyboard & Animatic', $pr('storyboards.index'), $is('storyboards.board', 'storyboards.panel', 'storyboards.reference'), 'storyboard'],
            ['◎', 'Director Vision', $p ? $shotLink('camera') : null, $is('shots.show') && in_array($tab, $shotTabs, true), 'shot_planning'],
        ],
        'PRODUCTION' => [
            ['▧', 'Production Assets', $pr('assets.index', ['view' => 'production']), false, null],
            ['▧', 'Final Shot Image', $p ? $shotLink('frames') : null, $is('shots.show') && $tab === 'frames', null],
            ['♫', 'Dialogue & Performance', $pr('generation.voices'), $is('generation.voices', 'dialogue.*') || ($is('generation.shot') && in_array($tab, ['audio', 'performance'], true)), null],
            ...(\App\Services\Voice\VoiceStudio::enabled() ? [['♪', 'Character Voice Studio', $pr('voice.studio'), $is('voice.*'), null]] : []),
            ['✦', 'Generation Overview', $pr('generation.overview'), $is('generation.overview'), null, true],
            ['◎', 'H3 Max Reference Director', $pr('director.reference'), $is('director.reference'), null, true], // V1.41.2 AM-040
            ['▷', 'Final Video', $pr('generation.index'), $is('generation.index', 'generation.jobs') || ($is('generation.shot') && ! in_array($tab, ['audio', 'performance'], true)), null],
        ],
        'POST-PRODUCTION' => [
            ['⇄', 'Sequence Continuity', $pr('shots.bridges'), $is('shots.bridges'), null],
            ['≡', 'Timeline & Visual Guides', $pr('post.review'), $is('post.review', 'post.review.*'), null],
            ['⇩', 'Export for DaVinci Resolve', $pr('post.export'), $is('post.export'), null],
            ['◐', 'Finishing (optional)', $pr('post.index'), $is('post.index', 'post.titles', 'post.proxies'), null],
            ['⇩', 'Delivery (optional)', $pr('post.upscale'), $is('post.upscale', 'post.upscale.jobs'), null],
        ],
        // V1.41.2 AM-043: helper tools grouped in a Production Toolbox (prototype order). They are reached from the
        // menu or in context, are skipped by the previous / next footer, and offer a return to the last stage.
        'PRODUCTION TOOLBOX' => [
            ['▧', 'Asset Library', $pr('assets.index'), $is('assets.*'), null, true],
            ['◫', 'Storage', route('storage.index'), $is('storage.index'), null, true],
            ['▤', 'Project Folders', $pr('folders.show'), $is('folders.show'), null, true],
            ['✓', 'Assignments & Assets', $pr('characters.index'), $is('characters.*'), 'assets'],
            ['◇', '3D World, Blocking & Camera Rehearsal', $pr('world.index'), $is('world.*'), null],
            ['◫', 'Multi-Camera Studio', $pr('multicam.index'), $is('multicam.*'), null],
        ],
        'PRESET SETTINGS' => [
            ['▦', 'Universal Preset Manager', route('presets.index'), $is('presets.index') && request('control') !== 'camera|movement', null, false, true],
            ['✦', 'AI Generation Presets', route('presets.ai'), $is('presets.ai'), null, false, true],
        ],
        'DIRECTOR & COLLABORATION' => [
            ['✎', 'Scene Explanation', $pr('explanation.index'), $is('explanation.*'), null, true],
            ['♙', 'Story Protection & Briefs', $pr('protection.index'), $is('protection.*'), null, true],
            ['◈', 'Team Wallet', route('wallet.index'), $is('wallet.*'), null, true, true],
            ['◫', 'Storage & Subscriptions', route('subscriptions.index'), $is('subscriptions.*'), null, true, true],
        ],
    ];
    // Quick Creation area (prototype data-scope="quick"): standalone tools, no project context.
    $quickArea = $is('quick.*') && \App\Services\Quick\QuickStudio::enabled();
    if ($quickArea) {
        $groups = [
            'CREATE' => [
                ['▧', 'Image Creation', route('quick.image'), $is('quick.image'), null],
                ['▷', 'Video Creation', route('quick.video'), $is('quick.video'), null],
                ['♙', 'Character Creation', route('quick.character'), $is('quick.character'), null],
                ['◇', 'Environment Creation', route('quick.environment'), $is('quick.environment'), null],
                ['◉', 'Voice & Human Performance', route('quick.performance'), $is('quick.performance'), null],
                ['♫', 'Sound & Music', route('quick.sound'), $is('quick.sound'), null],
            ],
            'PRESET SETTINGS' => [
                ['▦', 'Universal Preset Manager', route('presets.index'), false, null],
                ['✦', 'AI Generation Presets', route('presets.ai'), false, null],
            ],
            'RESOURCES' => [
                ['◎', 'Camera movements', route('camera.library'), false, null, true],
                ['▧', 'My creations', route('quick.library'), $is('quick.library'), null, true],
            ],
        ];
    }
    // Only one item is highlighted even when two entries share a screen (e.g. Script / Screenplay & Analysis).
    $seen = false;
    foreach ($groups as $g => $items) {
        foreach ($items as $i => $it) {
            if ($it[3]) { if ($seen) { $groups[$g][$i][3] = false; } $seen = true; }
        }
    }
    // Previous / next footer follows the menu order of the workflow groups only (moving through the menu never
    // completes or approves a stage). V1.41.2 AM-043: Production Toolbox items are skipped; on a toolbox page the
    // footer offers a return to the last workflow page visited in this project.
    $area = collect($groups)->search(fn ($items) => collect($items)->contains(fn ($i) => $i[3]));
    $flat = collect($groups)->except(['PRODUCTION TOOLBOX', 'PRESET SETTINGS', 'DIRECTOR & COLLABORATION'])->flatten(1)->filter(fn ($i) => $i[2])->values();
    $at = $flat->search(fn ($i) => $i[3]);
    if ($quickArea) {
        $GLOBALS['cgStageNav'] = ['area' => 'quick'];
    } elseif ($p && $at !== false && $at > 2) {
        session(['cg142.return.'.$p->id => [$flat[$at][1], request()->fullUrl()]]);
        $GLOBALS['cgStageNav'] = ['prev' => $flat[$at - 1] ?? null, 'next' => $flat[$at + 1] ?? null, 'area' => $area];
    } elseif ($p && $area === 'PRODUCTION TOOLBOX' && ($back = session('cg142.return.'.$p->id))) {
        $GLOBALS['cgStageNav'] = ['return' => $back, 'area' => $area];
    } else {
        $GLOBALS['cgStageNav'] = ['area' => $area];
    }
@endphp
<nav aria-label="Studio navigation" class="docnav" id="primary-navigation">
    <div class="brand"><div class="brandmark">CG</div><div>CG STUDIO<small>FILMMAKER WORKSPACE</small></div></div>
    <div class="mainnav">
        @if (\App\Services\Quick\QuickStudio::enabled())<a href="{{ route('quick.index') }}" wire:navigate @class(['area-active' => $quickArea])>✦ &nbsp; Quick Creation</a>@else<a href="#" class="soon" title="Quick Creation is switched off" aria-disabled="true" onclick="return false">✦ &nbsp; Quick Creation</a>@endif
        <a href="{{ route('projects.index') }}" wire:navigate @class(['area-active' => ! $quickArea])>▣ &nbsp; Project</a>
    </div>
    @if ($p && ! $quickArea)
        <a class="projectctx" href="{{ route('projects.overview', $p) }}" wire:navigate>
            <small>ACTIVE PROJECT</small>
            <b class="ellipsis" title="{{ $p->title }}">{{ $p->title }}</b>
            <span>{{ count($approved) }} {{ \Illuminate\Support\Str::plural('stage', count($approved)) }} reviewed</span>
        </a>
    @endif
    <input aria-label="Find a tool" class="search" id="search" placeholder="Find a tool…" data-nav-search autocomplete="off">
    @foreach ($groups as $label => $items)
        <div class="navgroup" data-scope="{{ $quickArea ? 'quick' : 'project' }}">
            <div class="label">{{ $label }}</div>
            @foreach ($items as $it)
                @php [$icon, $text, $url, $active, $stage] = $it; $plain = $it[5] ?? false; @endphp
                @if ($url)
                    <a href="{{ $url }}" wire:navigate @class(['active' => $active]) data-nav-item>
                        @if ($plain){{ $icon }} &nbsp; {{ $text }}@else<span class="navicon">{{ $icon }}</span>{{ $text }}<span class="navcheck">{{ $stage && in_array($stage, $approved, true) ? '✓' : '' }}</span>@endif
                    </a>
                @else
                    <a href="#" class="soon" aria-disabled="true" onclick="return false" data-nav-item
                        title="{{ $p ? 'Not built yet — planned in a later phase' : 'Open a project first' }}">
                        @if ($plain){{ $icon }} &nbsp; {{ $text }}@else<span class="navicon">{{ $icon }}</span>{{ $text }}<span class="navcheck">{{ $stage && in_array($stage, $approved, true) ? '✓' : ($p ? 'SOON' : '') }}</span>@endif
                    </a>
                @endif
            @endforeach
        </div>
    @endforeach
    <div class="wiki18-nav">
        @php $collabUrl = $pr('collab.index'); $wikiUrl = $gr('wiki.index'); $notesUrl = $gr('notes.index'); @endphp
        @if ($collabUrl)<a href="{{ $collabUrl }}" wire:navigate @class(['active' => $is('collab.*')]) data-nav-item>♙ Team &amp; Collaboration</a>@else<a href="#" class="soon" aria-disabled="true" onclick="return false" data-nav-item title="Not built yet">♙ Team &amp; Collaboration</a>@endif
        @if ($wikiUrl)<a href="{{ $wikiUrl }}" wire:navigate @class(['active' => $is('wiki.*')]) data-nav-item>? &nbsp; CG Studio Mini Wiki</a>@else<a href="#" class="soon" aria-disabled="true" onclick="return false" data-nav-item title="Not built yet">? &nbsp; CG Studio Mini Wiki</a>@endif
    </div>
    <div class="wiki18-nav">
        @if ($notesUrl)<a href="{{ $notesUrl }}" wire:navigate @class(['active' => $is('notes.*')]) data-nav-item>ⓘ &nbsp; Release Notes · V1.40</a>@else<a href="#" class="soon" aria-disabled="true" onclick="return false" data-nav-item title="Not built yet">ⓘ &nbsp; Release Notes · V1.40</a>@endif
    </div>
    <p class="no-results" hidden data-nav-empty>No tool matches.</p>
    <div class="sidefoot">V1.41.2 · Live AI after your confirmation · coins are a local ledger, no payments</div>
</nav>
