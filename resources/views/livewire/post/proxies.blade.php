<div>
    <div class="pagehead">
        <div>
            <div class="eyebrow">PROJECT / {{ strtoupper($project->title) }}</div>
            <h1>Proxy replacement · Method A</h1>
            <p class="muted">The approved take of each clip is its <b>proxy</b>. When an upscaled <b>master</b> made from that same take exists, it replaces the proxy one-for-one: same clip name, same length and position in the timeline. The DaVinci Resolve export uses masters automatically, and Resolve can relink proxies to masters by name.</p>
        </div>
        <span class="pagebadge">Project workspace</span>
    </div>
    <x-cgux-bar />
    @include('partials.post-nav')
    <p class="note small-text"><span class="limited">⚠ To confirm</span> The handover asks for “Method A only, as previously selected” but does not describe Method A. This screen follows the working assumption above (1:1 same-name replacement, no re-edit). Please confirm or describe Method A, and this screen will be changed to match. No other method is offered.</p>

    <div class="stat-row">
        <div class="panel stat"><b>{{ $counts['replaced'] ?? 0 }}</b><small>replaced by a master</small></div>
        <div class="panel stat"><b>{{ $counts['proxy'] ?? 0 }}</b><small>proxy only (not upscaled yet)</small></div>
        <div class="panel stat"><b>{{ $counts['outdated'] ?? 0 }}</b><small>master from an older take</small></div>
        <div class="panel stat"><b>{{ $counts['no_take'] ?? 0 }}</b><small>no approved take</small></div>
    </div>

    <div class="panel table-wrap">
        <div class="table-scroll">
            <table class="table">
                <thead><tr><th>Clip</th><th>Clip name (proxy = master)</th><th>Proxy · approved take</th><th>Master · upscaled</th><th>Used in export</th></tr></thead>
                <tbody>
                    @foreach ($rows as $r)
                        <tr wire:key="px-{{ $r['type'] }}-{{ $r['model']->id }}">
                            <td><b>{{ $r['label'] }}</b></td>
                            <td class="mono small-text">{{ $r['name'] }}</td>
                            <td>@if ($r['take'])v{{ $r['take']->version }} @if ($r['take_h'])<small class="muted">{{ $r['take_h'] }}p</small>@endif @else<span class="muted">—</span>@endif</td>
                            <td>@if ($r['master'])v{{ $r['master']->version }} @if ($r['master_h'])<small class="muted">{{ $r['master_h'] }}p</small>@endif @elseif ($r['state'] === 'outdated')<span class="limited">older take</span>@else<span class="muted">—</span>@endif</td>
                            <td>
                                @switch($r['state'])
                                    @case('replaced')<span class="status status-approved">Master</span>@break
                                    @case('proxy')<span class="status">Proxy</span> <a class="small-text" href="{{ route('post.upscale', $project) }}" wire:navigate>upscale →</a>@break
                                    @case('outdated')<span class="status status-under_review">Proxy</span> <small class="muted">upscale the new take again</small>@break
                                    @default<span class="muted small-text">Gap (planned length)</span>
                                @endswitch
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
