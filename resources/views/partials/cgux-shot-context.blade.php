{{-- V1.40 UX amendment: "Assign to production" on Final Shot Image (20) / Final Video (22): the shot context, read-only. --}}
<x-cgux-assign hint="Current shot context" help="Shot assignment follows the selected production shot. Change it in the shot navigator. Image and video links are reference associations, not automatic replacements.">
    <div class="c14grid" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:10px">
        <label class="field">Project<input type="text" value="{{ $project->title }}" readonly aria-readonly="true"></label>
        <label class="field">Assigned shot<input type="text" value="{{ $shot->scene_number ? 'Scene '.$shot->scene_number.' / ' : '' }}{{ $shot->code() }}" readonly aria-readonly="true"></label>
        <label class="field">Assigned characters<input type="text" value="{{ collect($shot->characters ?? [])->filter()->implode(', ') ?: 'None' }}" readonly aria-readonly="true"></label>
        <label class="field">Location<input type="text" value="{{ $shot->location ?: '—' }}" readonly aria-readonly="true"></label>
    </div>
    <a class="btn" href="{{ route('shots.show', [$project, $shot]) }}" wire:navigate style="margin-top:8px">Open shot details</a>
</x-cgux-assign>
