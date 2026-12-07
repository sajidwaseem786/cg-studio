@php($v = $asset->currentVersion)
<div class="thumb thumb-{{ $asset->type }}">
    @if ($v && $asset->type === 'image')
        <img src="{{ route('assets.file', $v) }}" alt="{{ $asset->title }}" loading="lazy">
    @else
        <span aria-hidden="true">{{ $asset->typeMeta('icon') ?? '▢' }}</span>
        @if ($v)<small>.{{ $v->extension }}</small>@endif
    @endif
</div>
