{{-- Route 03 — Image Creation (page-03). --}}
<div>
    @include('livewire.quick.partials.head', ['h' => 'Image Creation', 'lead' => 'Generate and refine visual references',
        'guide' => 'Describe the image and select visual references before requesting a generation. Review the model, framing and coin estimate; save a useful result as a reference for later work.'])
    <div class="studio-screen">
        <div class="split">
            <div>
                <div class="panel">
                    <h4>Image canvas</h4>
                    @php $last = $results->firstWhere('status', '!=', 'generating'); @endphp
                    <div class="v141-frame" x-data x-bind:class="$store.cgGuides.classes()"><x-quick-media :asset="$focusQc?->asset ?? $last?->asset" :n="3" /><span class="v141-guides"><i></i></span></div>
                    <label class="field">Describe the image<textarea rows="3" wire:model.blur="prompt" maxlength="2000" placeholder="A lighthouse keeper on a rainy harbour pier at dusk, holding a lantern"></textarea></label>
                    <div class="tiles">
                        @foreach (\App\Services\Quick\QuickStudio::IMAGE_STYLES as $s => $txt)
                            <button aria-pressed="{{ $style === $s ? 'true' : 'false' }}" @class(['tile', 'pick', 'selected' => $style === $s]) type="button" wire:click="pickStyle('{{ $s }}')"><x-quick-art :n="$loop->iteration" :art="'style.'.$s" /><span>{{ $s }}</span><small>Visual reference · {{ $style === $s ? 'Selected' : 'Select' }}</small></button>
                        @endforeach
                    </div>
                </div>
                @include('livewire.quick.partials.picker', ['title' => 'Reference images ('.count($refs).'/'.config('cgstudio.quick.max_references', 3).')', 'action' => 'toggleRef', 'upload' => 'uploadRef', 'selected' => $refs, 'open' => (bool) $refs, 'ql' => 'refs', 'qlMultiple' => true])
            </div>
            <div>
                <div class="panel">
                    <h4>Image controls</h4>
                    <label class="field">Aspect ratio<select wire:model.live="aspect">@foreach (array_keys(\App\Services\Quick\QuickStudio::ASPECTS) as $a)<option>{{ $a }}</option>@endforeach</select></label>
                    <label class="field">Reference strength<input max="100" min="0" type="range" wire:model.live="strength"></label>
                    @if ($refs && ! $usedRefs)<small class="muted">References are used only by FLUX.2 [pro] Edit. Select it under Camera controls to use them.</small>@endif
                    <div class="row" style="gap:8px;flex-wrap:wrap;align-items:center">
                        <span class="tag">Quote: {{ \App\Support\Coins::label($quote, '—') }}</span>
                        <x-gear label="Image settings">
                            <label class="field">AI model<select wire:model.live="model">@foreach ($models as $id => $m)<option value="{{ $id }}">{{ $m['label'] }}</option>@endforeach</select></label>
                            <label class="field">Aspect ratio<select wire:model.live="aspect">@foreach (array_keys(\App\Services\Quick\QuickStudio::ASPECTS) as $a)<option>{{ $a }}</option>@endforeach</select></label>
                            <label class="field">Reference strength<input max="100" min="0" type="range" wire:model.live="strength"></label>
                            <p class="v141-muted">Adjusting settings never starts a generation. Composition guides:</p><x-guides-toggle />
                        </x-gear>
                    </div>
                    <button class="primary studio-action" type="button" wire:click="openQuote">Generate image</button>
                    @include('livewire.quick.partials.quote', ['label' => 'Image creation', 'detail' => ($cfg['label'] ?? $model).' · '.$aspect.' · '.$style.($usedRefs ? ' · '.$usedRefs.' reference image(s)' : '').' · 1 image'])
                </div>
            </div>
        </div>
        <div class="panel camera-short">
            <h4>Camera controls</h4>
            <a class="btn" href="{{ route('camera.library') }}" wire:navigate>Open Director Vision</a>
            <div class="cg12-compact" data-task="image">
                <label class="field">Selected AI model<select wire:model.live="model">@foreach ($models as $id => $m)<option value="{{ $id }}">{{ $m['label'] }}</option>@endforeach</select></label>
                <p class="muted">{{ ! empty($cfg['needs_references']) ? 'Creates the image from your description and your reference images (identity, wardrobe, palette).' : 'Creates the image from your description only.' }} The coin quote updates with the model and the number of reference images. Camera framing is described in the prompt; the model decides how closely it follows it.</p>
            </div>
        </div>
        @include('livewire.quick.partials.review')
    </div>
    @include('livewire.quick.partials.assign')
</div>
