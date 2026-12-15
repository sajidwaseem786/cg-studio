{{-- V1.40 UX amendment: Universal Preset Manager inside the preset drawer (prototype section.v32 "v32-manager-<route>"). --}}
<section class="v32 cgux-manager" id="v32-manager-{{ $ws['route'] }}" data-cgux-workspace="{{ $ws['key'] }}">
    <div class="v32-row">
        <div class="v32-grow">
            <small>V1.40 / UNIVERSAL PRESET MANAGER</small>
            <h2>Apply an existing preset</h2>
            <small>{{ $context }}</small>
        </div>
        <a class="btn" href="{{ route('presets.index') }}" wire:navigate>{{ $quick ? '＋ Open Universal Preset Settings' : '＋ Create custom in Preset Settings' }}</a>
    </div>
    @if ($quick)
        <p class="v32-muted">Shared preset library · standalone input slots · free application. Project shot data is not imported.</p>
    @endif
    <div class="v32-grid">
        <label>Category
            <select wire:model.live="category" data-cgux-control="category">
                <option value="All">All</option>
                @foreach ($categories as $c)<option value="{{ $c }}">{{ \App\Models\LibraryPreset::CATEGORIES[$c][1] }}</option>@endforeach
            </select>
        </label>
        <label>Library
            <select wire:model.live="library" data-cgux-control="library">
                @foreach ($libraries as $l)<option value="{{ $l }}">{{ $l }}</option>@endforeach
            </select>
        </label>
        <label>Choose preset
            <select wire:model.live="presetId" data-cgux-control="preset">
                <option value="">Choose a preset</option>
                @foreach ($presets as $o)
                    <option value="{{ $o->id }}">{{ $o->name }} · {{ $o->isStandard() ? 'CG Studio' : ($o->user_id === auth()->id() ? 'Personal' : 'Public') }} · {{ $o->field_label }}</option>
                @endforeach
            </select>
        </label>
        <a class="btn" href="{{ route('wiki.index', $p ? ['q' => $p->name] : []) }}" wire:navigate style="justify-self:start;align-self:center;font-size:11px">ⓘ Learn selected preset</a>
        <label>Application mode
            <select wire:model.live="mode" data-cgux-control="mode">
                @foreach (\App\Livewire\Presets\Drawer::MODES as $m)<option value="{{ $m }}">{{ $m }}</option>@endforeach
            </select>
        </label>
    </div>

    @if ($quick && $presets->isNotEmpty())
        <div class="v32-world-cards" aria-label="Visual presets">
            @foreach ($presets->take(24) as $o)
                <div>
                    <button type="button" wire:click="choose({{ $o->id }})" aria-pressed="{{ $p?->id === $o->id ? 'true' : 'false' }}" title="{{ $o->name }}" style="width:100%;padding:4px;{{ $p?->id === $o->id ? 'border-color:#79dfc2' : '' }}">
                        {!! $o->visual() !!}<small style="display:block;overflow-wrap:anywhere">{{ $o->name }}</small>
                    </button>
                </div>
            @endforeach
        </div>
    @elseif ($presets->isEmpty())
        <p class="v32-muted">No {{ $library === 'All' ? '' : $library.' ' }}presets in this category yet.</p>
    @endif

    <div class="v32-row">
        <button type="button" class="v32-primary" wire:click="apply" data-cgux-apply @disabled(! $p)>Apply preset — Free</button>
        <button type="button" data-cgux-undo disabled wire:ignore>↶ Undo application</button>
    </div>

    @if ($p)
        <div class="v32-card">
            <div class="v32-row">
                <div class="v32-thumb">{!! $p->visual() !!}</div>
                <div class="v32-grow">
                    <h3>{{ $p->name }}</h3>
                    <small>{{ \App\Models\LibraryPreset::CATEGORIES[$p->category][1] ?? $p->category }} · {{ $p->field_label }} · {{ $p->isStandard() ? 'CG Studio' : ($p->user_id === auth()->id() ? 'Personal' : 'Public') }}</small>
                </div>
                @if ($models)<button type="button" wire:click="$toggle('gear')" aria-expanded="{{ $gear ? 'true' : 'false' }}">⚙ AI model</button>@endif
            </div>
            <p style="clear:both">{{ $p->value }}</p>
            @if ($mode === 'Selective')
                <fieldset style="border:0;padding:0;margin:0">
                    <legend class="v32-muted">Apply to these inputs</legend>
                    @forelse ($targets as $t)
                        <label><input type="checkbox" wire:model.live="chosen" value="{{ $t['key'] }}" data-cgux-parameter> {{ $t['label'] }}</label>
                    @empty
                        <p class="v32-warn">No input on this screen accepts presets.</p>
                    @endforelse
                </fieldset>
            @elseif ($mapping)
                <p class="v32-status">Automatic input mapping · {{ collect($mapping)->pluck('label')->implode(', ') }}</p>
            @else
                <p class="v32-warn">This screen has no input that accepts “{{ $p->field_label }}” presets. Use Selective to choose an input.</p>
            @endif
        </div>
    @elseif ($models)
        <div class="v32-row"><button type="button" wire:click="$toggle('gear')" aria-expanded="{{ $gear ? 'true' : 'false' }}">⚙ AI model</button></div>
    @endif

    @if ($models && $gear)
        <div class="v32-models">
            <small>AI Generation Presets · {{ \App\Support\AiCatalogue::task($ws['task'])[1] ?? $ws['task'] }} · estimate only, the quote is confirmed on the page</small>
            @foreach ($models as $id => $m)
                <button type="button" wire:click="pickModel(@js($id))">{{ $m['name'] ?? $id }} · {{ \App\Support\AiCatalogue::price($m) }}{{ $id === $model ? ' ✓' : '' }}</button>
            @endforeach
            <a class="btn" href="{{ route('presets.ai') }}" wire:navigate>Open AI Generation Presets</a>
        </div>
    @endif

    <p class="v32-muted" role="status" data-cgux-status>{{ $status }}</p>
    <small>Manual preset creation and application are free. AI assistance and generation require a confirmed quote.</small>
</section>
