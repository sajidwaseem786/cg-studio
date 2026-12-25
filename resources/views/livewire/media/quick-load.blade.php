{{-- V1.41 AM-009 Quick Load · AM-010 Compare (current environment only) · V1.41.1 Clear + Auto-clear on navigation. --}}
<div x-data x-init="$wire.autoClear = window.cg1411 ? window.cg1411.autoClear() : true" x-on:cg1411-auto.window="$wire.autoClear = $event.detail">
    @if ($open)
        <div class="v141-ql" role="dialog" aria-modal="true" aria-label="Quick Load" wire:keydown.escape="close">
            <div class="box">
                <div class="head">
                    <div>
                        <b>{{ $tab === 'compare' ? 'Before / After comparison' : 'Quick Load' }}</b>
                        <div class="v141-crumbs">{{ \App\Services\Media\TransferService::label($env) }} · current environment only</div>
                    </div>
                    <div class="tabs" role="tablist">
                        <button type="button" role="tab" aria-pressed="{{ $tab === 'load' ? 'true' : 'false' }}" wire:click="$set('tab', 'load')">Quick Load</button>
                        <button type="button" role="tab" aria-pressed="{{ $tab === 'compare' ? 'true' : 'false' }}" wire:click="$set('tab', 'compare')" @disabled(! $afterAsset) title="{{ $afterAsset ? '' : 'Compare needs a current result' }}">Compare</button>
                        {{-- V1.43 AM-045I: the ChatGPT prompt is reachable from Quick Load. --}}
                        <a class="btn" href="{{ $projectId ? route('story.index', $projectId).'?composer=1' : route('quick.index').'?composer=1' }}" data-cg143-ql-entry
                            x-on:click="if (document.querySelector('[data-cg143-composer]')) { $event.preventDefault(); $wire.close(); Livewire.dispatch('open-writing-composer', {tab: 'write'}) }">✦ ChatGPT prompt</a>
                        <button type="button" wire:click="close" aria-label="Close">✕</button>
                    </div>
                </div>

                <div class="v141-filters">
                    <label>Search<input type="search" wire:model.live.debounce.300ms="q" placeholder="Name, pre-name or file"></label>
                    <label>Status<select wire:model.live="status"><option value="">All</option>@foreach (\App\Models\Asset::STATUSES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></label>
                    @if ($models)<label>Model<select wire:model.live="model"><option value="">All models</option>@foreach ($models as $m)<option value="{{ $m }}">{{ \App\Support\ProviderText::model($m) }}</option>@endforeach</select></label>@endif
                    <label>Sort<select wire:model.live="sort"><option value="new">Newest</option><option value="old">Oldest</option><option value="name">Name</option><option value="rating">Rating</option></select></label>
                    <span class="v141-muted">{{ $items->count() }} item(s){{ $items->count() >= 120 ? ' (first 120 — refine the search)' : '' }}</span>
                    <button type="button" wire:click="clear" title="Clears the search, filters and selection only — loaded inputs and media are not changed">Clear Quick Load</button>
                    <label class="v141-muted" style="display:flex;align-items:center;gap:6px;min-width:0"><input type="checkbox" @checked($autoClear) x-on:change="window.cg1411 && window.cg1411.setAutoClear($event.target.checked)"> Auto-clear on navigation</label>
                </div>

                @if ($tab === 'compare')
                    <p class="v141-muted">Select any earlier image as “before”; the current result is “after”. Comparing never changes your input, never replaces media and costs nothing. Scroll to zoom (both sides zoom together).</p>
                    @if ($beforeAsset && $afterAsset)
                        @php $b = route('assets.file', $beforeAsset->currentVersion); $a = route('assets.file', $afterAsset->currentVersion); @endphp
                        <div x-data="cgCompare" x-bind:style="vars()">
                            <div class="row wrap" style="gap:6px;flex-wrap:wrap;margin-bottom:8px">
                                @foreach (['slider' => 'Slider', 'side' => 'Side by side', 'toggle' => 'Toggle'] as $m => $l)<button type="button" x-bind:aria-pressed="mode === '{{ $m }}'" x-on:click="mode = '{{ $m }}'">{{ $l }}</button>@endforeach
                                <button type="button" x-show="mode === 'toggle'" x-on:click="showAfter = !showAfter" x-text="showAfter ? 'Show before' : 'Show after'"></button>
                                <button type="button" x-on:click="zoom = 1">Reset zoom</button>
                                <button type="button" x-on:click="full = !full" x-text="full ? 'Exit fullscreen' : 'Fullscreen'"></button>
                            </div>
                            <div x-show="mode === 'slider'" class="v141-compare" x-bind:class="full && 'fs'" x-ref="stage" x-on:wheel.prevent="wheel($event)"
                                x-on:mousedown="dragging = true; move($event)" x-on:mousemove="move($event)" x-on:mouseup.window="dragging = false"
                                x-on:touchstart="dragging = true; move($event)" x-on:touchmove="move($event)" x-on:touchend="dragging = false">
                                <img src="{{ $b }}" alt="Before"><div class="after"><img src="{{ $a }}" alt="After"></div><span class="handle"></span>
                                <span class="lbl" style="left:8px">Before · {{ \App\Services\Media\MediaNaming::display($beforeAsset) }}</span><span class="lbl" style="right:8px">After · {{ \App\Services\Media\MediaNaming::display($afterAsset) }}</span>
                            </div>
                            <div x-show="mode === 'side'" class="v141-side">
                                <div class="v141-compare" x-on:wheel.prevent="wheel($event)"><img src="{{ $b }}" alt="Before"><span class="lbl" style="left:8px">Before</span></div>
                                <div class="v141-compare" x-on:wheel.prevent="wheel($event)"><img src="{{ $a }}" alt="After"><span class="lbl" style="left:8px">After</span></div>
                            </div>
                            <div x-show="mode === 'toggle'" class="v141-compare" x-on:wheel.prevent="wheel($event)">
                                <img x-show="!showAfter" src="{{ $b }}" alt="Before"><img x-show="showAfter" src="{{ $a }}" alt="After">
                                <span class="lbl" style="left:8px" x-text="showAfter ? 'After' : 'Before'"></span>
                            </div>
                        </div>
                    @else
                        <p class="note">Choose the “before” image below.</p>
                    @endif
                @elseif ($previewAsset)
                    <div class="row wrap" style="gap:12px;align-items:flex-start;margin-bottom:10px">
                        <div style="width:min(360px,100%)" class="v141-frame" x-data x-bind:class="$store.cgGuides.classes()"><x-quick-media :asset="$previewAsset" /><span class="v141-guides"><i></i></span></div>
                        <div><b>{{ \App\Services\Media\MediaNaming::display($previewAsset) }}</b><br><small class="v141-muted">{{ $previewAsset->title }} · {{ $previewAsset->statusLabel() }}</small></div>
                    </div>
                @endif

                @if ($items->isEmpty())
                    <p class="v141-muted">Nothing matches in this environment. Media from other environments must be copied here first (My Creations → Copy / Import).</p>
                @else
                    <div class="v141-grid">
                        @foreach ($items as $it)
                            @php $isSel = in_array($it->id, $picked, true) || $before === $it->id; @endphp
                            <button type="button" @class(['v141-card', 'tile', 'pick', 'sel' => $isSel]) aria-pressed="{{ $isSel ? 'true' : 'false' }}" wire:click="pick({{ $it->id }})" wire:key="ql-{{ $it->id }}" style="text-align:left" @disabled($tab === 'compare' && $it->id === $after)>
                                <x-quick-media :asset="$it" :controls="false" :n="($it->id % 6) + 1" />
                                <b>{{ \App\Services\Media\MediaNaming::display($it) }}</b>
                                <small>{{ \Illuminate\Support\Str::limit($it->title, 40) }} · {{ $it->statusLabel() }}@if ($it->currentVersion?->width) · {{ $it->currentVersion->width }}×{{ $it->currentVersion->height }}@endif{{ $tab === 'compare' && $it->id === $after ? ' · current result' : '' }}</small>
                            </button>
                        @endforeach
                    </div>
                @endif

                <div class="row between" style="margin-top:12px;flex-wrap:wrap;gap:8px">
                    <span class="v141-muted">{{ $multiple ? count($picked).' selected · you can select several' : 'Select one' }}</span>
                    <div class="row" style="gap:8px">
                        <button type="button" wire:click="close">Cancel</button>
                        @if ($tab === 'load')<button type="button" class="primary" wire:click="load" @disabled(! $picked)>Load selected</button>@endif
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>
