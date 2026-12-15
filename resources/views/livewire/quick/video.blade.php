{{-- Route 04 — Video Creation (page-04). --}}
<div>
    @include('livewire.quick.partials.head', ['h' => 'Video Creation', 'lead' => 'Create motion from approved or standalone images',
        'guide' => 'Select the video creation mode and its required references. A model may support different durations and camera controls. Review the quote before starting a generation.'])
    @php $startA = $start ? $images->firstWhere('asset_id', $start)?->asset : null; $endA = $end ? $images->firstWhere('asset_id', $end)?->asset : null; @endphp
    <div class="studio-screen">
        <div class="split">
            <div>
                <div class="panel">
                    <h4>Motion workspace</h4>
                    @php $last = $results->firstWhere('status', '!=', 'generating'); @endphp
                    <x-quick-media :asset="$last?->asset" :n="1" />
                    <div class="tiles">
                        <button aria-pressed="{{ $slot === 'start' ? 'true' : 'false' }}" @class(['tile', 'pick', 'selected' => $slot === 'start']) type="button" wire:click="$set('slot', 'start')"><x-quick-media :asset="$startA" :n="1" :controls="false" art="frame.start" /><span>Start frame</span><small>Visual reference · {{ $startA ? 'Chosen' : 'Required' }}</small></button>
                        <button aria-pressed="{{ $slot === 'end' ? 'true' : 'false' }}" @class(['tile', 'pick', 'selected' => $slot === 'end']) type="button" wire:click="$set('slot', 'end')"><x-quick-media :asset="$endA" :n="2" :controls="false" art="frame.end" /><span>End frame</span><small>Visual reference · {{ $endA ? 'Chosen' : (($cfg['adapter'] ?? '') === 'veo' ? 'Required for Veo' : 'Optional') }}</small></button>
                    </div>
                    @if ($end)<button type="button" wire:click="clearEnd">Remove end frame</button>@endif
                    <label class="field">Describe the motion<textarea rows="2" wire:model.blur="prompt" maxlength="2000" placeholder="She lifts the lantern and turns toward the sea"></textarea></label>
                </div>
                @include('livewire.quick.partials.picker', ['title' => 'Choose the '.($slot === 'end' ? 'end' : 'start').' frame', 'action' => 'pickFrame', 'upload' => 'uploadFrame', 'selected' => array_filter([$start, $end]), 'open' => ! $start])
            </div>
            <div>
                <div class="panel">
                    <h4>Motion settings</h4>
                    <label class="field">Duration<select wire:model.live="duration">@foreach ($cfg['durations'] ?? [5] as $d)<option value="{{ $d }}">{{ $d }} s</option>@endforeach</select></label>
                    <div class="tiles">
                        @foreach (array_keys(\App\Services\Quick\QuickStudio::MOTIONS) as $m)
                            <button aria-pressed="{{ $motion === $m ? 'true' : 'false' }}" @class(['tile', 'pick', 'selected' => $motion === $m]) type="button" wire:click="pickMotion('{{ $m }}')"><x-quick-art :n="$loop->iteration" :art="'motion.'.$m" /><span>{{ $m }}</span><small>Visual reference · {{ $motion === $m ? 'Selected' : 'Select' }}</small></button>
                        @endforeach
                    </div>
                    <span class="tag">Quote: {{ $quote === null ? '—' : \App\Services\Voice\VoiceStudio::coins($quote) }} coins</span>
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
                <p class="muted">{{ $cfg['help'] ?? '' }} Camera movement is requested in words; the model decides how accurately it follows it.</p>
            </div>
        </div>
        @include('livewire.quick.partials.results', ['what' => 'videos'])
    </div>
    @include('livewire.quick.partials.assign')
</div>
