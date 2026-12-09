<form wire:submit="saveDetails" class="panel">
    <h4>Shot details · cinematography</h4>
    <div class="grid2 tight">
        <label class="field">Shot purpose <span class="tip" title="Why this shot exists in the story. Pick one or write your own.">ⓘ</span>
            <input type="text" wire:model="form.purpose" list="purposes" maxlength="255" placeholder="e.g. Establish the location">
            <datalist id="purposes">@foreach (\App\Models\Shot::PURPOSES as $p)<option value="{{ $p }}"></option>@endforeach</datalist>
        </label>
        <label class="field">Subject <span class="tip" title="Who or what the camera is about in this shot.">ⓘ</span>
            <input type="text" wire:model="form.subject" maxlength="255" placeholder="e.g. Maya, the letter">
        </label>
    </div>

    <p class="field">Framing (shot size)</p>
    <div class="framing-picker" role="radiogroup" aria-label="Framing">
        @foreach (\App\Models\StoryboardPanel::FRAMINGS as $key => [$label, $abbr, $help])
            <label class="framing-option {{ $form['framing'] === $key ? 'on' : '' }}" title="{{ $help }}">
                <input type="radio" wire:model.live="form.framing" value="{{ $key }}">
                @include('partials.framing-icon', ['framing' => $key])
                <span>{{ $abbr }}</span>
            </label>
        @endforeach
    </div>
    <x-preset-field :fields="['camera|size', 'camera|configuration', 'camera|perspective']" attr="framing" scope=".framing-picker" title="Camera size" />
    <p class="muted small-text">ⓘ {{ \App\Models\StoryboardPanel::FRAMINGS[$form['framing']][0] }} — {{ \App\Models\StoryboardPanel::FRAMINGS[$form['framing']][2] }}</p>

    <div class="grid2 tight">
        <label class="field">Lens (focal length, mm) <span class="tip" title="Wide lenses (14–28mm) show more space and exaggerate depth. Normal (35–50mm) feels natural. Long lenses (85mm+) compress the background and isolate faces.">ⓘ</span>
            <span class="row"><input type="number" step="0.1" min="1" max="1200" wire:model="form.lens_mm" list="lenses" placeholder="35">
                <button type="button" class="small" wire:click="suggestLens" title="Typical lens for this shot size">Suggest</button></span>
            <x-preset-field fields="camera|optics" attr="lens_mm" title="Camera optics" />
            <datalist id="lenses">@foreach (\App\Models\Shot::LENSES as $l)<option value="{{ $l }}"></option>@endforeach</datalist>
            @error('form.lens_mm')<span class="error">{{ $message }}</span>@enderror
        </label>
        <label class="field">Duration (seconds)<input type="number" step="0.5" min="0.5" wire:model="form.duration_seconds">@error('form.duration_seconds')<span class="error">{{ $message }}</span>@enderror</label>
        <label class="field">Camera angle<select wire:model="form.angle">@foreach (\App\Models\StoryboardPanel::ANGLES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select><x-preset-field fields="camera|angle" attr="angle" title="Camera angle" /></label>
        <label class="field">Camera movement <span class="tip" title="Draw the exact movement in the Camera path tab.">ⓘ</span><select wire:model="form.movement">@foreach (\App\Models\StoryboardPanel::MOVEMENTS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select><x-preset-field :fields="['camera|movement', 'camera|rig']" attr="movement" title="Camera movement" /></label>
        <label class="field">Shot #<input type="text" wire:model="form.shot_number" maxlength="10">@error('form.shot_number')<span class="error">{{ $message }}</span>@enderror</label>
        <label class="field">Characters (comma separated)<input type="text" wire:model="form.characters" maxlength="500"></label>
    </div>
    <label class="field">Action<textarea wire:model="form.action" rows="3" maxlength="2000"></textarea><x-preset-field :fields="['asset|final|description', 'asset|performance|action', 'asset|character|pose', 'asset|character|gaze']" title="Action / pose / performance" /></label>
    <label class="field">Dialogue in this shot (optional)<textarea wire:model="form.dialogue" rows="2" maxlength="2000"></textarea></label>
    <label class="field">Director notes<textarea wire:model="form.director_notes" rows="3" maxlength="2000" placeholder="Mood, performance, what must read in the frame"></textarea><x-preset-field :fields="['asset|video|continuity', 'asset|video|avoid', 'asset|image|composition', 'asset|character|expression']" title="Director notes" /></label>
    <div class="row wrap">
        <button type="submit" class="primary">Save shot details</button>
        <span class="muted small-text">Saving changes on an approved shot sends it back to Draft.</span>
    </div>
</form>
