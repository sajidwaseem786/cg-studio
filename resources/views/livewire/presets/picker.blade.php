<div>
    @if ($open)
        <dialog class="p20-picker" x-data x-init="$el.showModal()" @close="$wire.close()" wire:key="picker-{{ $target }}">
            <div class="p20-sticky">
                <div class="p20-toolbar">
                    <div style="flex:1"><div class="p20-kicker">SELECT · NO PROMPT REQUIRED</div><h2>{{ $title }}</h2></div>
                    <button type="button" wire:click="close">× Close</button>
                </div>
                <input type="search" wire:model.live.debounce.250ms="search" placeholder="⌕ Search presets or tags…" style="width:100%">
                <div class="p20-toolbar">
                    <a href="{{ $createUrl }}" wire:navigate class="btn primary">＋ Create custom in Preset Settings</a>
                    <button type="button" wire:click="clear">⊘ Clear / automatic</button>
                </div>
            </div>
            <div class="p20-grid">
                @forelse ($presets as $p)
                    <button type="button" class="p20-card" wire:key="pk{{ $p->id }}" wire:click="pick({{ $p->id }})">{!! $p->visual() !!}<b>{{ $p->name }}</b><small>{{ $p->isStandard() ? 'Standard · free' : ($p->tags ? implode(' · ', $p->tags) : 'Custom preset') }}</small></button>
                @empty
                    <p>No saved selections. Choose ＋ Create custom.</p>
                @endforelse
            </div>
            <p class="p20-muted">Standard browsing is free. Creative instructions are authored only in Preset Settings. Illustrations are schematic; custom presets can use your own media.</p>
        </dialog>
    @endif
</div>
