<div class="v27two">
    <label>Scene<select wire:model.live="scene">@foreach ($scenes as $x)<option value="{{ $x->id }}">{{ \App\Support\SceneScopes::sceneLabel($x) }}</option>@endforeach</select></label>
    <label>Assignment scope<select wire:model.live="scope">@foreach (\App\Models\SceneExplanation::SCOPES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></label>
</div>
<label>{{ $scope === 'scene' ? 'Selected scene' : 'Specific '.$scope }}
    <select wire:model.live="target">
        @forelse ($targets as [$v, $l])<option value="{{ $v }}">{{ $l }}</option>@empty<option value="">Nothing at this scope</option>@endforelse
    </select>
</label>
