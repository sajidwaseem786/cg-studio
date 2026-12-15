<div>
    <x-admin.heading title="Mini Wiki & localization" desc="Curate searchable help, visual demonstrations and four-language learning content." />
    <x-admin.card title="Article revisions">
        <div class="toolbar"><input id="search" type="search" placeholder="Search topic or locale…" wire:model.live.debounce.250ms="search" aria-label="Search"><span class="caption">{{ $missing }} entries without a definition</span></div>
        <x-admin.table :headers="['Guide', 'Locale', 'Revision', 'State', 'FR / HT / ES', 'Action']" :empty="$rows->isEmpty()">
            @foreach ($rows as $a)
                <tr wire:key="w-{{ $a->id }}"><td><strong>{{ $a->name }}</strong><small>{{ $a->categoryLabel() }}</small></td><td>EN</td><td>r{{ $a->revision ?? '1' }}</td><td><x-admin.tag :s="isset($drafts[$a->vc_id]) ? 'Draft pending' : ($a->definition ? 'Published' : 'Missing text')" /></td><td><x-admin.tag s="Translation needed" /></td>
                <td><button type="button" wire:click="open('text', @js($a->vc_id))" @disabled(! $this->canWrite())><x-admin.icon n="edit" />Edit text</button> <a href="{{ route('admin.visual-catalogue', ['entry' => $a->vc_id]) }}" wire:navigate>Revisions</a></td></tr>
            @endforeach
        </x-admin.table>
        <div class="note">EN / FR / HT / ES UI and content require native-language review; no machine translation is published. Do not equate UI locale with verified speech-model support.</div>
    </x-admin.card>
    @if ($dialog === 'text')
        <x-admin.dialog title="Edit learning text · {{ $subject }}" save="saveDraft" save-label="Save draft">
            <label>Definition (EN) <textarea wire:model="definition" rows="4" style="width:100%"></textarea></label>
            @error('definition')<p class="adm-error">{{ $message }}</p>@enderror
            <label>How to use it (EN) <textarea wire:model="instructions" rows="3" style="width:100%"></textarea></label>
            <label>Reason (audit) <textarea wire:model="reason" rows="2" style="width:100%"></textarea></label>
            @error('reason')<p class="adm-error">{{ $message }}</p>@enderror
        </x-admin.dialog>
    @endif
</div>
