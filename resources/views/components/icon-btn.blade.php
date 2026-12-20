@props(['icon', 'label', 'type' => 'button', 'href' => null])
{{-- V1.41.2 AM-026: compact SVG icon button — accessible name, tooltip, keyboard focus, disabled state, 36 px touch area.
     Consequential actions keep a visible text label (pass it in the slot). --}}
@php
    $paths = [
        'prev' => 'M15 5l-7 7 7 7', 'next' => 'M9 5l7 7-7 7', 'add' => 'M12 5v14M5 12h14', 'edit' => 'M4 20h4L20 8l-4-4L4 16z',
        'save' => 'M5 3h11l3 3v15H5zM8 3v6h8M8 21v-7h8v7', 'duplicate' => 'M8 8h12v12H8zM4 16V4h12', 'remove' => 'M6 6l12 12M18 6L6 18',
        'preview' => 'M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12zM12 9a3 3 0 100 6 3 3 0 000-6', 'upload' => 'M12 16V4m-5 5 5-5 5 5M4 20h16',
        'quickload' => 'M13 2L4 14h7l-1 8 9-12h-7z', 'generate' => 'M12 2l2.5 6.5L21 11l-6.5 2.5L12 20l-2.5-6.5L3 11l6.5-2.5z',
        'settings' => 'M4 7h16M4 17h16M9 4v6m6 4v6', 'learn' => 'M12 2a10 10 0 100 20 10 10 0 000-20M12 16v-5M12 8h.01',
        'expand' => 'M6 9l6 6 6-6', 'collapse' => 'M6 15l6-6 6 6', 'approve' => 'M4 12l5 5L20 6',
    ];
    $svg = '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false"><path d="'.($paths[$icon] ?? $paths['learn']).'" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
@endphp
@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => 'cg142-icon'.($slot->isEmpty() ? '' : ' cg142-icon-text'), 'title' => $label, 'aria-label' => $slot->isEmpty() ? $label : null]) }}>{!! $svg !!}{{ $slot }}</a>
@else
    <button type="{{ $type }}" {{ $attributes->merge(['class' => 'cg142-icon'.($slot->isEmpty() ? '' : ' cg142-icon-text'), 'title' => $label, 'aria-label' => $slot->isEmpty() ? $label : null]) }}>{!! $svg !!}{{ $slot }}</button>
@endif
