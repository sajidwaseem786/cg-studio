@props(['cfg' => null, 'value' => 'Static', 'action' => 'pickMotion'])
{{-- V1.41 AM-016: camera movement is always chosen visually (animated thumbnail + label + description), from the
     canonical camera catalogue (Camera movements, 66 references). Shown only when the model supports camera motion. --}}
@if ($cfg && empty($cfg['camera_motion']) && isset($cfg['canonical_id']))
    <p class="v141-muted">{{ $cfg['label'] }} does not support camera movement, so movement choices are hidden.</p>
@else
    @php $moves = \App\Services\Quick\QuickStudio::movements(); @endphp
    <div class="v141-motions" role="listbox" aria-label="Camera movement">
        @foreach ($moves as $m)
            <button type="button" role="option" class="v141-motion" aria-pressed="{{ $value === $m['name'] ? 'true' : 'false' }}" aria-selected="{{ $value === $m['name'] ? 'true' : 'false' }}"
                wire:click="{{ $action }}(@js($m['name']))" title="{{ $m['definition'] }}">
                {!! $m['svg'] !!}<span>{{ $m['name'] }}</span><small>{{ \Illuminate\Support\Str::limit($m['definition'], 60) }}</small>
            </button>
        @endforeach
    </div>
    <small class="v141-muted">Compatibility: the movement is requested from the model in words; how exactly it is followed depends on the model. <a href="{{ route('camera.library') }}" wire:navigate>Camera movements</a> · <a href="{{ route('wiki.index', ['q' => 'camera movement']) }}" wire:navigate>Mini Wiki</a></small>
@endif
