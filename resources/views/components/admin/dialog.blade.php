@props(['title', 'close' => 'closeDialog', 'save' => null, 'saveLabel' => 'Confirm change'])
{{-- Prototype <dialog id="modal">: title, body, "Cancel / Close" and a confirm button. Escape closes. --}}
<div class="adm-backdrop" wire:click="{{ $close }}"></div>
<dialog class="adm-dialog" open aria-labelledby="adm-dialog-title" x-data x-init="$el.querySelector('input,select,textarea,button')?.focus()" @keydown.escape.window="$wire.{{ $close }}()">
    <h2 id="adm-dialog-title">{{ $title }}</h2>
    {{ $slot }}
    <div class="actions"><button type="button" wire:click="{{ $close }}">Cancel / Close</button>@if ($save)<button type="button" class="primary" wire:click="{{ $save }}">{{ $saveLabel }}</button>@endif</div>
</dialog>
