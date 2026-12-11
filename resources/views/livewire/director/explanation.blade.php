{{-- Scene Explanation — V1.40 route scene-explanation (v27 markup). --}}
<div>
    <x-pagehead title="Scene Explanation" lead="Explain creative intent at sequence, scene, action, shot or asset level." eyebrow="CG STUDIO / V1.40" badge="Director workspace" />
    <div class="v27" id="v27-explanation">
        @if ($notice)<p class="v27hint" role="status">ⓘ {{ $notice }}</p>@endif
        <div class="v27panel">
            <div class="v27row"><span class="v27tag">DIRECTOR WORKSPACE</span><span class="grow"></span><a class="btn" href="{{ route('shots.index', $project) }}" wire:navigate>Scene Workspace</a></div>
            <h2>Scene Explanation</h2>
            <p class="v27hint">ⓘ Describe why the scene or action matters, how it should feel, and what collaborators need to understand. Private narrative notes never enter a brief automatically.</p>
            @if ($scenes->isEmpty())
                <p class="v27hint">ⓘ No scenes yet. Approve a screenplay breakdown in <a href="{{ route('screenplay.index', $project) }}" wire:navigate>Screenplay &amp; Analysis</a> first.</p>
            @endif
            @include('livewire.director.partials.scope-selector')
            <label>Creation method<select wire:model.live="mode">@foreach (\App\Models\SceneExplanation::MODES as $m)<option>{{ $m }}</option>@endforeach</select></label>
            <label>Scene Explanation Notes<textarea id="v27-exp-notes" rows="6" wire:model="notes" maxlength="20000"></textarea></label>
            <small>Manual writing and editing are free. AI assistance uses a quoted number of coins; local demo suggestions are not a live AI result.</small>
            <div class="v27row">
                <button type="button" wire:click="saveDraft">Save draft</button>
                @if ($mode !== 'Manual')
                    <button type="button" wire:click="$set('quoting', true)">Generate / refine with AI · 5<x-coin /> demo</button>
                @endif
                <button type="button" class="primary" wire:click="approve">Approve explanation</button>
            </div>
            @if ($quoting)
                <div class="v27panel" role="dialog" aria-label="Quote">
                    <b>Quote · Scene explanation assistance</b>
                    <p>5<x-coin /> from your local ledger. This produces a local template suggestion, not a live AI result.</p>
                    <div class="v27row"><button type="button" class="primary" wire:click="confirmSuggestion">Confirm · 5 coins</button><button type="button" wire:click="$set('quoting', false)">Cancel</button></div>
                </div>
            @endif
            <label>Private Director Notes<textarea id="v27-private" rows="3" wire:model="private" maxlength="10000"></textarea></label>
            <small>Private notes are saved with the draft, never copied into the production brief.</small>
            @if ($parent?->approved)
                <div class="v27hint">Approved parent scene explanation (director review only): {{ $parent->approved['text'] }}</div>
            @endif
        </div>
        <div class="v27panel">
            <h3>Approval &amp; version history</h3>
            @if ($r?->approved)
                <span class="v27tag">Approved v{{ $r->approved['v'] }}</span><p style="white-space:pre-wrap">{{ $r->approved['text'] }}</p>
            @else
                <p>No approved explanation for this scope yet.</p>
            @endif
            @foreach ($r?->versions ?? [] as $v)
                <div class="v27list"><div>Version {{ $v['v'] }} · {{ $v['at'] }} · {{ $v['mode'] }}</div></div>
            @endforeach
            <a class="btn" href="{{ route('protection.index', [$project, 'scene' => $scene, 'scope' => $scope, 'target' => $target]) }}" wire:navigate>Prepare departmental briefs</a>
        </div>
    </div>
</div>
