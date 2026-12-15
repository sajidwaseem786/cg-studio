<div>
    <div class="pagehead">
        <div>
            <div class="eyebrow">PROJECT / {{ strtoupper($project->title) }}</div>
            <h1>Review queue</h1>
            <p class="muted">Every shot and bridge shot in edit order. Approve or reject the current take here, or open the review player to watch it, leave time-coded notes and regenerate. Only approved takes are upscaled and exported.</p>
        </div>
        <span class="pagebadge">Project workspace</span>
    </div>
    <x-cgux-bar />
    @include('partials.post-nav')
    @if ($notice)<p class="note" role="status">{{ $notice }}</p>@endif
    @error('queue')<p class="error">{{ $message }}</p>@enderror

    <div class="tabs review-filters" role="tablist">
        @foreach (\App\Services\Post\ReviewService::FILTERS as $k => $l)
            <button type="button" @class(['tab', 'on' => $filter === $k]) wire:click="$set('filter', '{{ $k }}')">{{ $l }} <small>{{ $counts[$k] }}</small></button>
        @endforeach
    </div>
    <div class="row wrap">
        <label class="field">Sequence<select wire:model.live="sequence"><option value="">All sequences</option>@foreach ($options['sequences'] as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></label>
        <label class="field">Scene<select wire:model.live="scene"><option value="">All scenes</option>@foreach ($options['scenes'] as $sc)<option value="{{ $sc }}">SC{{ \App\Models\StoryboardPanel::pad((string) $sc) }}</option>@endforeach</select></label>
        @if ($scene !== '')<a class="btn" href="{{ route('post.review.scene', [$project, $scene]) }}" wire:navigate>▶ Play scene SC{{ \App\Models\StoryboardPanel::pad((string) $scene) }}</a>@endif
    </div>

    <div class="panel table-wrap">
        <div class="table-scroll">
            <table class="table review-table">
                <thead><tr><th></th><th>Clip</th><th>What happens</th><th>Take</th><th>Status</th><th>Notes</th><th></th></tr></thead>
                <tbody>
                    @forelse ($rows as $r)
                        @php($m = $r['model'])
                        @php($a = $r['asset'])
                        @php($key = ($r['type'] === 'bridge' ? 'bridge:' : 'shot:') . $m->id)
                        @php($thumb = $r['type'] === 'shot' ? $m->startFrame?->currentVersion : $m->fromShot?->endFrame?->currentVersion)
                        <tr wire:key="rv-{{ $key }}">
                            <td class="thumb-cell">@if ($thumb)<img src="{{ route('assets.file', $thumb) }}" alt="" loading="lazy">@endif</td>
                            <td class="nowrap"><b>{{ $r['type'] === 'shot' ? $m->code() : 'Bridge' }}</b>@if ($r['type'] === 'bridge')<br><small class="muted">{{ $m->label() }}</small>@endif</td>
                            <td class="small-text">{{ \Illuminate\Support\Str::limit($r['type'] === 'shot' ? $m->action : $m->notes, 110) }}</td>
                            <td class="nowrap">@if ($a)v{{ $a->currentVersion?->version }}@if ($a->approved_version_id && $a->approved_version_id !== $a->current_version_id)<br><small class="muted">approved: v{{ $a->approvedVersion?->version }}</small>@endif @else<span class="muted">—</span>@endif</td>
                            <td>@if ($a)@include('partials.status-chip', ['status' => $a->status])@else<span class="muted small-text">No take</span>@endif</td>
                            <td>@if ($r['open_notes'])<span class="chip">{{ $r['open_notes'] }} open</span>@endif</td>
                            <td class="nowrap">
                                <a class="btn small" href="{{ $r['type'] === 'shot' ? route('post.review.shot', [$project, $m]) : route('post.review.bridge', [$project, $m]) }}" wire:navigate>▶ Review</a>
                                @if ($a && $a->status !== 'approved')<button type="button" class="small primary" wire:click="decide('{{ $key }}', 'approved')">✓</button>@endif
                                @if ($a && $a->status !== 'rejected')<button type="button" class="small danger" wire:click="decide('{{ $key }}', 'rejected')" title="Reject">✕</button>@endif
                                @unless ($a)<a class="btn small" href="{{ \App\Services\Post\ReviewService::regenerateUrl($m) }}" wire:navigate>Generate →</a>@endunless
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="muted">Nothing here. @if ($filter === 'to_review')All takes are reviewed.@endif</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
