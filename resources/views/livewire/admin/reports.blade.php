<div>
    <x-admin.heading title="Reports & analytics" desc="Operations measures from local records; production metrics need provider and payment reconciliation.">
        <button type="button" wire:click="export"><x-admin.icon n="download" />Export metrics</button>
    </x-admin.heading>
    <div class="grid">
        <x-admin.metric label="Total shots" :value="$m['shots']" caption="All projects" />
        <x-admin.metric label="Approved shots" :value="$m['approved']" caption="Readiness" />
        <x-admin.metric label="Failed jobs" :value="$m['failed']" caption="All time" />
        <x-admin.metric label="Storage" :value="$m['storage'].' GB'" caption="All asset versions" />
    </div>
    <div class="two">
        <x-admin.card title="Cost per approved output">
            <p>Estimated provider spend on completed jobs: US${{ number_format($m['spend'], 2) }} · {{ $m['completed'] }} completed job(s){{ $m['approved'] ? ' · US$'.number_format($m['spend'] / $m['approved'], 2).' per approved shot' : '' }}.</p>
            <div class="spark">@foreach ($days as $d)<span style="height:{{ max(3, round($d / $peak * 100)) }}%" title="{{ $d }} job(s)"></span>@endforeach</div>
            <div class="caption">AI jobs per day, last 10 days. Estimates — not reconciled with provider invoices.</div>
        </x-admin.card>
        <x-admin.card title="Required reports">
            <div class="listline">Provider expense / revenue / payment fees</div><div class="listline">Queue latency and failure rates</div><div class="listline">Model approval rate and cost per usable take</div><div class="listline">World session spend and idle time</div><div class="listline">Storage, moderation and support workload</div>
        </x-admin.card>
    </div>
</div>
