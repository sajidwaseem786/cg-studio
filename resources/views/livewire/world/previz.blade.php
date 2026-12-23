{{-- 3D World & Action Previz — the V1.23 prototype screen ("w29"); the interactive part runs in resources/js/world.js. --}}
<div>
    <div class="pagehead">
        <div>
            <div class="eyebrow">PRE-PRODUCTION / ACTION PREVISUALIZATION</div>
            <h1>3D World &amp; Action Previz</h1>
            <p>Scout the world. Block the action. Record the camera. Reuse the references.</p>
        </div>
    </div>
    <x-cgux-bar />
    @if ($payload)
        <section class="w29" wire:ignore wire:key="w29-{{ $currentShot->id }}" x-data x-init="window.cgWorld($el, $wire, @js($payload))"></section>
        @include('livewire.writing.partials.cues', ['cues' => \App\Models\ProductionCue::forShot($currentShot, 'blocking'), 'title' => 'Blocking notes for this shot', 'kind' => 'blocking'])
    @else
        <div class="panel">
            <h3>No shots yet</h3>
            <p class="muted">The previz works shot by shot. Create the shots first in the Scene Workspace.</p>
            <a href="{{ $shotsUrl }}" wire:navigate class="btn primary">Open Scene Workspace</a>
        </div>
    @endif
    @php
        $shotScenes = $project->shots()->pluck('scene_number')->unique()->all();
        $unplaced = \App\Models\ProductionCue::where('project_id', $project->id)->where('department', 'blocking')->whereNull('shot_id')
            ->whereNotIn('scene_number', $shotScenes)->orderBy('scene_number')->orderBy('id')->get();
    @endphp
    @include('livewire.writing.partials.cues', ['cues' => $unplaced, 'title' => 'Blocking notes for scenes without shots yet', 'kind' => 'blocking-unplaced'])
</div>
