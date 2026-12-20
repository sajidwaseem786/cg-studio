{{-- AI Generation Presets — layout, labels and classes of the V1.23 prototype (ai21 / cg23 / cg24). --}}
<div>
    <x-pagehead title="AI Generation Presets" eyebrow="PRESET SETTINGS / MODEL & COST CATALOGUE" lead="Model-specific generation choices and transparent example prices.">
        <a href="{{ route('presets.index') }}" wire:navigate class="btn">← Creative presets</a>
    </x-pagehead>

    @if (session('status'))
        <div class="note" style="margin:0 0 12px">{{ session('status') }}</div>
    @endif

    <div class="ai21-banner">
        <div>
            <small>PRESET SETTINGS / AI MODELS</small>
            <h2>What would you like to create?</h2>
            <p>Choose a category, select a model and configure the output. CG Studio handles instructions and inherited references.</p>
        </div>
        <span class="ai21-token">Free model browsing</span>
    </div>

    <div class="p20-shell cg23-shell">
        <aside class="p20-side">
            <div class="p20-kicker">CREATE OR IMPROVE</div>
            @foreach ($groups as $key => [$icon, $label])
                <button type="button" wire:click="setGroup('{{ $key }}')" aria-pressed="{{ $group === $key ? 'true' : 'false' }}"><span>{{ $icon }}</span> {{ $label }}</button>
            @endforeach
            <a href="{{ route('presets.index') }}" wire:navigate class="btn" style="text-align:left">← Creative presets</a>
        </aside>

        <section class="p20-panel">
            <div class="p20-toolbar">
                <div style="flex:1">
                    <small class="p20-kicker">01 / CHOOSE WHAT TO DO</small>
                    <h2>{{ $groups[$group][0] }} {{ $groups[$group][1] }}</h2>
                </div>
            </div>

            @if (empty($groups[$group][2]))
                <div class="pm18-empty">No {{ mb_strtolower($groups[$group][1]) }} model is connected in CG Studio yet. Which models to add here is still to confirm.</div>
            @else
                <div class="cg23-tasks">
                    @foreach ($groups[$group][2] as $key => [$icon, $label, $cfg])
                        <button type="button" wire:click="setTask('{{ $key }}')" aria-pressed="{{ $task === $key ? 'true' : 'false' }}">{{ $icon }} {{ $label }}@if (isset($saved[$key])) ✓@endif</button>
                    @endforeach
                </div>

                @if (! $models)
                    <div class="pm18-empty">{{ $taskInfo[1] }}: no model is connected in CG Studio yet — to confirm which model to add.</div>
                @else
                    <div class="cg23-step">
                        <div><small class="p20-kicker">02 / CHOOSE A MODEL</small><h3>Recommended for this task</h3></div>
                        <button type="button" wire:click="useRecommended">✦ Use recommended model</button>
                    </div>
                    <div class="cg24-recommend">
                        <div>
                            <small>✦ CG STUDIO SUGGESTION · NO SEARCH REQUIRED</small><br>
                            <b>{{ $models[$recommended]['label'] ?? $recommended }}</b>
                            <p>{{ \App\Support\ProviderText::neutral($models[$recommended]['help'] ?? 'Connected and tested in CG Studio.') }}</p>
                            <small>Starting recommendation, not a measured quality ranking. Prices are estimates.</small>
                        </div>
                        <div><small>Used in</small><br><b>{{ $taskInfo[4] }}</b></div>
                    </div>
                    <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search model or family…" style="width:100%;margin:12px 0">

                    <div class="ai21-grid">
                        @forelse ($shown as $id => $m)
                            @php $n = crc32($id) % 4; $bg = ['#263e51', '#3b445c', '#2f4a3f', '#5a4140'][$n]; @endphp
                            <button type="button" class="ai21-card" wire:key="m{{ md5($id) }}" wire:click="selectModel(@js($id))" aria-pressed="{{ $model === $id ? 'true' : 'false' }}">
                                <svg viewBox="0 0 240 110" role="img" aria-label="Illustrative {{ $taskInfo[1] }} reference"><rect width="240" height="110" rx="8" fill="{{ $bg }}"/><circle cx="{{ 130 + $n * 12 }}" cy="30" r="16" fill="#ddba8c"/><path d="M0 86L55 37L95 76L155 46L240 88V110H0Z" fill="#172e3b"/><circle cx="110" cy="62" r="9" fill="#d5b498"/><path d="M99 74h22l5 35H94Z" fill="#8ea9b2"/></svg>
                                <small>{{ $id === $recommended ? 'Suggested starting point · ' : '' }}{{ \App\Support\AiCatalogue::maker($id) }}</small>
                                <b>{{ $m['label'] ?? $id }}</b>
                                <small>{{ \App\Support\ProviderText::id($id) }}</small>
                                <strong>◈ {{ \App\Support\AiCatalogue::price($m) }}</strong>
                                <span>{{ $model === $id ? '✓ Selected' : '＋ Select model' }}</span>
                            </button>
                        @empty
                            <p class="p20-muted">No connected model matches “{{ $search }}”.</p>
                        @endforelse
                    </div>

                    @if ($current)
                        <div class="cg23-step"><div><small class="p20-kicker">03 / CONFIGURE & LOAD</small><h3>{{ $current['label'] ?? $model }}</h3>
                            <p class="p20-muted">Creative settings and shot references stay linked. Change only what you need in the creation workspace.</p></div></div>
                        <div class="panel" style="display:flex;gap:16px;align-items:center;flex-wrap:wrap">
                            @if (($current['price_unit'] ?? '') === 'megapixel')
                                <label>Outputs <select wire:model.live="settings.outputs">@foreach ([1, 2, 3, 4] as $o)<option value="{{ $o }}">{{ $o }}</option>@endforeach</select></label>
                            @endif
                            @if (! empty($current['durations']))
                                <label>Duration <select wire:model.live="settings.duration">@foreach ($current['durations'] as $d)<option value="{{ $d }}">{{ $d }} s</option>@endforeach</select></label>
                            @endif
                            <div class="ai21-est" style="margin-left:auto;text-align:right">
                                <b>◈ {{ \App\Support\AiCatalogue::price($current) }}</b><br>
                                <small class="p20-muted">Estimate only · confirmed before each generation · coins arrive with Module 8</small>
                            </div>
                        </div>
                        @error('model')<small class="error">{{ $message }}</small>@enderror
                        <div class="toolbar" style="margin-top:12px">
                            <button type="button" class="primary" wire:click="save">✓ Save model{{ $creationUrl ? ' & open creation' : '' }}</button>
                            @if (isset($saved[$task]))<span class="p20-muted">Saved choice: {{ $models[$saved[$task]]['label'] ?? $saved[$task] }}</span>@endif
                        </div>
                        <p class="p20-muted">Saving only sets the starting model in the creation screen. Nothing is generated and nothing is charged here; AI is used only when you start a generation.</p>
                    @endif
                @endif
            @endif
        </section>
    </div>
</div>
