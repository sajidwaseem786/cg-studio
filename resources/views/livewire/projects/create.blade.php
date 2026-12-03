<div>
    <p class="eyebrow">PROJECT</p>
    <h1>New Project</h1>
    <p class="muted">Establish the production baseline</p>

    <div class="grid2">
        <div class="panel">
            <h4>Production details</h4>

            <label class="field">Project title
                <input type="text" wire:model="title" maxlength="150" @disabled($projectId)>
                @error('title') <span class="error">{{ $message }}</span> @enderror
            </label>

            <label class="field">Project type
                <select wire:model="type" @disabled($projectId)>
                    @foreach (\App\Models\Project::TYPES as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
                @error('type') <span class="error">{{ $message }}</span> @enderror
            </label>

            <label class="field">Estimated duration (minutes) · required
                <input type="number" min="1" wire:model="duration_minutes" @disabled($projectId)>
                @error('duration_minutes') <span class="error">{{ $message }}</span> @enderror
            </label>

            <label class="field">Primary language
                <select wire:model="primary_language" @disabled($projectId)>
                    @foreach (\App\Models\Project::LANGUAGES as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </label>
        </div>

        <div class="panel">
            <h4>Technical settings</h4>

            <label class="field">Aspect ratio
                <select wire:model="aspect_ratio" @disabled($projectId)>
                    @foreach (\App\Models\Project::ASPECT_RATIOS as $ratio)
                        <option value="{{ $ratio }}">{{ $ratio }}</option>
                    @endforeach
                </select>
            </label>

            <label class="field">Frame rate
                <select wire:model="frame_rate" @disabled($projectId)>
                    @foreach (\App\Models\Project::FRAME_RATES as $fps)
                        <option value="{{ $fps }}">{{ $fps }} fps</option>
                    @endforeach
                </select>
            </label>

            <livewire:preset-picker category="genre" label="Genre" wire:model="genre_preset_id" />
            @error('genre_preset_id') <span class="error">{{ $message }}</span> @enderror

            <div class="row">
                <button type="button" disabled>Templates · Coming soon</button>
                <button type="button" disabled>Import · Coming soon</button>
            </div>

            <div class="row" style="margin-top:12px">
                @if (! $projectId)
                    <button type="button" class="primary" wire:click="createProject" wire:loading.attr="disabled">Create project</button>
                @else
                    <a href="{{ route('projects.overview', $projectId) }}" wire:navigate class="btn primary">Open Production Overview →</a>
                @endif
            </div>
        </div>
    </div>

    <h2 style="margin-top:28px">Additional project setup</h2>
    <p class="muted">Save project-level creative preferences separately from the project creation form.</p>

    <div class="grid2">
        <livewire:preset-picker category="target_audience" label="Target audience" wire:model="target_audience_preset_id" />
        <livewire:preset-picker category="project_brief" label="Project brief" wire:model="brief_preset_id" />

        <label class="field">Target budget (coins)
            <input type="number" min="0" wire:model="target_budget_coins">
            @error('target_budget_coins') <span class="error">{{ $message }}</span> @enderror
        </label>

        <label class="field">Target delivery date
            <input type="date" wire:model="target_delivery_date">
            @error('target_delivery_date') <span class="error">{{ $message }}</span> @enderror
        </label>

        <livewire:preset-picker category="visual_approach" label="Visual approach" wire:model="visual_approach_preset_id" />

        <label class="field">Project visibility
            <select wire:model="visibility">
                @foreach (\App\Models\Project::VISIBILITIES as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
        </label>
    </div>

    <div class="row" style="margin-top:12px">
        <button type="button" class="primary" wire:click="saveSettings" wire:loading.attr="disabled" @disabled(! $projectId)>Save project settings</button>
        <button type="button" wire:click="exportJson">Export settings JSON</button>
        <button type="button" wire:click="resetForm">Reset</button>
    </div>

    @unless ($projectId)
        <p class="muted" style="font-size:12px;margin-top:8px">Create the project first, then save the additional setup.</p>
    @endunless

    @if ($notice)
        <p class="chip" style="margin-top:8px">{{ $notice }}</p>
    @endif
</div>