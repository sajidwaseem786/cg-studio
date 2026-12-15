@props(['hint' => 'Optional links', 'help' => null])
{{--
    V1.40 UX amendment: "Assign to production" (prototype details.cgux-assign), docked to the bottom of the
    workspace on desktop by resources/js/cgux.js; inline on tablet and phone. Collapsed by default.
    The slot holds the page's own assignment controls — no copied assignment state.
--}}
<div class="cgux-assigndock" wire:ignore.self>
    <details class="cgux-assign" wire:ignore.self>
        <summary>Assign to production <small>{{ $hint }}</small></summary>
        <div class="fv-fields" style="display:block">
            @if ($help)<p class="muted" style="margin-top:0">{{ $help }}</p>@endif
            {{ $slot }}
        </div>
    </details>
</div>
