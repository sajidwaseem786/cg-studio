{{-- Small visual example for a character reference type (tips use visuals, per the handover). --}}
<svg class="role-icon" viewBox="0 0 60 60" aria-hidden="true">
    <rect width="60" height="60" rx="8" fill="#13212c"/>
    @switch($role)
        @case('profile_left')
            <ellipse cx="32" cy="24" rx="11" ry="13" fill="#d5ac85"/><path d="M21 22 L15 27 L21 28Z" fill="#d5ac85"/><path d="M22 14 Q34 6 43 20 L43 26 Q36 14 28 16Z" fill="#2a1a12"/><path d="M16 60 Q18 42 32 40 Q46 42 48 60Z" fill="#2b4c7e"/>
            @break
        @case('profile_right')
            <ellipse cx="28" cy="24" rx="11" ry="13" fill="#d5ac85"/><path d="M39 22 L45 27 L39 28Z" fill="#d5ac85"/><path d="M38 14 Q26 6 17 20 L17 26 Q24 14 32 16Z" fill="#2a1a12"/><path d="M12 60 Q14 42 28 40 Q42 42 44 60Z" fill="#2b4c7e"/>
            @break
        @case('three_quarter')
            <ellipse cx="31" cy="24" rx="11" ry="13" fill="#d5ac85"/><path d="M20 20 Q30 6 42 18 Q32 13 22 24Z" fill="#2a1a12"/><circle cx="34" cy="24" r="1.6" fill="#22303a"/><circle cx="27" cy="24" r="1.4" fill="#22303a"/><path d="M14 60 Q16 42 31 40 Q46 42 48 60Z" fill="#2b4c7e"/>
            @break
        @case('full_body')
        @case('wardrobe')
            <circle cx="30" cy="10" r="6" fill="#d5ac85"/><rect x="23" y="17" width="14" height="22" rx="3" fill="{{ $role === 'wardrobe' ? '#79dfc2' : '#2b4c7e' }}"/><rect x="24" y="39" width="5" height="16" fill="#2b2f36"/><rect x="31" y="39" width="5" height="16" fill="#2b2f36"/>
            @break
        @case('back')
            <circle cx="30" cy="10" r="6" fill="#2a1a12"/><rect x="23" y="17" width="14" height="22" rx="3" fill="#2b4c7e"/><rect x="24" y="39" width="5" height="16" fill="#2b2f36"/><rect x="31" y="39" width="5" height="16" fill="#2b2f36"/>
            @break
        @case('expression')
            @foreach ([[15, 18], [30, 18], [45, 18], [15, 40], [30, 40], [45, 40]] as $i => [$x, $y])
                <circle cx="{{ $x }}" cy="{{ $y }}" r="7" fill="#d5ac85"/><path d="M{{ $x - 3 }} {{ $y + 3 }} Q{{ $x }} {{ $y + ($i % 2 ? 0 : 6) }} {{ $x + 3 }} {{ $y + 3 }}" stroke="#7a4b3c" fill="none"/>
            @endforeach
            @break
        @case('hair')
            <ellipse cx="30" cy="30" rx="12" ry="14" fill="#d5ac85"/><path d="M16 30 Q14 8 30 8 Q46 8 44 30 L44 48 L40 48 L40 26 Q30 14 20 26 L20 48 L16 48Z" fill="#79dfc2"/>
            @break
        @case('makeup')
            <ellipse cx="30" cy="30" rx="14" ry="17" fill="#d5ac85"/><path d="M22 24 L26 38" stroke="#b8433b" stroke-width="2"/><circle cx="25" cy="27" r="2" fill="#22303a"/><circle cx="36" cy="27" r="2" fill="#22303a"/><path d="M33 22 L40 22" stroke="#79dfc2" stroke-width="2"/>
            @break
        @case('accessories')
            <ellipse cx="30" cy="28" rx="12" ry="14" fill="#d5ac85"/><circle cx="25" cy="27" r="4" fill="none" stroke="#79dfc2" stroke-width="2"/><circle cx="35" cy="27" r="4" fill="none" stroke="#79dfc2" stroke-width="2"/><path d="M29 27 L31 27" stroke="#79dfc2" stroke-width="2"/>
            @break
        @case('user_photo')
            <rect x="10" y="12" width="40" height="34" rx="4" fill="#24384a"/><circle cx="30" cy="27" r="7" fill="#d5ac85"/><path d="M18 46 Q20 36 30 35 Q40 36 42 46Z" fill="#5b4a3a"/><circle cx="44" cy="17" r="3" fill="#efc58b"/>
            @break
        @case('other')
            <path d="M14 44 L24 30 L32 38 L40 26 L48 44Z" fill="#3c6477"/><circle cx="22" cy="20" r="5" fill="#efc58b"/>
            @break
        @default
            <ellipse cx="30" cy="24" rx="11" ry="13" fill="#d5ac85"/><path d="M19 22 Q19 8 30 8 Q41 8 41 22 Q34 14 30 14 Q26 14 19 22Z" fill="#2a1a12"/><circle cx="26" cy="24" r="1.6" fill="#22303a"/><circle cx="34" cy="24" r="1.6" fill="#22303a"/><path d="M14 60 Q16 42 30 40 Q44 42 46 60Z" fill="#2b4c7e"/>
    @endswitch
</svg>
