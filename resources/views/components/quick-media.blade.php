@props(['asset' => null, 'n' => 1, 'controls' => true, 'art' => null])
{{-- A creation's current file (image / video / audio), or the prototype artwork when there is none yet. --}}
@php $v = $asset?->currentVersion; $src = $v ? route('assets.file', $v) : null; @endphp
@if ($src && $asset->type === 'image')
    <img src="{{ $src }}" alt="{{ $asset->title }}" loading="lazy" style="width:100%;aspect-ratio:12/7;object-fit:cover;border-radius:6px;display:block">
@elseif ($src && $asset->type === 'video')
    <video src="{{ $src }}" @if ($controls) controls @else muted @endif preload="metadata" style="width:100%;aspect-ratio:12/7;object-fit:cover;border-radius:6px;display:block;background:#0a111b"></video>
@elseif ($src && $asset->type === 'audio')
    <x-quick-art :n="$n" :art="$art" /><audio src="{{ $src }}" controls preload="none" style="width:100%;margin-top:6px"></audio>
@else
    <x-quick-art :n="$n" :art="$art" />
@endif
