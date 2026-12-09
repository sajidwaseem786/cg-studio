@php
    $current = $value ? $presets->firstWhere('id', (int) $value) : null;
@endphp
{{-- Preset field of the V1.23 prototype (.p20-field): thumbnail, value, "Linked selection · click to change", ＋ Custom.
     The native select sits invisibly over the card, so choosing works with mouse, keyboard and screen readers. --}}
<div class="field">
    {{ $label }}
    <div class="p20-field">
        <div class="p20-load btn" style="position:relative">
            <span class="p20-thumb">
                @if ($category === 'visual_approach')
                    <svg viewBox="0 0 160 90" aria-hidden="true"><rect width="160" height="90" rx="6" fill="#243c4b"></rect><rect width="160" height="90" fill="#527585"></rect><circle cx="118" cy="24" r="12" fill="#e1bd8b"></circle><path d="M0 67L38 27L76 66L113 41L160 70V90H0Z" fill="#304d56"></path><path d="M0 75L45 57L83 74L124 61L160 78V90H0Z" fill="#20343e"></path></svg>
                @elseif ($category === 'genre' && $current)
                    <svg viewBox="0 0 160 90" aria-hidden="true"><rect width="160" height="90" rx="6" fill="#243c4b"></rect>@for ($i = 0; $i < 25; $i++)@php($h = 12 + 56 * abs(sin($i * 0.62)))<rect x="{{ 10 + $i * 5.7 }}" y="{{ 45 - $h / 2 }}" width="3" height="{{ $h }}" fill="#79dfc2" rx="1"></rect>@endfor</svg>
                @else
                    <svg viewBox="0 0 160 90" aria-hidden="true"><rect width="160" height="90" rx="6" fill="#243c4b"></rect><rect x="47" y="8" width="66" height="73" rx="4" fill="#c6d4d3"></rect>@foreach ([19, 29, 39, 49, 59, 69] as $k => $y)<rect x="55" y="{{ $y }}" width="{{ $k % 2 ? 39 : 49 }}" height="3" fill="#536b72"></rect>@endforeach</svg>
                @endif
            </span>
            <span class="p20-value">
                <b>{{ $current ? $current->name.($current->user_id ? ' (custom)' : '') : 'Select preset' }}</b>
                <small class="p20-muted" style="display:block">{{ $current ? 'Linked selection · click to change' : 'Choose visual preset' }}</small>
            </span>
            <span aria-hidden="true">⌄</span>
            <select wire:model.live="value" aria-label="{{ $label }}" style="position:absolute;inset:0;opacity:0;cursor:pointer;margin:0;height:100%">
                <option value="">Select preset</option>
                @foreach ($presets as $p)
                    <option value="{{ $p->id }}">{{ $p->name }}{{ $p->user_id ? ' (custom)' : '' }}</option>
                @endforeach
            </select>
        </div>
        <button type="button" class="p20-link" wire:click="$toggle('adding')">＋ Custom</button>
    </div>

    @if ($adding)
        <div class="row" style="margin-top:6px">
            <input type="text" wire:model="customName" wire:keydown.enter="addCustom" placeholder="Custom name">
            <button type="button" class="primary" wire:click="addCustom">Save</button>
        </div>
        @error('customName') <span class="error">{{ $message }}</span> @enderror
    @endif
</div>
