{{-- Story & Synopsis — layout, labels and classes of the V1.23 prototype (page 13). --}}
<div>
    <x-pagehead title="Story & Synopsis" lead="Develop the narrative and creative intent" :project="$project" />

    @if ($notice)
        <div class="note" style="margin:0 0 12px">{{ $notice }}</div>
    @endif

    {{-- V1.43 AM-045I: one-click prompt injection (free; nothing is sent or charged). --}}
    <div class="cg143-entry" role="group" aria-label="ChatGPT prompt">
        <span><b>✦ ChatGPT prompt</b> <small class="muted">{{ $canEdit ? 'Insert project-aware instructions, then copy or send them.' : 'View only.' }}</small></span>
        @php $rec = $project->analyses()->exists() ? 'analyse' : 'create'; @endphp
        <button type="button" @class(['small', 'cg143-rec' => $rec === 'create']) x-on:click="Livewire.dispatch('open-writing-composer', {tab: 'write', insert: 'create'})" @disabled(! $canEdit)>Create Writing</button>
        <button type="button" @class(['small', 'cg143-rec' => $rec === 'analyse']) x-on:click="Livewire.dispatch('open-writing-composer', {tab: 'write', insert: 'analyse'})" @disabled(! $canEdit)>Analyse Writing</button>
        <button type="button" class="small" x-on:click="Livewire.dispatch('open-writing-composer', {tab: 'write'})">Open</button>
    </div>

    <form wire:submit="save">
        <div class="split">
            <div>
                <div class="panel">
                    <h4>Story workspace</h4>
                    <label class="field">Logline
                        <input type="text" wire:model="form.logline" maxlength="500" placeholder="One sentence: who wants what, and what stands in the way">
                        <x-preset-field fields="story|logline" mode="replace" title="Logline" />
                        @error('form.logline')<span class="error">{{ $message }}</span>@enderror
                    </label>
                    <label class="field">Synopsis
                        <textarea wire:model="form.synopsis" rows="5" maxlength="10000"></textarea>
                        <x-preset-field fields="story|synopsis" mode="replace" title="Synopsis" />
                        @error('form.synopsis')<span class="error">{{ $message }}</span>@enderror
                    </label>
                    <label class="field">Themes
                        <input type="text" wire:model="form.themes" maxlength="500">
                        <x-preset-field fields="story|themes" mode="replace" title="Themes" />
                    </label>
                </div>
            </div>
            <div>
                <div class="panel">
                    <h4>Creative direction</h4>
                    <div class="tiles">
                        @foreach (\App\Models\ProjectStory::DIRECTIONS as $key => [$label, $n])
                            <button type="button" wire:click="setDirection('{{ $key }}')" aria-pressed="{{ $form['direction'] === $key ? 'true' : 'false' }}" @class(['tile', 'pick', 'selected' => $form['direction'] === $key])>
                                @include('partials.scene-art', ['n' => $n])
                                <span>{{ $label }}</span>
                                <small>Visual reference · {{ $form['direction'] === $key ? 'Selected' : 'Select' }}</small>
                            </button>
                        @endforeach
                    </div>
                    <span class="tag">{{ $story ? 'Version '.$story->version.' · '.ucfirst($story->status) : 'Not saved yet' }}</span>
                    @if ($canEdit)
                        <button type="button" class="primary studio-action" wire:click="approve" @disabled($story?->status === 'approved' && $stage?->status === 'approved')>{{ $story?->status === 'approved' ? '✓ Story approved' : 'Approve story' }}</button>
                    @endif
                    @if ($story?->status === 'approved')
                        <p class="muted small-text">Approved {{ $story->approved_at?->format('j M Y') }}{{ $story->approver ? ' by '.$story->approver->name : '' }}. Saving changes starts version {{ $story->version + 1 }} as a draft.</p>
                    @endif
                </div>
            </div>
        </div>

        <div class="cg14 c14panel">
            <h2>Story development tools</h2>
            <p>Build the creative brief and reference material for the story.</p>
            <div class="c14grid">
                <label>Working title<input type="text" wire:model="form.working_title" maxlength="150" placeholder="{{ $project->title }}"></label>
                <label>Genre
                    <select wire:model="form.genre">@foreach (\App\Models\ProjectStory::GENRES as $g)<option value="{{ $g }}">{{ $g }}</option>@endforeach</select>
                </label>
                <label>Tone / mood
                    <input type="text" wire:model="form.tone" maxlength="255">
                    <x-preset-field fields="story|tone" mode="replace" title="Tone / mood" />
                </label>
                <label>Intended audience
                    <input type="text" wire:model="form.audience" maxlength="255">
                    <x-preset-field fields="story|audience" mode="replace" title="Intended audience" />
                </label>
                <label class="wide">Themes and message
                    <textarea wire:model="form.theme_message" rows="3" maxlength="5000"></textarea>
                    <x-preset-field fields="story|theme" title="Themes and message" />
                </label>
                <label>Story structure
                    <select wire:model="form.structure">@foreach (\App\Models\ProjectStory::STRUCTURES as $st)<option value="{{ $st }}">{{ $st }}</option>@endforeach</select>
                </label>
                <label class="wide">Major story beats
                    <textarea wire:model="form.beats" rows="4" maxlength="10000"></textarea>
                    <x-preset-field fields="story|beats" title="Major story beats" />
                </label>
                <label class="wide">Creative restrictions / continuity
                    <textarea wire:model="form.constraints" rows="3" maxlength="5000"></textarea>
                    <x-preset-field :fields="['story|constraints', 'asset|video|continuity']" title="Creative restrictions / continuity" />
                </label>
            </div>
            @if ($canEdit)
                <div class="c14toolbar" style="margin-top:12px">
                    <button type="submit" class="primary">Save project settings</button>
                    <button type="button" wire:click="export">Export settings JSON</button>
                    <button type="button" wire:click="resetForm">Reset</button>
                </div>
                <label style="margin-top:12px">Import story brief (TXT)
                    <input type="file" wire:model="import" accept="text/plain,.txt">
                    @error('import')<span class="error">{{ $message }}</span>@enderror
                </label>
            @endif
            <p class="c14help">Manual configuration is free. Saved with the project as versioned story planning; the Script stage follows once the story is approved.</p>
        </div>
    </form>

    <livewire:writing.composer :project="$project" wire:key="w143-{{ $project->id }}" />
    <livewire:media.quick-load :project-id="$project->id" wire:key="ql-story-{{ $project->id }}" />
</div>
