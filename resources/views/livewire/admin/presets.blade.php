<div>
    <x-admin.heading title="Presets & public moderation" desc="Review sharing rights, flagged presets and public availability without exposing private projects." />
    <x-admin.card title="Moderation queue">
        <div class="toolbar"><input id="search" type="search" placeholder="Search preset / category…" wire:model.live.debounce.250ms="search" aria-label="Search"><span class="caption">{{ $pending }} pending</span></div>
        <x-admin.table :headers="['Preset', 'Creator', 'Control', 'Reports', 'Visibility', 'Action']" :empty="$queue->isEmpty()">
            @foreach ($queue as $p)
                <tr wire:key="pr-{{ $p->id }}"><td><strong>{{ $p->name }}</strong><small>{{ ucfirst($p->category) }} · PRS-{{ $p->id }}</small></td><td>{{ $p->user?->name }}</td><td>{{ $p->field_label }}</td><td>{{ (int) $p->reports }}</td><td><x-admin.tag :s="\App\Models\LibraryPreset::MODERATION[$p->moderation_status] ?? $p->moderation_status" /></td>
                <td><button type="button" wire:click="open('review','{{ $p->id }}')"><x-admin.icon n="shield" />Review</button></td></tr>
            @endforeach
        </x-admin.table>
        <div class="note">Public publishing requires creator consent and authorized media; a creator cannot approve their own submission. Email challenge for publishing is to confirm. Unpublish preserves already generated work and audit history.</div>
    </x-admin.card>
    <x-admin.card title="Official CG Studio presets">
        <button type="button" class="primary" wire:click="open('official')" @disabled(! $this->canWrite())><x-admin.icon n="plus" />Create official preset</button>
        <x-admin.table :headers="['Name', 'Control', 'Category', 'Status']" :empty="$official->isEmpty()">
            @foreach ($official as $o)<tr><td>{{ $o->name }}</td><td>{{ $o->field_label }}</td><td>{{ ucfirst($o->category) }}</td><td><x-admin.tag s="Published" /></td></tr>@endforeach
        </x-admin.table>
    </x-admin.card>
    <x-admin.card title="Smart sliders (V1.41.2)">
        <x-admin.table :headers="['Slider', 'Steps', 'Values', 'Default']" :empty="false">
            @foreach (config('v1412.smart_sliders') as $k => $sl)<tr><td><strong>{{ $sl['label'] }}</strong><small>{{ $sl['property'] }}</small></td><td>{{ implode(' · ', $sl['steps']) }}</td><td>{{ implode(', ', $sl['values']) }} {{ $sl['unit'] ?? '' }}</td><td>{{ $sl['steps'][$sl['default'] - 1] ?? '' }}</td></tr>@endforeach
        </x-admin.table>
        <button type="button" wire:click="open('sliders')" @disabled(! $this->canWrite())><x-admin.icon n="edit" />Edit sliders</button>
        <div class="note">Beginner labels map to precise values. Moving a slider is a free manual change and never triggers paid AI.</div>
    </x-admin.card>
    @if ($dialog === 'sliders')
        <x-admin.dialog title="Edit smart sliders" :save="$this->canWrite() ? 'saveSliders' : null" save-label="Save sliders">
            <label>Slider definitions (JSON)<textarea wire:model="slidersJson" rows="16" style="width:100%;font-family:monospace;font-size:12px"></textarea></label>
            @error('slidersJson')<p class="adm-error">{{ $message }}</p>@enderror
            <label>Reason (audit) <textarea wire:model="reason" rows="2" style="width:100%"></textarea></label>
            @error('reason')<p class="adm-error">{{ $message }}</p>@enderror
        </x-admin.dialog>
    @endif
    @if ($dialog === 'review' && $review)
        <x-admin.dialog title="Review · {{ $review->name }}" :save="$this->canWrite() && $review->user_id !== auth()->id() ? 'decide' : null" save-label="Record decision">
            <div class="statline"><span>Creator</span><strong>{{ $review->user?->name }}</strong></div>
            <div class="statline"><span>Control</span><strong>{{ $review->field_label }} ({{ $review->category }})</strong></div>
            <div class="statline"><span>Status</span><strong>{{ \App\Models\LibraryPreset::MODERATION[$review->moderation_status] ?? $review->moderation_status }}</strong></div>
            <label>Reusable instruction</label><p style="white-space:pre-wrap">{{ \Illuminate\Support\Str::limit($review->value, 1200) }}</p>
            @if ($review->moderation_note)<p class="caption">Last note: {{ $review->moderation_note }}</p>@endif
            @if ($review->user_id === auth()->id())<p class="adm-error">You cannot moderate your own preset.</p>@endif
            <label>Decision <select wire:model="decision" @disabled(! $this->canWrite())>@foreach (\App\Livewire\Admin\Presets::DECISIONS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></label>
            <label>Moderation note (audit) <textarea wire:model="reason" rows="2" style="width:100%" @disabled(! $this->canWrite())></textarea></label>
            @error('reason')<p class="adm-error">{{ $message }}</p>@enderror
        </x-admin.dialog>
    @elseif ($dialog === 'official')
        <x-admin.dialog title="Create official preset" save="createOfficial" save-label="Create preset">
            <label>Control <select wire:model="draftPreset.field"><option value="">Choose…</option>@foreach ($fields as $f)<option value="{{ $f->field }}">{{ ucfirst($f->category) }} · {{ $f->field_label }}</option>@endforeach</select></label>
            @error('draftPreset.field')<p class="adm-error">{{ $message }}</p>@enderror
            <label>Name <input type="text" wire:model="draftPreset.name" maxlength="120" style="width:100%"></label>
            @error('draftPreset.name')<p class="adm-error">{{ $message }}</p>@enderror
            <label>Reusable instruction <textarea wire:model="draftPreset.value" rows="4" style="width:100%"></textarea></label>
            @error('draftPreset.value')<p class="adm-error">{{ $message }}</p>@enderror
            <label>Reason (audit) <textarea wire:model="reason" rows="2" style="width:100%"></textarea></label>
            @error('reason')<p class="adm-error">{{ $message }}</p>@enderror
        </x-admin.dialog>
    @endif
</div>
