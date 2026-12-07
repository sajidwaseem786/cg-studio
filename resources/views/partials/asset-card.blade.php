<a href="{{ route('assets.show', [$asset->project_id, $asset]) }}" wire:navigate class="asset-card" wire:key="asset-{{ $asset->id }}">
    @include('partials.asset-thumb', ['asset' => $asset])
    <div class="asset-card-body">
        <b class="clip">{{ $asset->title }}</b>
        <small class="muted clip" title="{{ $asset->currentVersion?->generatedFilename() }}">{{ $asset->currentVersion?->generatedFilename() }}</small>
        <div class="row between">
            @include('partials.status-chip', ['status' => $asset->status])
            <small class="muted">v{{ $asset->currentVersion?->version }} · {{ \App\Support\Format::bytes($asset->currentVersion?->size_bytes ?? 0) }}</small>
        </div>
    </div>
</a>
