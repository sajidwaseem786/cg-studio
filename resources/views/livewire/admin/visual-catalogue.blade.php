<div>
    <x-admin.heading title="Visual Catalogue" desc="Canonical artwork and learning text used by the Studio and the Mini Wiki. Drafts change nothing until approved and published; rollback creates a new revision." />
    <div class="grid">
        <x-admin.metric label="Catalogue entries" :value="$total" caption="Matching the filter" />
        <x-admin.metric label="Draft revisions" :value="$drafts" caption="Awaiting approval" />
        <x-admin.metric label="Publication" value="Atomic" caption="One transaction per revision" />
        <x-admin.metric label="Creative configuration" value="Unchanged" caption="ID, name, category and aliases are kept" />
    </div>
    <div class="two">
        <x-admin.card title="Entries">
            <div class="toolbar"><input id="search" type="search" placeholder="Search name or VC id…" wire:model.live.debounce.250ms="search" aria-label="Search">
                <select wire:model.live="category" aria-label="Category"><option value="">All categories</option>@foreach ($categories as $c)<option value="{{ $c }}">{{ ucfirst(str_replace('-', ' ', $c)) }}</option>@endforeach</select></div>
            <x-admin.table :headers="['Entry', 'Category', 'Revision', 'Action']" :empty="$entries->isEmpty()">
                @foreach ($entries as $e)
                    <tr wire:key="vc-{{ $e->id }}" @if ($e->vc_id === $entry) style="background:#1b3938" @endif><td><strong>{{ $e->name }}</strong><small>{{ $e->vc_id }}</small></td><td>{{ $e->categoryLabel() }}</td><td>r{{ $e->revision ?? '1' }}</td><td><button type="button" wire:click="select(@js($e->vc_id))"><x-admin.icon n="eye" />Revisions</button></td></tr>
                @endforeach
            </x-admin.table>
            @if ($total > 60)<p class="caption">Showing 60 of {{ $total }}. Refine the search.</p>@endif
        </x-admin.card>
        <x-admin.card :title="$current ? $current->name.' · '.$current->vc_id : 'Select an entry'">
            @if ($current)
                <div class="row spread"><img alt="Published artwork of {{ $current->name }}" src="data:image/svg+xml;base64,{{ base64_encode($current->safeSvg()) }}" style="max-width:220px;max-height:160px;background:#0d1924;border-radius:8px">
                    <button type="button" class="primary" wire:click="open('draft')" @disabled(! $this->canWrite())><x-admin.icon n="plus" />New draft revision</button></div>
                <p>{{ \Illuminate\Support\Str::limit((string) $current->definition, 300) ?: 'No definition yet.' }}</p>
                <x-admin.table :headers="['Revision', 'State', 'Reason', 'By / when', 'Action']" :empty="$revisions->isEmpty()">
                    @foreach ($revisions as $r)
                        <tr wire:key="vr-{{ $r->id }}"><td>r{{ $r->revision }}{{ $r->restores_revision ? ' ↺ r'.$r->restores_revision : '' }}</td><td><x-admin.tag :s="ucfirst($r->state)" /></td><td class="wrap">{{ $r->reason }}</td><td>{{ $r->author?->name ?? 'Import' }}<small>{{ ($r->published_at ?? $r->created_at)?->toDateTimeString() }}</small></td>
                        <td>@if ($r->state === 'draft')<button type="button" class="primary" wire:click="open('publish','{{ $r->id }}')" @disabled(! $this->canWrite())><x-admin.icon n="check" />Approve &amp; publish</button> <button type="button" class="danger" wire:click="open('reject','{{ $r->id }}')" @disabled(! $this->canWrite())>Reject</button>
                            @elseif ($r->state === 'superseded')<button type="button" wire:click="open('rollback','{{ $r->id }}')" @disabled(! $this->canWrite())><x-admin.icon n="refresh" />Roll back to this</button>@endif</td></tr>
                    @endforeach
                </x-admin.table>
                @if ($revisions->isEmpty())<p class="caption">Imported content; the first draft records it as revision 1.</p>@endif
            @else
                <p>Choose an entry to see its artwork, learning text and revision history.</p>
            @endif
            <div class="note">SVG artwork must be static and self-contained (no scripts, event handlers or external files). Animation and audio media revisions are to confirm.</div>
        </x-admin.card>
    </div>
    @if ($dialog === 'draft' && $current)
        <x-admin.dialog title="New draft · {{ $current->name }}" save="saveDraft" save-label="Save draft">
            <label>SVG artwork <textarea wire:model="form.svg" rows="6" style="width:100%;font-family:monospace;font-size:12px"></textarea></label>
            <div class="formgrid"><div><label>Visual status <input type="text" wire:model="form.visual_status" maxlength="60"></label></div></div>
            <label>Definition (EN) <textarea wire:model="form.definition" rows="3" style="width:100%"></textarea></label>
            <label>How to use it (EN) <textarea wire:model="form.instructions" rows="3" style="width:100%"></textarea></label>
            <label>Reason (audit) <textarea wire:model="reason" rows="2" style="width:100%"></textarea></label>
            @error('reason')<p class="adm-error">{{ $message }}</p>@enderror
        </x-admin.dialog>
    @elseif (in_array($dialog, ['publish', 'reject', 'rollback'], true) && ($rv = $revisions->firstWhere('id', (int) $subject)))
        <x-admin.dialog :title="['publish' => 'Approve & publish', 'reject' => 'Reject draft', 'rollback' => 'Roll back'][$dialog].' · r'.$rv->revision" :save="$dialog" :save-label="['publish' => 'Approve & publish', 'reject' => 'Reject draft', 'rollback' => 'Restore as new revision'][$dialog]">
            <img alt="Artwork of revision {{ $rv->revision }}" src="data:image/svg+xml;base64,{{ base64_encode((new \App\Models\VisualCatalogueEntry(['svg' => $rv->svg]))->safeSvg()) }}" style="max-width:220px;max-height:160px;background:#0d1924;border-radius:8px">
            <p>{{ \Illuminate\Support\Str::limit((string) $rv->definition, 400) }}</p>
            @if ($dialog === 'rollback')<p>The current artwork and text are replaced by revision {{ $rv->revision }} as a new published revision. History is kept.</p>@endif
            <label>Reason (audit) <textarea wire:model="reason" rows="2" style="width:100%"></textarea></label>
            @error('reason')<p class="adm-error">{{ $message }}</p>@enderror
        </x-admin.dialog>
    @endif
</div>
