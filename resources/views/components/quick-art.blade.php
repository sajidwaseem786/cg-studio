@props(['n' => 1, 'art' => null])
{{-- Prototype tile artwork (Studio Master V1.40, "Illustrative scene reference"), palettes 1–6 verbatim. --}}
@php
    $pal = [1 => ['#132b40', 74, '#e7a56b', '#3c6477'], 2 => ['#201d3d', 113, '#a4a8ff', '#745984'], 3 => ['#17382e', 154, '#d8c693', '#477c69'],
        4 => ['#3e2531', 89, '#ecab8e', '#76546b'], 5 => ['#193045', 133, '#83bde8', '#546a8c'], 6 => ['#362d21', 176, '#efc17b', '#89724c']];
    [$bg, $cx, $sun, $mid] = $pal[$n] ?? $pal[1];
@endphp
@if ($svg = \App\Support\QuickArt::svg($art)){!! $svg !!}@else<svg aria-label="Illustrative scene reference" role="img" viewbox="0 0 240 140"><rect fill="{{ $bg }}" height="140" width="240"></rect><circle cx="{{ $cx }}" cy="34" fill="{{ $sun }}" opacity=".85" r="19"></circle><path d="M0 93 L62 40 103 83 152 48 240 98 V140 H0Z" fill="{{ $mid }}"></path><path d="M0 108 L70 80 134 103 180 72 240 105 V140 H0Z" fill="{{ $bg }}"></path><path d="M{{ $cx - 5 }} 90 h10 l5 32 h-20z" fill="#0a121d"></path><circle cx="{{ $cx }}" cy="83" fill="#0a121d" r="6"></circle><path d="M9 22 V9 H24 M216 9 H231 V22 M9 118 V131 H24 M216 131 H231 V118" fill="none" opacity=".35" stroke="#fff"></path><rect fill="#0a111b" height="8" opacity=".4" width="240" y="132"></rect></svg>@endif
