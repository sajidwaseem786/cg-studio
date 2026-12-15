<div>
    <x-admin.heading title="Generation jobs" desc="Queue, provider request, reservation and outcome; reconcile unknown requests before retry." />
    <x-admin.card title="Job monitor">
        <div class="toolbar"><input id="search" type="search" placeholder="Search job, project or model…" wire:model.live.debounce.250ms="search" aria-label="Search"></div>
        <x-admin.table :headers="['Job / project', 'Task', 'Model', 'State', 'Estimated cost (USD)', 'Actions']" :empty="$jobs->isEmpty()">
            @foreach ($jobs as $j)
                <tr wire:key="job-{{ $j->id }}"><td><strong>JOB-{{ $j->id }}</strong><small>{{ $j->project?->title ?? '—' }}</small></td><td>{{ $j->purposeLabel() }}</td><td>{{ $j->model }}</td><td><x-admin.tag :s="$j->statusLabel()" /></td><td>{{ $j->estimated_cost !== null ? number_format((float) $j->estimated_cost, 3) : '—' }}</td>
                <td><button type="button" wire:click="open('inspect','{{ $j->id }}')"><x-admin.icon n="eye" />Inspect</button>
                @if ($j->isRunning())<button type="button" class="danger" wire:click="open('stop','{{ $j->id }}')" @disabled(! $this->canWrite())><x-admin.icon n="stop" />Stop</button>@endif</td></tr>
            @endforeach
        </x-admin.table>
        <div class="note">Stopping a live provider job does not guarantee zero provider cost. A stopped job is never retried automatically; no blind retry or duplicate charge.</div>
    </x-admin.card>
    @if ($dialog === 'inspect' && $inspect)
        <x-admin.dialog title="JOB-{{ $inspect->id }}">
            <div class="statline"><span>Project</span><strong>{{ $inspect->project?->title ?? '—' }}</strong></div>
            <div class="statline"><span>Requested by</span><strong>{{ $inspect->user?->name ?? '—' }}</strong></div>
            <div class="statline"><span>Task</span><strong>{{ $inspect->purposeLabel() }}</strong></div>
            <div class="statline"><span>Model</span><strong>{{ $inspect->model }}</strong></div>
            <div class="statline"><span>State</span><strong>{{ $inspect->statusLabel() }}</strong></div>
            <div class="statline"><span>Attempt</span><strong>{{ $inspect->attempt ?? 1 }}{{ $inspect->retry_of_id ? ' (retry of JOB-'.$inspect->retry_of_id.')' : '' }}</strong></div>
            <div class="statline"><span>Submitted / finished</span><strong>{{ $inspect->submitted_at ?? '—' }} / {{ $inspect->finished_at ?? '—' }}</strong></div>
            @if ($inspect->error)<p>{{ $inspect->error }}</p>@endif
            <div class="note">Prompts and media stay in the project; this view shows operational metadata only.</div>
        </x-admin.dialog>
    @elseif ($dialog === 'stop')
        <x-admin.dialog title="Stop JOB-{{ $subject }}" save="stop" save-label="Stop job">
            <p>The provider may still bill a job that has started. The job will be marked cancelled and never retried automatically.</p>
            <label>Reason (audit) <textarea wire:model="reason" rows="2" style="width:100%"></textarea></label>
            @error('reason')<p class="adm-error">{{ $message }}</p>@enderror
        </x-admin.dialog>
    @endif
</div>
