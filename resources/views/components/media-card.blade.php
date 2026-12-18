@props(['asset', 'mode' => 'compact', 'fields' => null, 'qc' => null, 'selected' => false, 'pick' => null, 'crumbs' => null])
{{--
    V1.41 AM-006 universal media card (compact | detailed | list). Shows only metadata that is known —
    missing values are omitted, never invented. $fields limits the visible metadata (user preference).
    Slot = quick actions; $pick = wire:model target for bulk selection.
--}}
@php
    $v = $asset->currentVersion;
    $all = ['name', 'hierarchy', 'version', 'model', 'dimensions', 'format', 'size', 'date', 'creator', 'status', 'rating', 'coins', 'duration'];
    $show = fn ($f) => in_array($f, $fields ?? ($mode === 'compact' ? ['name', 'status', 'duration', 'dimensions'] : $all), true);
    $prov = $v?->provenance ?? [];
    $meta = array_filter([
        'Version' => $show('version') && $v ? 'v'.$v->version.($asset->approved_version_id === $v->id ? ' · approved' : '') : null,
        'Model' => $show('model') ? ($prov['model'] ?? ($qc?->data['model'] ?? null)) : null,
        'Size' => $show('dimensions') && $v?->width ? $v->width.' × '.$v->height : null,
        'Duration' => $show('duration') && $v?->duration_seconds ? rtrim(rtrim(number_format((float) $v->duration_seconds, 1), '0'), '.').' s' : null,
        'FPS' => $show('duration') && $v?->fps ? (float) $v->fps : null,
        'Audio' => $show('duration') && $v?->has_audio !== null && $asset->type === 'video' ? ($v->has_audio ? 'yes' : 'no') : null,
        'Format' => $show('format') && $v ? strtoupper($v->extension) : null,
        'File' => $show('size') && $v?->size_bytes ? \App\Support\Format::bytes((int) $v->size_bytes) : null,
        'Date' => $show('date') ? $asset->created_at?->format('Y-m-d H:i') : null,
        'Creator' => $show('creator') ? $asset->user?->name : null,
        'Coins' => $show('coins') && isset($qc?->data['coins']) ? number_format((int) $qc->data['coins']) : null,
        'Job' => $show('model') ? ($prov['job'] ?? null) : null,
    ], fn ($x) => $x !== null && $x !== '');
    $status = $qc ? (\App\Models\QuickCreation::STATUSES[$qc->status] ?? $qc->status) : $asset->statusLabel();
@endphp
<div {{ $attributes->class(['v141-card', 'sel' => $selected]) }}>
    @if ($pick)<input type="checkbox" class="v141-pick" value="{{ $asset->id }}" wire:model.live="{{ $pick }}" aria-label="Select {{ $asset->title }}">@endif
    <div class="v141-frame" x-data x-bind:class="$store.cgGuides ? $store.cgGuides.classes() : ''">
        <x-quick-media :asset="$asset" :controls="$mode !== 'compact'" :n="($asset->id % 6) + 1" /><span class="v141-guides"><i></i></span>
    </div>
    <div>
        @if ($show('name'))<b title="{{ $asset->title }}">{{ \App\Services\Media\MediaNaming::display($asset, $v) }}</b>@endif
        @if ($crumbs)<small class="v141-crumbs">{{ $crumbs }}</small>@endif
        @if ($mode !== 'compact' && $show('name') && $asset->title)<small>{{ \Illuminate\Support\Str::limit($asset->title, 80) }}@if ($v?->original_filename) · original: {{ \Illuminate\Support\Str::limit($v->original_filename, 40) }}@endif</small>@endif
        @if ($show('hierarchy') && ($asset->scene_ref || $asset->shot_ref))<small>{{ trim($asset->scene_ref.' / '.$asset->shot_ref, ' /') }}</small>@endif
        <div class="v141-tagrow">
            @if ($show('status'))<span class="tag">{{ $status }}</span>@endif
            <span class="tag">{{ ucfirst($asset->type) }}</span>
            @if ($mode === 'compact')@foreach (array_slice($meta, 0, 2) as $k => $val)<span class="tag">{{ $val }}</span>@endforeach @endif
        </div>
        @if ($mode !== 'compact' && $meta)
            <dl>@foreach ($meta as $k => $val)<dt>{{ $k }}</dt><dd>{{ $val }}</dd>@endforeach</dl>
        @endif
        @if ($show('rating') && $mode !== 'compact')
            <span class="v141-stars" aria-label="Rating">@for ($i = 1; $i <= 5; $i++)<button type="button" @class(['on' => ($asset->rating ?? 0) >= $i]) wire:click="rate({{ $asset->id }}, {{ $i }})" aria-label="{{ $i }} star{{ $i > 1 ? 's' : '' }}">★</button>@endfor</span>
        @endif
    </div>
    @if (trim($slot) !== '')<div class="v141-quick">{{ $slot }}</div>@endif
</div>
