{{-- V1.41 AM-011 composition guide toggles. Central presets CMP-001 thirds, CMP-002 180-degree rule, CMP-003 headroom,
     CMP-004 lead room; each links to its Mini Wiki entry. Overlays only — never part of source or output media. --}}
@php($cmp = [
    'thirds' => ['CMP-001', 'Rule of thirds', 'Rule of thirds'],
    'axis180' => ['CMP-002', '180° line', 'Match screen direction'],
    'headroom' => ['CMP-003', 'Headroom', 'Headroom / lead room'],
    'leadroom' => ['CMP-004', 'Lead room', 'Headroom / lead room'],
])
@php($wiki = \App\Models\VisualCatalogueEntry::whereIn('name', array_column($cmp, 2))->pluck('vc_id', 'name'))
<div class="row wrap" style="gap:10px;flex-wrap:wrap" x-data role="group" aria-label="Composition guides (overlay only, never exported)">
    @foreach ($cmp as $k => [$code, $l, $entry])
        <label class="v141-toggle" title="{{ $code }}"><input type="checkbox" x-bind:checked="$store.cgGuides.{{ $k }}" x-on:change="$store.cgGuides.toggle('{{ $k }}')"> {{ $l }}</label>
        @if (isset($wiki[$entry]))<a class="v141-muted" href="{{ route('wiki.index', ['entry' => $wiki[$entry]]) }}" wire:navigate aria-label="Mini Wiki: {{ $l }}">ⓘ</a>@endif
    @endforeach
</div>
