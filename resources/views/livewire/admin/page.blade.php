<div>
    @include($view)
    @if ($status)<div id="toast" role="status" wire:key="toast-{{ md5($status.microtime()) }}" x-data x-init="setTimeout(() => { $el.hidden = true; $wire.set('status', '', false) }, 5000)">{{ $status }}</div>@endif
</div>
