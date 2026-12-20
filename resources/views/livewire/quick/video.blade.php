{{-- Route 04 — Video Creation (page-04) · V1.41 AM-001/002/003/009/011/015/016. --}}
<div>
    @include('livewire.quick.partials.head', ['h' => 'Video Creation', 'lead' => 'Create motion from approved or standalone images',
        'guide' => 'Choose or generate the start frame (Input 1) and optional end frame (Input 2), then the duration and camera movement the model supports. Review the coin quote before starting a generation; results appear below for instant review.'])
    @php $startA = $start ? $images->firstWhere('asset_id', $start)?->asset : null; $endA = $end ? $images->firstWhere('asset_id', $end)?->asset : null; @endphp
    <div class="studio-screen">
        <div class="split">
            <div>
                <div class="panel">
                    <h4>Motion workspace</h4>
                    @php $last = $results->firstWhere('status', '!=', 'generating'); @endphp
                    <div class="v141-frame" x-data x-bind:class="$store.cgGuides.classes()"><x-quick-media :asset="$focusQc?->asset ?? $last?->asset" :n="1" /><span class="v141-guides"><i></i></span></div>

                    <h5 style="margin:14px 0 8px">Frame input (inline generation)</h5>
                    <div class="v141-frames">
                        @foreach (['start' => [$startA, 'Start frame', 'Input 1'], 'end' => [$endA, 'End frame', 'Input 2']] as $s => [$asset, $title, $input])
                            <div class="v141-slot" wire:key="slot-{{ $s }}">
                                <h5><span>{{ $title }} <small class="v141-muted">· {{ $input }}</small></span>
                                    <button type="button" aria-pressed="{{ $slot === $s ? 'true' : 'false' }}" wire:click="$set('slot', '{{ $s }}')" title="Choose from library / upload for this frame">{{ $slot === $s ? 'Selecting' : 'Select' }}</button></h5>
                                <button type="button" @class(['tile', 'pick', 'selected' => $slot === $s]) wire:click="$set('slot', '{{ $s }}')" style="width:100%">
                                    <x-quick-media :asset="$asset" :n="$s === 'start' ? 1 : 2" :controls="false" :art="'frame.'.$s" />
                                    <small>{{ $asset ? 'Confirmed · '.\App\Services\Media\MediaNaming::display($asset) : ($s === 'start' ? 'Required' : (($cfg['requires_end_frame'] ?? false) || ($cfg['adapter'] ?? '') === 'veo' ? 'Required for this model' : 'Optional')) }}</small>
                                </button>
                                <div class="row" style="gap:6px;flex-wrap:wrap;margin-top:6px">
                                    <button type="button" x-on:click="$dispatch('open-quick-load', { target: '{{ $s }}', type: 'image' })">⊞ Quick Load</button>
                                    @if ($s === 'end' ? $end : $start)<button type="button" wire:click="{{ $s === 'end' ? 'clearEnd' : 'clearStart' }}">Remove</button>@endif
                                </div>
                                <details style="margin-top:8px" @if ($frameDesc[$s] ?? '') open @endif>
                                    <summary><b>Generate {{ strtolower($title) }}</b> <small class="v141-muted">· own settings & quote</small></summary>
                                    <label class="field">Description<textarea rows="2" maxlength="2000" wire:model.blur="frameDesc.{{ $s }}" placeholder="{{ $s === 'start' ? 'The harbour at dawn, fishing boats in calm water' : 'The same harbour, a fisherman on the pier' }}"></textarea></label>
                                    <div class="row" style="gap:8px;align-items:center;flex-wrap:wrap">
                                        <x-gear :label="$title.' settings'">
                                            <label class="field">Model<select wire:model.live="frameModel.{{ $s }}">@foreach ($imageModels as $id => $m)<option value="{{ $id }}">{{ $m['label'] }}</option>@endforeach</select></label>
                                            <label class="field">Aspect ratio<select wire:model.live="frameAspect.{{ $s }}">@foreach (array_keys(\App\Services\Quick\QuickStudio::ASPECTS) as $a)<option>{{ $a }}</option>@endforeach</select></label>
                                        </x-gear>
                                        <button type="button" class="primary" wire:click="frameQuote('{{ $s }}')">Generate {{ strtolower($title) }}</button>
                                    </div>
                                    @if ($frameQuoting === $s)
                                        <div class="resultcard" role="dialog" aria-label="Review {{ strtolower($title) }}">
                                            <div class="quoteamount">{{ number_format((int) $frameQuoteCoins) }} <x-coin /></div>
                                            <p class="muted">{{ $imageModels[$frameModel[$s]]['label'] ?? '' }} · {{ $frameAspect[$s] }} · one image, submitted once.</p>
                                            <div class="toolbar"><button type="button" wire:click="$set('frameQuoting', null)">Cancel</button>
                                                <button type="button" class="primary" wire:click="frameConfirm" wire:loading.attr="disabled" @disabled(! (\App\Services\Ai\FalClient::configured() || \App\Services\Ai\Providers\RunwareClient::configured()))>Confirm generation</button></div>
                                        </div>
                                    @endif
                                    @foreach ($frameResults[$s] as $fr)
                                        @if ($fr->generation && $fr->status !== 'pending' && $fr->status !== 'approved' && $fr->status !== 'rejected')<x-gen-progress :gen="$fr->generation" />@endif
                                        @if ($fr->asset && ! in_array($fr->status, ['generating', 'failed', 'cancelled'], true))
                                            <div class="row" style="gap:8px;align-items:center;margin-top:6px;flex-wrap:wrap" wire:key="fr-{{ $fr->id }}">
                                                <div style="width:110px"><x-quick-media :asset="$fr->asset" :controls="false" /></div>
                                                <div class="row" style="gap:4px;flex-wrap:wrap">
                                                    <button type="button" class="primary" wire:click="useFrame({{ $fr->id }}, '{{ $s }}')" @disabled(($s === 'start' ? $start : $end) === $fr->asset_id)>{{ ($s === 'start' ? $start : $end) === $fr->asset_id ? 'In use' : 'Use this frame' }}</button>
                                                    @if ($fr->status !== 'rejected')<button type="button" wire:click="reviewItem({{ $fr->id }}, 'rejected')">Reject</button>@endif
                                                    <button type="button" wire:click="frameQuote('{{ $s }}')">Regenerate</button>
                                                    @if ($fr->asset->currentVersion)<a class="btn" href="{{ route('assets.file', $fr->asset->currentVersion) }}" download>⬇</a>@endif
                                                </div>
                                            </div>
                                        @endif
                                    @endforeach
                                </details>
                            </div>
                            @if ($s === 'start')<button type="button" class="swap" wire:click="swap" title="Swap start and end frames" aria-label="Swap start and end frames">⇄</button>@endif
                        @endforeach
                    </div>
                    <label class="field">Describe the motion<textarea rows="2" wire:model.blur="prompt" maxlength="2000" placeholder="She lifts the lantern and turns toward the sea"></textarea></label>
                </div>
                @include('livewire.quick.partials.picker', ['title' => 'Choose the '.($slot === 'end' ? 'end' : 'start').' frame', 'action' => 'pickFrame', 'upload' => 'uploadFrame', 'selected' => array_filter([$start, $end]), 'open' => ! $start, 'ql' => $slot === 'end' ? 'end' : 'start'])
            </div>
            <div>
                <div class="panel">
                    <div class="row between"><h4 style="margin:0">Motion settings</h4>
                        <x-gear label="Video settings">
                            <label class="field">AI model<select wire:model.live="model">@foreach ($models as $id => $m)<option value="{{ $id }}">{{ $m['label'] }}</option>@endforeach</select></label>
                            <p class="v141-muted">{{ \App\Support\ProviderText::neutral($cfg['help'] ?? '') }}</p>
                            <p class="v141-muted">Adjusting settings never starts a generation. Composition guides:</p><x-guides-toggle />
                        </x-gear>
                    </div>
                    <p class="v141-muted" style="margin:8px 0 4px">Duration (max 30 s, no automatic segmentation)</p>
                    <x-durations :cfg="$cfg" :value="$duration" />
                    <p class="v141-muted" style="margin:12px 0 4px">Camera movement · <b>{{ $motion }}</b></p>
                    <x-motion-picker :cfg="$cfg" :value="$motion" />
                    <span class="tag" style="margin-top:10px;display:inline-block">Quote: {{ \App\Support\Coins::label($quote, '—') }}</span>
                    <button class="primary studio-action" type="button" wire:click="openQuote">Generate video</button>
                    @include('livewire.quick.partials.quote', ['label' => 'Video creation', 'detail' => ($cfg['label'] ?? $model).' · '.$duration.' s · '.$motion.' · sound off'])
                </div>
            </div>
        </div>
        <div class="panel camera-short">
            <h4>Camera controls</h4>
            <a class="btn" href="{{ route('camera.library') }}" wire:navigate>Open Director Vision</a>
            <div class="cg12-compact" data-task="video">
                <label class="field">Selected AI model<select wire:model.live="model">@foreach ($models as $id => $m)<option value="{{ $id }}">{{ $m['label'] }}</option>@endforeach</select></label>
                <p class="muted">{{ \App\Support\ProviderText::neutral($cfg['help'] ?? '') }} Camera movement is requested in words; the model decides how accurately it follows it.</p>
            </div>
        </div>
        @include('livewire.quick.partials.review')
    </div>
    @include('livewire.quick.partials.assign')
</div>
