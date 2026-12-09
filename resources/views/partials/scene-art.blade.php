@php
    // Illustrative scene card art from the V1.23 prototype (three palettes, cycled by $n).
    $pal = [['#132b40', '#e7a56b', '#3c6477', 74], ['#201d3d', '#a4a8ff', '#745984', 113], ['#17382e', '#d8c693', '#477c69', 154]][($n ?? 0) % 3];
    [$bg, $sun, $hill, $x] = $pal;
@endphp
<svg aria-hidden="true" role="img" viewBox="0 0 240 140"><rect fill="{{ $bg }}" height="140" width="240"></rect><circle cx="{{ $x }}" cy="34" fill="{{ $sun }}" opacity=".85" r="19"></circle><path d="M0 93 L62 40 103 83 152 48 240 98 V140 H0Z" fill="{{ $hill }}"></path><path d="M0 108 L70 80 134 103 180 72 240 105 V140 H0Z" fill="{{ $bg }}"></path><path d="M{{ $x - 5 }} 90 h10 l5 32 h-20z" fill="#0a121d"></path><circle cx="{{ $x }}" cy="83" fill="#0a121d" r="6"></circle><path d="M9 22 V9 H24 M216 9 H231 V22 M9 118 V131 H24 M216 131 H231 V118" fill="none" opacity=".35" stroke="#fff"></path><rect fill="#0a111b" height="8" opacity=".4" width="240" y="132"></rect></svg>
