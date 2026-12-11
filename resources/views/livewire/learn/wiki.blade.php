{{-- CG Studio Mini Wiki — V1.40 route wiki (cg35 / v35 learning panel). --}}
<div>
    <x-pagehead title="CG Studio Mini Wiki" lead="Quick visual-first guides. Learn a tool and return to your work." eyebrow="LEARN / MINI WIKI" badge="Free learning" />
    <section id="v35-wiki" class="cg35">
        <div class="v35-panel">
            <div class="v35-kicker">LEARN / MINI WIKI</div>
            <h2>Learn as you create</h2>
            <p>Search for a professional term or a creative preset. Standard learning is free.</p>
            <div class="v27two">
                <label>Learning language
                    <select aria-describedby="wiki-lang-note"><option selected>English</option><option disabled>Français — not translated yet</option><option disabled>Kreyòl ayisyen — not translated yet</option><option disabled>Español — not translated yet</option></select>
                </label>
                <label>Category<select wire:model.live="category"><option value="">All categories</option>@foreach ($categories as $c)<option value="{{ $c }}">{{ \Illuminate\Support\Str::ucfirst(str_replace('-', ' ', $c)) }}</option>@endforeach</select></label>
            </div>
            <label>Search presets and terminology<input type="search" wire:model.live.debounce.300ms="search" placeholder="Dolly, close-up, light…"></label>
            <p id="wiki-lang-note">{{ number_format($total) }} matching entries{{ $total > 40 ? ' · first 40 shown' : '' }}. Learning text is in English; translations will be added after review.</p>

            @if ($entry)
                <div class="v35-panel" style="margin:12px 0" role="region" aria-label="{{ $entry->name }}">
                    <div style="display:grid;grid-template-columns:minmax(0,320px) minmax(0,1fr);gap:16px;align-items:start">
                        <div class="wiki-art" style="border-radius:8px;overflow:hidden">{!! $entry->safeSvg() !!}</div>
                        <div>
                            <div class="v35-kicker">{{ $entry->categoryLabel() }} · {{ $entry->status }}</div>
                            <h2 style="margin:4px 0">{{ $entry->name }}</h2>
                            <p>{{ $entry->definition ?: 'Definition pending review — this catalogue entry has no approved learning text yet.' }}</p>@if ($entry->definition_source === 'studio')<small class="v27tag">Studio glossary — pending client review</small>@endif
                            @if ($entry->instructions)<h3>How to use it</h3><p>{{ $entry->instructions }}</p>@endif
                            @if ($presets->isNotEmpty())
                                <p><b>Matching presets:</b>
                                    @foreach ($presets as $pr)<a class="btn small" href="{{ route('presets.index', ['category' => $pr->category, 'q' => $pr->name]) }}" wire:navigate>{{ $pr->field_label }} · {{ $pr->name }}</a> @endforeach
                                </p>
                            @endif
                            <small class="muted">Used in {{ $fields->count() }} field{{ $fields->count() === 1 ? '' : 's' }} · catalogue {{ $entry->vc_id }} r{{ $entry->revision }}</small>
                            <div class="toolbar" style="margin-top:8px"><button type="button" wire:click="$set('open', '')">Close</button></div>
                        </div>
                    </div>
                </div>
            @endif

            <div class="v35-grid">
                @foreach ($entries as $e)
                    <div class="v35-stat" wire:key="vc-{{ $e->vc_id }}">
                        <div style="border-radius:6px;overflow:hidden;margin-bottom:6px" aria-hidden="true">{!! $e->safeSvg() !!}</div>
                        <b>{{ $e->name }}</b><br><small>{{ $e->categoryLabel() }}</small>
                        <button type="button" wire:click="learn('{{ $e->vc_id }}')">Learn</button>
                    </div>
                @endforeach
            </div>
        </div>
    </section>
</div>
