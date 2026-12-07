{{-- Visual example of a shot size: frame with the figure at that size. --}}
@php($s = match ($framing) { 'ews' => .22, 'ws', 'two' => .5, 'ms', 'ots' => 1, 'mcu' => 1.4, 'cu', 'pov' => 2.1, 'ecu' => 3.4, default => .8 })
<svg class="framing-icon" viewBox="0 0 64 40" aria-hidden="true">
    <rect x="1" y="1" width="62" height="38" rx="3" fill="#13212c" stroke="#3d5a62"/>
    @if ($framing === 'insert')
        <rect x="20" y="12" width="24" height="16" fill="#efe4cc"/><path d="M23 17h17M23 21h14M23 25h16" stroke="#8a7a62"/>
    @else
        <g transform="translate({{ $framing === 'two' ? 22 : 32 }} {{ 40 - 2 }}) scale({{ $s }})">
            <circle cy="-30" r="6" fill="#d5ac85"/><rect x="-7" y="-23" width="14" height="16" rx="3" fill="#2b4c7e"/><rect x="-6" y="-7" width="4" height="9" fill="#2b2f36"/><rect x="2" y="-7" width="4" height="9" fill="#2b2f36"/>
        </g>
        @if ($framing === 'two')
            <g transform="translate(42 38) scale(.5)"><circle cy="-30" r="6" fill="#a8785a"/><rect x="-7" y="-23" width="14" height="16" rx="3" fill="#5b4a3a"/><rect x="-6" y="-7" width="4" height="9" fill="#2b2f36"/><rect x="2" y="-7" width="4" height="9" fill="#2b2f36"/></g>
        @endif
        @if ($framing === 'ots')<ellipse cx="6" cy="40" rx="14" ry="18" fill="#5b4a3a"/>@endif
        @if ($framing === 'pov')<path d="M1 1 L14 10 M63 1 L50 10 M1 39 L14 30 M63 39 L50 30" stroke="#79dfc2"/>@endif
    @endif
</svg>
