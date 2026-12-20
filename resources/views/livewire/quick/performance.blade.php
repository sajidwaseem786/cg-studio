{{-- Route 07 — Voice & Human Performance (page-07). --}}
<div>
    @include('livewire.quick.partials.head', ['h' => 'Voice & Human Performance', 'lead' => 'Capture or generate voices and human reference performances',
        'guide' => 'Provide a voice or performance reference only with permission to use it. Keep motion reference clips within 30 seconds; inspect the reference and calibration details before requesting transfer.'])
    @php $targetA = $target ? $images->firstWhere('asset_id', $target)?->asset : null; @endphp
    <div class="studio-screen">
        <div class="split">
            <div>
                <div class="panel" x-data="{ url: null }">
                    <h4>Reference performance</h4>
                    @if ($src)<x-quick-media :asset="$src->asset" :n="4" />@else<x-quick-art :n="4" art="performance.canvas" />@endif
                    <label class="field">Reference video (maximum 30 seconds)<input accept="video/*" class="video-file" type="file" wire:model="upload"
                        @change="const f = $event.target.files[0]; if (url) URL.revokeObjectURL(url); url = f ? URL.createObjectURL(f) : null; $refs.prev.src = url || ''; $refs.prev.hidden = ! url;"></label>
                    <video class="local-preview" controls hidden x-ref="prev" @loadedmetadata="$wire.set('clientSeconds', Math.round($event.target.duration * 100) / 100, false)"></video>
                    <div aria-live="polite" class="file-status">@if ($src)Loaded: {{ $src->title }} · {{ number_format($seconds, 1) }} s · consent recorded {{ \Illuminate\Support\Carbon::parse($src->data['consent_at'] ?? $src->created_at)->format('j M Y') }}@else<span wire:loading wire:target="upload">Uploading…</span><span wire:loading.remove wire:target="upload">No file loaded.</span>@endif</div>
                    @unless ($src)<button type="button" wire:click="loadReference">Load reference</button>@endunless
                </div>
                @include('livewire.quick.partials.picker', ['title' => 'Target image — who should perform', 'action' => 'pickTarget', 'upload' => 'uploadTarget', 'selected' => array_filter([$target]), 'open' => $src && ! $target])
            </div>
            <div>
                <div class="panel">
                    <h4>Performance settings</h4>
                    <label class="field">Take name<input type="text" wire:model.blur="take" maxlength="120"></label>
                    <label class="field">Declared duration (s)<input max="30" min="1" type="number" wire:model.blur="declared"></label>
                    <div class="tiles">
                        @foreach (array_keys(\App\Services\Quick\QuickStudio::PERFORMANCE_PICKS) as $pk)
                            <button aria-pressed="{{ $pick === $pk ? 'true' : 'false' }}" @class(['tile', 'pick', 'selected' => $pick === $pk]) type="button" wire:click="pickMove('{{ $pk }}')"><x-quick-art :n="$loop->iteration" :art="'perf.'.$pk" /><span>{{ $pk }}</span><small>Visual reference · {{ $pick === $pk ? 'Selected' : 'Select' }}</small></button>
                        @endforeach
                    </div>
                    <label class="field">AI model<select wire:model.live="model">@foreach ($models as $id => $m)<option value="{{ $id }}">{{ $m['label'] }}</option>@endforeach</select></label>
                    @if ($cfg)<label class="field">Resolution<select wire:model.live="resolution">@foreach ($cfg['resolutions'] as $r)<option>{{ $r }}</option>@endforeach</select></label><small class="muted">{{ \App\Support\ProviderText::neutral($cfg['help']) }}</small>@endif
                    @if ($targetA)<div class="tag">Target: {{ \Illuminate\Support\Str::limit($targetA->title, 40) }}</div>@endif
                    <label class="check"><input type="checkbox" wire:model.live="consent"> I have consent for this reference.</label>
                    <button class="primary studio-action" type="button" wire:click="openQuote">Request performance transfer</button>
                    @include('livewire.quick.partials.quote', ['label' => 'Performance transfer', 'detail' => ($cfg['label'] ?? $model).' · '.$resolution.' · '.number_format($seconds, 1).' s reference · '.$pick])
                </div>
            </div>
        </div>
        <div class="panel"><h4>Camera calibration</h4><p>Set camera position, lens, height and subject distance to guide your reference.</p><a class="btn" href="{{ route('camera.library') }}" wire:navigate>Open Director Vision</a></div>
        @include('livewire.quick.partials.results', ['what' => 'performance videos'])
    </div>
    @include('livewire.quick.partials.assign')
</div>
