@props(['label' => 'Settings'])
{{-- V1.41 AM-016 contextual gear menu: anchored on desktop, bottom sheet on phones. Collapsed by default;
     adjusting settings never starts a generation. --}}
<details {{ $attributes->class('v141-gear') }} wire:ignore.self>
    <summary aria-label="{{ $label }}" title="{{ $label }}">⚙</summary>
    <div class="v141-menu" role="dialog" aria-label="{{ $label }}">
        <div class="row between" style="margin-bottom:8px"><b>{{ $label }}</b><button type="button" onclick="this.closest('details').open=false" aria-label="Close">✕</button></div>
        {{ $slot }}
    </div>
</details>
