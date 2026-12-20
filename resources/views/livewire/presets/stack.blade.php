<aside class="sb-reference cg142-stack" aria-labelledby="stack-h-{{ $shot->id }}">
    <span class="eyebrow" id="stack-h-{{ $shot->id }}">PRESETS FOR THIS SHOT</span>
    @if ($notice)<p class="note small-text" role="status">{{ $notice }}</p>@endif
    @if ($error)<p class="error small-text" role="alert">{{ $error }}</p>@endif
    <label class="field">Level
        <select wire:model.live="level">
            <option value="shot">This shot</option><option value="scene">Scene {{ $shot->scene_number }}</option>
            @if ($shot->storyboard_id)<option value="sequence">Sequence</option>@endif<option value="project">Whole project</option>
        </select></label>
    <div class="cg142-tags" aria-label="Presets applied at this level">
        @forelse ($assigned as $a)
            <span class="cg142-tag" wire:key="pa-{{ $a->id }}">{{ $a->preset?->name ?? \App\Services\Presets\PresetResolver::compile($a->values) }}
                @unless ($a->locked)<button type="button" wire:click="remove({{ $a->id }})" aria-label="Remove {{ $a->preset?->name ?? 'manual value' }}" title="Remove">✕</button>@else<span title="Protected">🔒</span>@endunless</span>
        @empty <small class="muted">No preset at this level — values are inherited.</small> @endforelse
    </div>
    <label class="field">Add a preset<input type="search" wire:model.live.debounce.300ms="search" placeholder="Search presets (e.g. dolly, warm)" aria-label="Search presets"></label>
    @foreach ($results as $p)
        <div class="row between small-text" wire:key="pr-{{ $p->id }}"><span>{{ $p->name }} <small class="muted">{{ $p->field_label }}</small></span>
            <button type="button" class="small" wire:click="add({{ $p->id }})" @disabled(in_array($p->id, $assignedIds, true)) aria-label="Add preset {{ $p->name }}">＋</button></div>
    @endforeach

    @if ($conflict)
        <div class="cg142-conflict" role="alertdialog" aria-label="Preset conflict">
            <b>“{{ $conflict['name'] }}” disagrees with a preset already here</b>
            @foreach ($conflict['items'] as $c)
                <fieldset class="small-text"><legend>{{ ucfirst(str_replace(['.', '_'], ' ', $c['property'])) }}</legend>
                    <label class="row"><input type="radio" wire:model="conflict.choices.{{ $c['property'] }}" value="current"> Keep: {{ $c['current'] }}</label>
                    <label class="row"><input type="radio" wire:model="conflict.choices.{{ $c['property'] }}" value="incoming"> Use: {{ $c['incoming'] }}</label></fieldset>
            @endforeach
            <small class="muted">Settings that do not conflict are applied in every case.</small>
            <div class="row wrap">
                <button type="button" class="small" wire:click="resolve('keep')">Keep existing</button>
                <button type="button" class="small" wire:click="resolve('incoming')">Use incoming</button>
                <button type="button" class="small primary" wire:click="resolve('select')">Apply my selection</button>
                <button type="button" class="small" wire:click="resolve('cancel')">Cancel</button>
            </div>
        </div>
    @endif

    <details><summary class="small-text">Smart sliders (manual, free)</summary>
        @foreach (config('v1412.smart_sliders') as $k => $s)
            <label class="field cg142-slider">{{ $s['label'] }} <output>{{ $s['steps'][($sliders[$k] ?? $s['default']) - 1] }}</output>
                <input type="range" min="1" max="{{ count($s['steps']) }}" step="1" wire:model.live.debounce.400ms="sliders.{{ $k }}" list="sl-{{ $k }}"
                    aria-valuetext="{{ $s['steps'][($sliders[$k] ?? $s['default']) - 1] }}">
                <small class="muted">{{ implode(' · ', $s['steps']) }} — precise value {{ $s['values'][($sliders[$k] ?? $s['default']) - 1] }}{{ $s['unit'] }}</small></label>
        @endforeach
    </details>
    <button type="button" class="small" wire:click="resetLevel" wire:confirm="Remove the unlocked presets at this level and use the inherited settings?">↺ Reset to inherited</button>

    <details open><summary class="small-text">Compiled instruction</summary>
        @if ($eff['conflicts'])<p class="cg142-warn small-text">! {{ count($eff['conflicts']) }} unresolved conflict(s): {{ collect($eff['conflicts'])->pluck('property')->implode(', ') }}</p>@endif
        <p class="small-text">{{ $compiled ?: '—' }}</p>
        <table class="cg142-table small-text"><tbody>
            @foreach ($eff['values'] as $prop => $v)
                <tr><td>{{ $prop }}</td><td>{{ is_array($v) ? implode(', ', $v) : $v }}</td><td><small class="muted">{{ \Illuminate\Support\Str::before($eff['provenance'][$prop] ?? '', '@') }}</small></td></tr>
            @endforeach
        </tbody></table>
    </details>
</aside>
