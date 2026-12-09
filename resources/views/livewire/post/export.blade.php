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
    @if ($notice)<p class="note" role="status">{{ $notice }}</p>@endif

    <div class="grid2">
        <div class="panel">
            <h4 style="margin-top:0">What to export</h4>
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
                <div class="row"><button type="button" class="primary" wire:click="build">⇩ Build Resolve package</button></div>
                @error('export')<p class="error">{{ $message }}</p>@enderror
            @endif
        </div>
    </div>

    <h3 class="section-title">Exports</h3>
    <div class="panel table-wrap">
        <div class="table-scroll">
            <table class="table">
                <thead><tr><th>#</th><th>Scope</th><th>Media</th><th>Status</th><th>Contents</th><th>Made</th><th></th></tr></thead>
                <tbody>
                    @forelse ($exports as $x)
                        <tr wire:key="ex-{{ $x->id }}">
                            <td>#{{ $x->id }}</td>
                            <td>{{ $x->scope_label }}</td>
                            <td class="small-text">{{ ($x->settings['media'] ?? '') === 'master' ? 'Masters + proxies' : 'Proxies' }}</td>
                            <td><span class="status exp-{{ $x->status }}">{{ $x->statusLabel() }}</span>
                                @if (in_array($x->status, ['queued', 'building'], true))<div class="meter"><i style="width: {{ $x->progress }}%"></i></div>@endif
                                @if ($x->error)<p class="error small-text">{{ $x->error }}</p>@endif</td>
                            <td class="small-text">@if ($x->report){{ $x->report['duration'] }} · {{ $x->clips_total }} clips ({{ $x->report['masters'] }} masters) · {{ $x->report['audio'] }} audio · {{ $x->report['titles'] }} titles @if ($x->missing_count)· <span class="limited">{{ $x->missing_count }} gaps</span>@endif · {{ number_format(($x->file_size ?? 0) / 1048576, 1) }} MB @endif</td>
                            <td class="small-text muted">{{ $x->created_at->diffForHumans() }}<br>{{ $x->user?->name }}</td>
                            <td>@if ($x->status === 'ready')<a class="btn small primary" href="{{ route('post.export.download', [$project, $x]) }}">⇩ Download</a>@endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="muted">No exports yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
