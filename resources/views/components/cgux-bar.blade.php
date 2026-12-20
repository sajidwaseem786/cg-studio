{{-- V1.40 UX amendment: sticky "Apply an existing preset" launcher (prototype .cgux-presetbar), after the page head. --}}
@php $cguxWs = \App\Support\Workspaces::current(); @endphp
@if ($cguxWs)
<div class="cgux-presetbar" data-ux-route="{{ \App\Support\Workspaces::ALL[$cguxWs][0] }}" wire:ignore>
    <button type="button" class="cgux-toggle" aria-expanded="false" aria-controls="cgux-drawer">▤ Apply an existing preset <span aria-hidden="true">›</span></button>
    <small>Universal Preset Manager · Free application</small>
</div>
@if (in_array($cguxWs, \App\Support\Workspaces::MONITOR, true))<x-media-monitor :route="\App\Support\Workspaces::ALL[$cguxWs][0]" />@endif
@endif
