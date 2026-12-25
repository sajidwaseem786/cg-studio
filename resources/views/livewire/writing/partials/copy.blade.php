{{-- V1.43 Copy with manual-selection fallback when clipboard access is denied. Free and local. --}}
<div class="cg143-copy" x-data="{ copied: false, fallback: false }">
    <button type="button" data-cg143-copy
        x-on:click="const t = $refs.src.value;
            if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(t).then(() => { copied = true; fallback = false; setTimeout(() => copied = false, 2500) }).catch(() => { fallback = true; $nextTick(() => { $refs.src.focus(); $refs.src.select() }) }) }
            else { fallback = true; $nextTick(() => { $refs.src.focus(); $refs.src.select() }) }">⧉ Copy prompt</button>
    <span x-show="copied" x-cloak role="status">Copied.</span>
    <div x-show="fallback" x-cloak>
        <p class="cg143-flag" role="alert">Clipboard access is not available. The text below is selected — press Ctrl+C (⌘C on Mac) or long-press to copy.</p>
    </div>
    <textarea x-ref="src" readonly rows="4" x-bind:class="fallback ? '' : 'sr-only'" aria-label="Prompt text to copy" tabindex="-1">{{ $text }}</textarea>
</div>
