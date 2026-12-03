<div class="field">
    {{ $label }}
    <div class="row">
        <select wire:model="value">
            <option value="">Select preset</option>
            @foreach ($presets as $p)
                <option value="{{ $p->id }}">{{ $p->name }}{{ $p->user_id ? ' (custom)' : '' }}</option>
            @endforeach
        </select>
        <button type="button" wire:click="$toggle('adding')">＋ Custom</button>
    </div>

    @if ($adding)
        <div class="row" style="margin-top:6px">
            <input type="text" wire:model="customName" wire:keydown.enter="addCustom" placeholder="Custom name">
            <button type="button" class="primary" wire:click="addCustom">Save</button>
        </div>
        @error('customName') <span class="error">{{ $message }}</span> @enderror
    @endif
</div>