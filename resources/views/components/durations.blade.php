@props(['cfg' => null, 'value' => 5, 'action' => 'pickDuration'])
{{-- V1.41 AM-015: 5 / 10 / 15 / 20 / 25 / 30 seconds. Choices the selected model cannot make are disabled with
     the reason; nothing is segmented automatically. Changing the duration refreshes the coin quote. --}}
@php $ok = array_map('intval', $cfg['durations'] ?? []); @endphp
<div class="v141-durations" role="group" aria-label="Duration">
    @foreach (config('cgstudio.quick.durations', [5, 10, 15, 20, 25, 30]) as $d)
        @php $can = in_array($d, $ok, true); @endphp
        <button type="button" aria-pressed="{{ (int) $value === $d ? 'true' : 'false' }}" @disabled(! $can)
            title="{{ $can ? $d.' seconds' : ($cfg['label'] ?? 'This model').' cannot make '.$d.' s (supported: '.($ok ? implode(', ', $ok).' s' : 'none').'). Clips are never split automatically.' }}"
            wire:click="{{ $action }}({{ $d }})">{{ $d }} s</button>
    @endforeach
</div>
@if ($cfg && ! array_intersect($ok, config('cgstudio.quick.durations', [5, 10, 15, 20, 25, 30])))
    <small class="note">{{ $cfg['label'] }} supports {{ implode(', ', $ok) }} s only, which is not one of the 5-second choices. Choose another model.</small>
@endif
