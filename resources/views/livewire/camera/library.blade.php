{{-- Camera movements — V1.40 route camera-library. Card artwork and animation are the prototype's, verbatim (catalog.html). --}}
<div>
    <div class="pagehead">
        <div><div class="eyebrow">CAMERA DIRECTOR</div><h1>Camera movements</h1><p>Explore 66 animated movement references and custom path intent. Browsing is free.</p></div>
        @if ($target)<a class="btn" href="{{ route('shots.show', [$p, $target, 'tab' => 'camera']) }}" wire:navigate>Back to Director Vision</a>@endif
    </div>
    <aside class="cg25-pageguide" aria-label="How it works"><span class="cg25-i" aria-hidden="true">i</span><div><strong>How it works</strong><p>Browse camera movements and play their schematic previews before selecting a shot direction. These animations explain movement intent; the selected AI model determines how accurately it can be reproduced.</p></div></aside>
    <div class="panel">
        <label class="field">Selected AI model<select wire:model="model">@foreach ($models as $id => $m)<option value="{{ $id }}">{{ $m['label'] ?? $id }}</option>@endforeach</select></label>
        <label class="field">Generation task<select wire:model="task"><option value="video">AI video</option><option value="image">AI image</option></select></label>
        <label class="field">Apply to shot
            <select wire:model.live="shot">
                <option value="">{{ $p ? 'Choose a shot' : 'Open a project first' }}</option>
                @foreach ($shots as $s)<option value="{{ $s->id }}">{{ $s->code() }} · {{ \Illuminate\Support\Str::limit($s->purpose ?: $s->action, 40) }}</option>@endforeach
            </select>
        </label>
        <p class="muted">Choose a movement for the selected shot. Camera-control support per model is not verified yet, so every movement stays selectable; Learn and Play preview are always available.</p>
        @if ($status)<p class="note" role="status">{{ $status }}</p>@endif
        @if ($target)<small class="muted">Current: {{ \App\Models\StoryboardPanel::MOVEMENTS[$target->movement] ?? '—' }}</small>@endif
    </div>
    <div wire:ignore x-data
        @click="
            const play = $event.target.closest('.cam-play');
            if (play) { const card = play.closest('.cam-card'); const on = card.classList.toggle('play'); play.setAttribute('aria-pressed', on); play.textContent = on ? 'Stop preview' : 'Play preview'; return; }
            const mv = $event.target.closest('.cg12-move');
            if (mv) { $wire.useMovement(mv.dataset.movement); }
        ">
        {!! $catalog !!}
    </div>
</div>
