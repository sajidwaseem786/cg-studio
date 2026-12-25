<div>
    <x-admin.heading title="Prompt templates" desc="Versioned server-side instruction templates; creative settings and actual media inputs are compiled before generation." />
    <x-admin.card title="Compiler template library">
        <x-admin.table :headers="['Task', 'Revision', 'Template summary', 'Action']">
            @foreach ($rows as $p)
                <tr><td>{{ $p['task'] }}</td><td>{{ $p['revision'] }}</td><td><div style="white-space:normal;max-width:460px">{{ $p['body'] }}</div></td><td><button type="button" disabled title="Media compilers are versioned with the code (decision 32); the writing templates below are editable"><x-admin.icon n="edit" />Edit revision</button></td></tr>
            @endforeach
        </x-admin.table>
        <div class="note">Director Notes are optional and cannot override forced references, locked identity, safety, technical constraints or exact dialogue text. Compilers are versioned with the application code; editing them from the panel is to confirm.</div>
    </x-admin.card>

    {{-- V1.43 AM-045I: editable, versioned Create / Analyse writing templates. --}}
    <x-admin.card title="Writing templates (V1.43)">
        <x-admin.table :headers="['Template', 'Version', 'Status', 'Published', 'Notes', 'Action']" :empty="false">
            @foreach ($writing as $key => $versions)
                @foreach ($versions as $t)
                    <tr>
                        <td><strong>{{ \App\Models\PromptTemplate::KEYS[$key] }}</strong></td>
                        <td>v{{ $t->version }}{{ $t->rollback_of ? ' (copy of v'.$t->rollback_of.')' : '' }}</td>
                        <td><x-admin.tag :s="ucfirst($t->status)" /></td>
                        <td>{{ $t->published_at?->format('j M Y H:i') ?? '—' }}</td>
                        <td><div style="white-space:normal;max-width:260px">{{ $t->notes }}</div></td>
                        <td>
                            @if ($loop->first)<button type="button" wire:click="open('template', '{{ $key }}')" @disabled(! $this->canWrite())><x-admin.icon n="edit" />Edit draft</button>@endif
                            @if ($t->status === 'draft')<button type="button" wire:click="open('publish', '{{ $key }}')" @disabled(! $this->canWrite())>Publish</button>@endif
                            @if ($t->status === 'retired')<button type="button" wire:click="open('rollback', '{{ $key }}:{{ $t->version }}')" @disabled(! $this->canWrite())>Roll back to this</button>@endif
                        </td>
                    </tr>
                @endforeach
            @endforeach
        </x-admin.table>
        <div class="note">Required placeholders: {{ $placeholders }}. Publishing affects new prompts only; each analysis keeps the version it was compiled with. Rollback publishes a new version with the older text.</div>
    </x-admin.card>
    @if ($dialog === 'template')
        <x-admin.dialog :title="'Edit draft · '.\App\Models\PromptTemplate::KEYS[$templateKey]" :save="$this->canWrite() ? 'saveTemplateDraft' : null" save-label="Save draft">
            <label>Template<textarea wire:model="body" rows="14" style="width:100%;font-family:monospace;font-size:12px"></textarea></label>
            <label>Notes<input type="text" wire:model="notes" maxlength="500" style="width:100%"></label>
            <button type="button" wire:click="checkTemplate">Validate &amp; preview (synthetic input)</button>
            @foreach ($problems as $p)<p class="adm-error">{{ $p }}</p>@endforeach
            @if ($previewText)<pre style="white-space:pre-wrap;max-height:260px;overflow:auto;font-size:11px">{{ $previewText }}</pre>@endif
            <label>Reason (audit) <textarea wire:model="reason" rows="2" style="width:100%"></textarea></label>
            @error('reason')<p class="adm-error">{{ $message }}</p>@enderror
        </x-admin.dialog>
    @endif
    @if ($dialog === 'publish')
        <x-admin.dialog title="Publish writing template" :save="$this->canWrite() ? 'publishTemplate(\''.$subject.'\')' : null" save-label="Publish">
            <p>The draft is validated first. New prompts use it immediately; earlier analyses keep their pinned version.</p>
            <label>Reason (audit) <textarea wire:model="reason" rows="2" style="width:100%"></textarea></label>
            @error('reason')<p class="adm-error">{{ $message }}</p>@enderror
        </x-admin.dialog>
    @endif
    @if ($dialog === 'rollback')
        @php [$rk, $rv] = explode(':', (string) $subject) + [1 => 0]; @endphp
        <x-admin.dialog title="Roll back writing template" :save="$this->canWrite() ? 'rollbackTemplate(\''.$rk.'\', '.(int) $rv.')' : null" save-label="Publish a copy of v{{ (int) $rv }}">
            <p>A new version is published with the text of v{{ (int) $rv }}. History is kept.</p>
            <label>Reason (audit) <textarea wire:model="reason" rows="2" style="width:100%"></textarea></label>
            @error('reason')<p class="adm-error">{{ $message }}</p>@enderror
        </x-admin.dialog>
    @endif
</div>
