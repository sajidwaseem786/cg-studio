{{-- My creations (page-library). --}}
<div>
    @include('livewire.quick.partials.head', ['h' => 'My creations', 'lead' => 'Browse your generation results and saved assets.',
        'action' => '<a class="btn" href="'.route('quick.index').'" wire:navigate>New creation</a>',
        'guide' => 'Review saved standalone creations and their available versions. Open an item to inspect or reuse it; approving or rejecting is always your decision.'])
    <div class="toolbar">
        <a @class(['btn', 'primary' => $kind === '']) href="{{ route('quick.library') }}" wire:navigate>All</a>
        @foreach (\App\Models\QuickCreation::KINDS as $k => [$icon, $l])<a @class(['btn', 'primary' => $kind === $k]) href="{{ route('quick.library', ['kind' => $k]) }}" wire:navigate>{{ $icon }} {{ $l }}</a>@endforeach
    </div>
    @if ($item)
        <div class="resultcard" @if ($item->status === 'generating') wire:poll.5s @endif>
            <h4>{{ $item->code() }} · {{ $item->title }}</h4>
            <x-quick-media :asset="in_array($item->status, ['generating', 'failed', 'cancelled'], true) ? null : $item->asset" :n="1" />
            <p><span class="tag">{{ \App\Models\QuickCreation::STATUSES[$item->status] ?? $item->status }}</span>
                @if ($item->data['model'] ?? null)<span class="tag">{{ $item->data['model'] }}</span>@endif
                @if (isset($item->data['estimate']))<span class="tag">est. ${{ number_format((float) $item->data['estimate'], 4) }}</span>@endif
                @if ($item->asset)<span class="tag">{{ $item->asset->versions->count() }} {{ \Illuminate\Support\Str::plural('version', $item->asset->versions->count()) }}</span>@endif</p>
            @if ($item->status === 'failed')<p class="note">{{ $item->generation?->error ?: 'The provider request failed. Nothing was saved.' }}</p>@endif
            @if ($item->data['prompt'] ?? null)<p class="muted">{{ \Illuminate\Support\Str::limit($item->data['prompt'], 400) }}</p>@endif
            @if (in_array($item->kind, ['character', 'environment'], true))
                <p class="muted">{{ count($item->versions()) }} saved {{ \Illuminate\Support\Str::plural('version', count($item->versions())) }}.</p>
            @endif
            <div class="toolbar">
                @if (in_array($item->status, ['pending', 'uploaded', 'rejected', 'approved'], true) && $item->asset && ! in_array($item->kind, ['character', 'environment'], true))
                    @if ($item->status !== 'approved')<button type="button" class="primary" wire:click="review({{ $item->id }}, 'approved')">Approve</button>@endif
                    @if ($item->status !== 'rejected')<button type="button" wire:click="review({{ $item->id }}, 'rejected')">Reject</button>@endif
                @endif
                @if ($item->asset?->type === 'image' && ! in_array($item->status, ['rejected', 'failed'], true))
                    <a class="btn" href="{{ route('quick.video', ['start' => $item->asset_id]) }}" wire:navigate>Use as start frame</a>
                    <a class="btn" href="{{ route('quick.image', ['ref' => [$item->asset_id]]) }}" wire:navigate>Use as image reference</a>
                    <a class="btn" href="{{ route('quick.performance', ['target' => $item->asset_id]) }}" wire:navigate>Use as performance target</a>
                @endif
                @if ($item->kind === 'character')<a class="btn" href="{{ route('quick.character', ['id' => $item->id]) }}" wire:navigate>Open character</a>@endif
                @if ($item->kind === 'environment')<a class="btn" href="{{ route('quick.environment', ['id' => $item->id]) }}" wire:navigate>Open location</a>@endif
                @if ($item->asset?->currentVersion)<a class="btn" href="{{ route('assets.file', $item->asset->currentVersion) }}" download>Download</a>@endif
                <button type="button" disabled title="Project import is not available yet">Import to a project · Coming soon</button>
                <button type="button" wire:click="show(null)">Close</button>
            </div>
        </div>
    @endif
    <div class="tiles" id="creationlist" @if ($items->contains('status', 'generating')) wire:poll.5s @endif>
        @foreach ($items as $i => $c)
            <div class="library-card">
                <x-quick-media :asset="in_array($c->status, ['generating', 'failed', 'cancelled'], true) ? null : $c->asset" :n="($i % 6) + 1" :controls="false" />
                <b>{{ $c->code() }}</b>
                <small>{{ \Illuminate\Support\Str::limit($c->title, 60) }} · {{ \App\Models\QuickCreation::STATUSES[$c->status] ?? $c->status }}@if (isset($c->data['estimate'])) · est. {{ \App\Services\Voice\VoiceStudio::coins((float) $c->data['estimate']) }} coins @endif</small>
                <button type="button" wire:click="show({{ $c->id }})">Open</button>
            </div>
        @endforeach
    </div>
    @if ($items->isEmpty())<div class="panel" id="emptylibrary">No creations yet. Try Image Creation or Video Creation.</div>@endif
</div>
