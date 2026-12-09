<div>
    <x-pagehead title="Project settings" lead="Edit the production baseline, creative presets and project status." :project="$project" />

    @if ($notice)<p class="note" role="status">{{ $notice }}</p>@endif

    <form wire:submit="save">
        <div class="split">
            <div class="panel">
                <h4>Production details</h4>
                <label class="field">Project title<input type="text" wire:model="title" maxlength="150">@error('title')<span class="error">{{ $message }}</span>@enderror</label>
                <label class="field">Project type
                    <select wire:model="type">@foreach (\App\Models\Project::TYPES as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</select>
                </label>
                <label class="field">Estimated duration (minutes)<input type="number" min="1" wire:model="duration_minutes">@error('duration_minutes')<span class="error">{{ $message }}</span>@enderror</label>
                <label class="field">Primary language
                    <select wire:model="primary_language">@foreach (\App\Models\Project::LANGUAGES as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</select>
                </label>
                <label class="field">Project status
                    <select wire:model="status">@foreach (\App\Models\Project::STATUSES as $s)<option value="{{ $s }}">{{ ucfirst($s) }}</option>@endforeach</select>
                </label>
            </div>
            <div class="panel">
                <h4>Technical settings</h4>
                <label class="field">Aspect ratio
                    <select wire:model="aspect_ratio">@foreach (\App\Models\Project::ASPECT_RATIOS as $r)<option value="{{ $r }}">{{ $r }}</option>@endforeach</select>
                </label>
                <label class="field">Frame rate
                    <select wire:model="frame_rate">@foreach (\App\Models\Project::FRAME_RATES as $f)<option value="{{ $f }}">{{ $f }} fps</option>@endforeach</select>
                </label>
                <livewire:preset-picker category="genre" label="Genre" wire:model="genre_preset_id" />
                @error('genre_preset_id')<span class="error">{{ $message }}</span>@enderror
            </div>
        </div>

        <h2 style="margin-top:20px">Additional project setup</h2>
        <div class="grid2">
            <livewire:preset-picker category="target_audience" label="Target audience" wire:model="target_audience_preset_id" />
            <livewire:preset-picker category="project_brief" label="Project brief" wire:model="brief_preset_id" />
            <label class="field">Target budget (coins)<input type="number" min="0" wire:model="target_budget_coins">@error('target_budget_coins')<span class="error">{{ $message }}</span>@enderror</label>
            <label class="field">Target delivery date<input type="date" wire:model="target_delivery_date">@error('target_delivery_date')<span class="error">{{ $message }}</span>@enderror</label>
            <livewire:preset-picker category="visual_approach" label="Visual approach" wire:model="visual_approach_preset_id" />
            <label class="field">Project visibility
                <select wire:model="visibility">@foreach (\App\Models\Project::VISIBILITIES as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</select>
            </label>
        </div>

        <div class="panel cover-field">
            <h4>Cover image</h4>
            <div class="cover-row">
                <div class="tile launch-card project-card cover-preview" aria-hidden="true">
                    @if ($cover)<img src="{{ route('assets.file', $cover) }}" alt="">@else @include('partials.scene-art', ['n' => $project->id]) @endif
                    <span>{{ $project->title }} · {{ $project->progressPercent() }}%</span>
                    <small>Open project →</small>
                </div>
                <div style="min-width:0;flex:1">
                    <label class="field">Image on the Projects page
                        <select wire:model="cover_asset_id">
                            <option value="">Automatic — first approved shot frame, storyboard panel or character image</option>
                            @foreach ($coverChoices as $a)<option value="{{ $a->id }}">{{ $a->title }}</option>@endforeach
                        </select>
                        @error('cover_asset_id')<span class="error">{{ $message }}</span>@enderror
                    </label>
                    <p class="muted small-text">Only <b>approved</b> images of this project can be the cover. To use a new picture, upload it in
                        <a href="{{ route('assets.index', $project) }}" wire:navigate class="small-link">Production Assets</a>, approve it, then choose it here.
                        Without any approved image the illustrative artwork is shown.</p>
                </div>
            </div>
        </div>

        <div class="row" style="margin-top:14px">
            <button type="submit" class="primary" wire:loading.attr="disabled">Save changes</button>
            <a href="{{ route('projects.show', $project) }}" wire:navigate class="btn">Back to workspace</a>
        </div>
    </form>

    <div class="panel danger-zone" style="margin-top:28px">
        <h4>Delete project</h4>
        <p class="muted small-text">Moves the project to trash. Files are retained. Projects with approved assets must be archived instead.</p>
        <button type="button" class="danger" wire:click="deleteProject" wire:confirm="Move “{{ $project->title }}” to trash?">Delete project</button>
    </div>
</div>
