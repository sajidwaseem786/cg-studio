{{-- Latest results of this tool; each AI result is a new Pending creation reviewed in My creations. --}}
@if ($results->isNotEmpty())
    <div class="panel" @if ($results->contains('status', 'generating')) wire:poll.5s @endif>
        <div x-data="cgLayout">
        <div class="cg142-layoutbar"><h4>Your latest {{ $what }}</h4>
            <button type="button" x-on:click="toggle()" x-bind:aria-pressed="list ? 'true' : 'false'" x-text="list ? '▦ Show as carousel' : '☰ Show as list'">☰ Show as list</button></div>
        <div class="tiles" x-bind:class="list ? '' : 'cg142-carousel'">
            @foreach ($results as $i => $r)
                <div class="library-card">
                    <x-quick-media :asset="$r->status === 'generating' ? null : $r->asset" :n="($i % 3) + 1" />
                    <b>{{ $r->code() }}</b>
                    <small>{{ \App\Models\QuickCreation::STATUSES[$r->status] ?? $r->status }}@if ($r->status === 'failed' && $r->generation?->error) · {{ \Illuminate\Support\Str::limit(\App\Support\ProviderText::neutral($r->generation->error), 120) }}@endif</small>
                    @if ($r->status !== 'generating' && $r->asset?->type === 'video' && $r->asset->currentVersion)<button type="button" x-on:click="$dispatch('cg-monitor-watch', { url: @js(route('assets.file', $r->asset->currentVersion)), name: @js($r->code()) })">▷ Watch in monitor</button>@endif
                    <a class="btn" href="{{ route('quick.library', ['open' => $r->id]) }}" wire:navigate>Open in My creations</a>
                </div>
            @endforeach
        </div>
        </div>
    </div>
@endif
