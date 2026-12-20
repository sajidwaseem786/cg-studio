<div @if ($building) wire:poll.3s @endif>
    <div class="pagehead">
        <div>
            <div class="eyebrow">PROJECT / {{ strtoupper($project->title) }}</div>
            <h1>Export for DaVinci Resolve</h1>
            <p class="muted">Recommended professional finishing and delivery route. A ZIP with the timeline (FCPXML 1.9 for Resolve, plus a CMX 3600 EDL), every clip named by shot, dialogue per character, title animations, timing cue sheets (CSV + JSON) and a README. <b>Straight cuts only — no transitions are ever added</b>; do those in Resolve.</p>
        </div>
        <span class="pagebadge">Project workspace</span>
    </div>
    @include('partials.post-nav')
    <x-media-monitor route="25" />
    @if ($notice)<p class="note" role="status">{{ $notice }}</p>@endif

    <div class="grid2">
        <div class="panel">
            <h4 style="margin-top:0">What to export</h4>
            <label class="field">Edit with<select wire:model.live="target"><option value="resolve" @disabled(! ($integrations['resolve'] ?? true))>DaVinci Resolve — timeline package</option><option value="invideo" @disabled(! ($integrations['invideo'] ?? true))>InVideo AI — editing package</option></select></label>
            @if ($target === 'invideo')
                <label class="field">Editing objectives<textarea rows="3" maxlength="2000" wire:model.blur="objectives"></textarea></label>
                <p class="muted small-text">InVideo AI has no direct API connection here: CG Studio builds a package (approved media in shot order, script, subtitles, markers, a brief with branding, Director Vision, aspect and duration) that you upload to InVideo AI yourself.</p>
            @else
                <p class="muted small-text">The FCPXML and EDL timelines are included only when they pass validation; the package always carries the media, subtitles (SRT), script, markers and metadata.</p>
            @endif
            <label class="field">Scope<select wire:model.live="scope"><option value="movie">Whole movie</option><option value="sequence">One sequence</option><option value="scene">One scene</option></select></label>
            @if ($scope === 'sequence')<label class="field">Sequence<select wire:model.live="sequence">@foreach ($options['sequences'] as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></label>@endif
            @if ($scope === 'scene')<label class="field">Scene<select wire:model.live="scene">@foreach ($options['scenes'] as $sc)<option value="{{ $sc }}">SC{{ \App\Models\StoryboardPanel::pad((string) $sc) }}</option>@endforeach</select></label>@endif
            <label class="field">Media<select wire:model.live="media"><option value="master">Upscaled masters where ready, proxies elsewhere (Method A)</option><option value="proxy">Proxies only (approved takes)</option></select></label>
            <label class="field">Timeline size<select wire:model.live="size"><option value="1080">HD — {{ \App\Services\Post\ResolveExporter::resolution($project, '1080')[0] }}×{{ \App\Services\Post\ResolveExporter::resolution($project, '1080')[1] }}</option><option value="2160">UHD — {{ \App\Services\Post\ResolveExporter::resolution($project, '2160')[0] }}×{{ \App\Services\Post\ResolveExporter::resolution($project, '2160')[1] }}</option></select></label>
            <label class="check"><input type="checkbox" wire:model.live="includeAudio"> Dialogue tracks (one lane per character)</label>
            <label class="check"><input type="checkbox" wire:model.live="includeTitles"> Title animations (approved ones)</label>
        </div>
        <div class="panel">
            <h4 style="margin-top:0">Preview</h4>
            @if ($previewError)
                <p class="error">{{ $previewError }}</p>
            @elseif ($preview)
                @php($ev = collect($preview['events']))
                <dl class="meta">
                    <dt>Length</dt><dd>{{ \App\Services\Post\ResolveExporter::tc($preview['frames'], $preview['fps']) }} at {{ $preview['fps'] }} fps · {{ $dims[0] }}×{{ $dims[1] }}</dd>
                    <dt>Clips</dt><dd>{{ $ev->where('subtype', 'master')->count() }} masters · {{ $ev->where('subtype', 'proxy')->count() }} proxies · {{ $ev->where('type', 'title')->count() }} titles</dd>
                    <dt>Dialogue</dt><dd>{{ $ev->sum(fn ($e) => count($e['audio'])) }} audio clips</dd>
                    <dt>Gaps</dt><dd>@if ($ev->where('type', 'gap')->count())<span class="limited">{{ $ev->where('type', 'gap')->count() }} clip(s) without an approved take → named gaps of the planned length</span>@else none @endif</dd>
                    <dt>Transitions</dt><dd>0 (cuts only)</dd>
                </dl>
                @foreach ($preview['problems'] as $p)<p class="small-text limited">Title “{{ $p['title'] }}”: {{ $p['problem'] }}</p>@endforeach
                <details><summary class="small-text">Edit list ({{ $ev->count() }} events)</summary>
                    <ol class="edit-list small-text mono">
                        @foreach ($ev as $e)<li @class(['gap' => $e['type'] === 'gap'])>{{ \App\Services\Post\ResolveExporter::tc($e['in'], $preview['fps']) }} {{ $e['name'] }} <span class="muted">{{ $e['subtype'] }}@if ($e['conflict'] && $e['conflict'] !== 'missing') · ⚠ {{ $e['conflict'] }}@endif</span></li>@endforeach
                    </ol>
                </details>
                <div class="row"><button type="button" class="primary" wire:click="build">⇩ Build {{ $target === 'invideo' ? 'InVideo AI' : 'Resolve' }} package</button></div>
                @error('export')<p class="error">{{ $message }}</p>@enderror
            @endif
        </div>
    </div>

    <h3 class="section-title">Exports</h3>
    <div class="panel table-wrap">
        <div class="table-scroll">
            <table class="table">
                <thead><tr><th>#</th><th>For</th><th>Scope</th><th>Media</th><th>Status</th><th>Contents</th><th>Made</th><th></th></tr></thead>
                <tbody>
                    @forelse ($exports as $x)
                        <tr wire:key="ex-{{ $x->id }}">
                            <td>#{{ $x->id }}</td>
                            <td class="small-text">{{ ($x->target ?? 'resolve') === 'invideo' ? 'InVideo AI' : 'DaVinci Resolve' }}@if (! empty($x->report['validated']))<br><span class="muted">@foreach ($x->report['validated'] as $fmt => $ok){{ strtoupper($fmt) }} {{ $ok ? '✓' : '✗ left out' }}@if (! $loop->last) · @endif @endforeach</span>@endif</td>
                            <td>{{ $x->scope_label }}</td>
                            <td class="small-text">{{ ($x->settings['media'] ?? '') === 'master' ? 'Masters + proxies' : 'Proxies' }}</td>
                            <td><span class="status exp-{{ $x->status }}">{{ $x->statusLabel() }}</span>
                                @if (in_array($x->status, ['queued', 'building'], true))<div class="meter"><i style="width: {{ $x->progress }}%"></i></div>@endif
                                @if ($x->error)<p class="error small-text">{{ \App\Support\ProviderText::neutral($x->error) }}</p>@endif</td>
                            <td class="small-text">@if ($x->report){{ $x->report['duration'] }} · {{ $x->clips_total }} clips ({{ $x->report['masters'] }} masters) · {{ $x->report['audio'] }} audio · {{ $x->report['titles'] }} titles @if ($x->missing_count)· <span class="limited">{{ $x->missing_count }} gaps</span>@endif · {{ number_format(($x->file_size ?? 0) / 1048576, 1) }} MB @endif</td>
                            <td class="small-text muted">{{ $x->created_at->diffForHumans() }}<br>{{ $x->user?->name }}</td>
                            <td>@if ($x->status === 'ready')<a class="btn small primary" href="{{ route('post.export.download', [$project, $x]) }}">⇩ Download</a>@endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="muted">No exports yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <h3 class="section-title">Reimport an edit</h3>
    <div class="panel">
        <p class="muted small-text">Bring an edited file back from {{ $target === 'invideo' ? 'InVideo AI' : 'DaVinci Resolve' }}. It becomes a new version of the asset you choose and waits for review; nothing is approved or overwritten automatically.</p>
        <div class="row wrap">
            <label class="field">Edited file<input type="file" wire:model="reimportFile"></label>
            <label class="field">New version of<select wire:model="reimportAsset"><option value="">Choose an asset…</option>@foreach ($destinations as $d)<option value="{{ $d->id }}">{{ $d->title }} ({{ $d->type }})</option>@endforeach</select></label>
        </div>
        @error('reimportFile')<p class="error">{{ $message }}</p>@enderror
        @error('reimportAsset')<p class="error">{{ $message }}</p>@enderror
        <div class="row"><button type="button" wire:click="reimport" wire:loading.attr="disabled" wire:target="reimportFile,reimport">⇧ Reimport as new version</button></div>
    </div>
</div>
