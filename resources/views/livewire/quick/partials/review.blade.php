{{--
    V1.41 AM-001 instant review · AM-002 progress · AM-012 latest media filmstrip (Quick Creation image / video).
    Approve, reject and download act immediately; rejected media is kept and stays selectable. Regenerate always
    opens a fresh quote. Selecting a filmstrip item only changes the preview.
--}}
<div class="panel" id="v141-review">
    <div class="row between" style="flex-wrap:wrap;gap:8px"><h4 style="margin:0">Recent generation · instant review</h4><x-guides-toggle /></div>
    @foreach ($jobs as $job)<x-gen-progress :gen="$job" />@endforeach
    @if ($focusQc && $focusQc->asset)
        @php $fa = $focusQc->asset; $fv = $fa->currentVersion; @endphp
        <div class="v141-review" wire:key="focus-{{ $focusQc->id }}-{{ $focusQc->status }}">
            <div class="v141-frame" x-data x-bind:class="$store.cgGuides.classes()"><x-quick-media :asset="$fa" /><span class="v141-guides"><i></i></span></div>
            <div>
                <b>{{ \App\Services\Media\MediaNaming::display($fa, $fv) }}</b>
                <p class="v141-muted" style="margin:4px 0">{{ \Illuminate\Support\Str::limit($focusQc->title, 90) }}</p>
                <div class="v141-tagrow" style="display:flex;gap:4px;flex-wrap:wrap">
                    <span class="tag">{{ \App\Models\QuickCreation::STATUSES[$focusQc->status] ?? $focusQc->status }}</span>
                    @if ($focusQc->generation?->display_id)<span class="tag v141-mono">{{ $focusQc->generation->display_id }}</span>@endif
                    @if ($fv?->width)<span class="tag">{{ $fv->width }}×{{ $fv->height }}</span>@endif
                    @if ($fv?->duration_seconds)<span class="tag">{{ rtrim(rtrim(number_format((float) $fv->duration_seconds, 1), '0'), '.') }} s</span>@endif
                    @if (isset($focusQc->data['coins']))<span class="tag">{{ number_format((int) $focusQc->data['coins']) }} coins</span>@endif
                </div>
                <div class="v141-actions">
                    @if (! in_array($focusQc->status, ['approved', 'generating', 'failed', 'cancelled', 'draft'], true))<button type="button" class="ok" wire:click="reviewItem({{ $focusQc->id }}, 'approved')">✓ Approve</button>@endif
                    @if (! in_array($focusQc->status, ['rejected', 'generating', 'failed', 'cancelled', 'draft'], true))<button type="button" wire:click="reviewItem({{ $focusQc->id }}, 'rejected')">✕ Reject</button>@endif
                    @if ($fv)<a class="btn" href="{{ route('assets.file', $fv) }}" download>⬇ Download</a>@endif
                    @if (($focusQc->data['source'] ?? '') === 'ai')<button type="button" wire:click="regenerate({{ $focusQc->id }})">↻ Regenerate (new quote)</button>@endif
                    @if ($fa->type === 'image')<button type="button" x-on:click="$dispatch('open-quick-load', { target: 'compare', type: 'image', after: {{ $fa->id }}, tab: 'compare' })">⇆ Compare</button>@endif
                    {{ $actions ?? '' }}
                    <a class="btn" href="{{ route('quick.library', ['open' => $focusQc->id]) }}" wire:navigate>Open in My Creations</a>
                </div>
                <span class="v141-stars" style="margin-top:8px" aria-label="Rating">@for ($i = 1; $i <= 5; $i++)<button type="button" @class(['on' => ($fa->rating ?? 0) >= $i]) wire:click="rate({{ $fa->id }}, {{ $i }})" aria-label="{{ $i }} star{{ $i > 1 ? 's' : '' }}">★</button>@endfor</span>
            </div>
        </div>
    @elseif ($jobs->isEmpty())
        <p class="v141-muted">Your results appear here for instant review.</p>
    @endif

    <h5 style="margin:14px 0 6px">Latest media <small class="v141-muted">· {{ $stripTotal }} item(s)</small></h5>
    <div class="v141-filters">
        <label>Search<input type="search" wire:model.live.debounce.300ms="stripQ" placeholder="Name or file"></label>
        <label>Pre-name<select wire:model.live="stripPrefix"><option value="">All</option>@foreach ($prefixes as $px)<option value="{{ $px }}">{{ $px }}</option>@endforeach</select></label>
        <label>Per page<select wire:model.live="perPage">@foreach (config('cgstudio.media.page_sizes', [8, 12, 24, 48]) as $n)<option value="{{ $n }}">{{ $n }}</option>@endforeach</select></label>
        <a class="v141-muted" href="{{ route('quick.library', ['tab' => 'settings']) }}" wire:navigate>Set my pre-name</a>
    </div>
    <div class="v141-strip" role="list">
        @forelse ($strip as $it)
            <x-media-card role="listitem" :asset="$it->asset" :qc="$it" :selected="$focusQc?->id === $it->id" wire:key="strip-{{ $it->id }}">
                <button type="button" wire:click="focusOn({{ $it->id }})" title="Preview">▶</button>
                @if (! in_array($it->status, ['approved', 'draft'], true))<button type="button" wire:click="reviewItem({{ $it->id }}, 'approved')" title="Approve">✓</button>@endif
                @if (! in_array($it->status, ['rejected', 'draft'], true))<button type="button" wire:click="reviewItem({{ $it->id }}, 'rejected')" title="Reject">✕</button>@endif
                @if ($it->asset->currentVersion)<a class="btn" href="{{ route('assets.file', $it->asset->currentVersion) }}" download title="Download">⬇</a>@endif
            </x-media-card>
        @empty
            <p class="v141-muted">Nothing yet{{ $stripQ || $stripPrefix ? ' for this filter' : '' }}.</p>
        @endforelse
    </div>
    @if ($stripPages > 1)
        <div class="v141-pager" role="navigation" aria-label="Latest media pages">
            <button type="button" wire:click="stripGo(1)" @disabled($stripPage <= 1) aria-label="First page">«</button>
            <button type="button" wire:click="stripGo({{ $stripPage - 1 }})" @disabled($stripPage <= 1) aria-label="Previous page">‹</button>
            <span>Page {{ $stripPage }} of {{ $stripPages }}</span>
            <button type="button" wire:click="stripGo({{ $stripPage + 1 }})" @disabled($stripPage >= $stripPages) aria-label="Next page">›</button>
            <button type="button" wire:click="stripGo({{ $stripPages }})" @disabled($stripPage >= $stripPages) aria-label="Last page">»</button>
        </div>
    @endif
</div>
<livewire:media.quick-load wire:key="quick-load-personal" />
