<div>
    <x-admin.heading title="Support desk" desc="Investigate by job, export or preset ID; financial outcomes go to reconciliation." />
    <x-admin.card title="Cases">
        <div class="toolbar"><input id="search" type="search" placeholder="Search case…" wire:model.live.debounce.250ms="search" aria-label="Search"><button type="button" wire:click="open('case')" @disabled(! $this->canWrite())><x-admin.icon n="plus" />Open case</button></div>
        <x-admin.table :headers="['Case', 'Subject', 'Reference', 'State', 'Action']" :empty="$rows->isEmpty()">
            @foreach ($rows as $t)
                <tr><td>{{ $t->code() }}</td><td class="wrap">{{ $t->subject }}</td><td>{{ $t->reference ?? '—' }}</td><td><x-admin.tag :s="$t->status" /></td><td><button type="button" wire:click="open('case','{{ $t->id }}')"><x-admin.icon n="edit" />Review case</button></td></tr>
            @endforeach
        </x-admin.table>
    </x-admin.card>
    @if ($dialog === 'case')
        <x-admin.dialog :title="$subject ? 'Review case' : 'Open case'" :save="$this->canWrite() ? 'saveCase' : null" save-label="Save case">
            <div class="formgrid">
                <div><label>Account email (optional) <input type="email" wire:model="form.account"></label>@error('form.account')<p class="adm-error">{{ $message }}</p>@enderror</div>
                <div><label>Reference (JOB-, EXP-, PRS-…) <input type="text" wire:model="form.reference" maxlength="60"></label></div>
                <div><label>Subject <input type="text" wire:model="form.subject" maxlength="190"></label>@error('form.subject')<p class="adm-error">{{ $message }}</p>@enderror</div>
                <div><label>State <select wire:model="form.status">@foreach (\App\Models\SupportCase::STATUSES as $s)<option>{{ $s }}</option>@endforeach</select></label></div>
            </div>
            <label>Notes <textarea wire:model="form.notes" rows="4" style="width:100%"></textarea></label>
            <p class="caption">Never paste passwords, passcodes or API keys into a case.</p>
        </x-admin.dialog>
    @endif
</div>
