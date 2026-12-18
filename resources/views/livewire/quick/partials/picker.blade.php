{{-- Choose one of your own images, or upload one (free). $action = Livewire method receiving the asset id. --}}
<details class="panel" wire:ignore.self @if (! empty($open)) open @endif>
    <summary><b>{{ $title ?? 'Choose from My creations' }}</b> <small class="muted">· free</small></summary>
    @if ($images->isEmpty())
        <p class="muted">No images yet. Upload one below or create one in Image Creation.</p>
    @else
        <div class="tiles">
            @foreach ($images as $img)
                <button type="button" class="tile pick @if (in_array($img->asset_id, (array) ($selected ?? []), true)) selected @endif" aria-pressed="{{ in_array($img->asset_id, (array) ($selected ?? []), true) ? 'true' : 'false' }}" wire:click="{{ $action }}({{ $img->asset_id }})">
                    <x-quick-media :asset="$img->asset" :controls="false" /><span>{{ \Illuminate\Support\Str::limit($img->title, 40) }}</span><small>{{ \App\Models\QuickCreation::STATUSES[$img->status] ?? '' }}{{ $img->status === 'rejected' ? ' · kept for reuse' : '' }}</small>
                </button>
            @endforeach
        </div>
    @endif
    @if (! empty($ql))<button type="button" x-on:click="$dispatch('open-quick-load', { target: '{{ $ql }}', type: 'image', multiple: {{ ! empty($qlMultiple) ? 'true' : 'false' }} })">⊞ Quick Load (thumbnails, search, filters)</button>@endif
    <label class="field">Upload an image<input type="file" accept="image/*" wire:model="upload"></label>
    <div wire:loading wire:target="upload" class="muted">Uploading…</div>
    <button type="button" wire:click="{{ $upload }}">Save upload</button>
</details>
