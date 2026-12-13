{{-- Latest results of this tool; each AI result is a new Pending creation reviewed in My creations. --}}
@if ($results->isNotEmpty())
    <div class="panel" @if ($results->contains('status', 'generating')) wire:poll.5s @endif>
        <h4>Your latest {{ $what }}</h4>
        <div class="tiles">
            @foreach ($results as $i => $r)
                <div class="library-card">
                    <x-quick-media :asset="$r->status === 'generating' ? null : $r->asset" :n="($i % 3) + 1" />
                    <b>{{ $r->code() }}</b>
                    <small>{{ \App\Models\QuickCreation::STATUSES[$r->status] ?? $r->status }}@if ($r->status === 'failed' && $r->generation?->error) · {{ \Illuminate\Support\Str::limit($r->generation->error, 120) }}@endif</small>
                    <a class="btn" href="{{ route('quick.library', ['open' => $r->id]) }}" wire:navigate>Open in My creations</a>
                </div>
            @endforeach
        </div>
    </div>
@endif
