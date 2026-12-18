<div>
    <x-admin.heading title="Provider connections" desc="Credentials remain in the server secret store (.env). Keys are never displayed, stored or sent from this panel. No network call is made from this page." />
    <x-admin.card title="fal.ai">
        <div class="row spread"><div><strong>Model catalogue · Queue · Realtime gateway</strong><p>Server credential alias: FAL_KEY ({{ $falKey ? 'configured' : 'not configured' }}) · AI generation {{ $aiEnabled ? 'switched on' : 'switched off' }} · queue ai-fal</p></div>
            <x-admin.tag :s="$kill ? 'Stopped by administrator' : ($live ? 'Configured' : 'Not configured')" /></div>
        <div class="two"><div class="tile"><h3>Catalogue endpoint</h3><p>Discover and validate exact endpoint schemas, prices, licenses and regions.</p></div><div><h3>Realtime worlds</h3><p>Authenticated proxy, ephemeral credentials, heartbeat and provider minimums (not connected in this build).</p></div></div>
        <div class="statline"><span>Today (UTC)</span><strong>US${{ number_format($stats['fal']['spent'], 2) }} estimated · {{ $stats['fal']['active'] }} active job(s){{ $stats['fal']['over'] ? ' · daily limit reached' : '' }}</strong></div>
        <button type="button" disabled title="A live connection test is to confirm (decision 34)"><x-admin.icon n="refresh" />Connection test (to confirm)</button> <a href="https://docs.fal.ai/" target="_blank" rel="noopener">Provider documentation</a>
    </x-admin.card>
    <x-admin.card title="Runware">
        <div class="row spread"><div><strong>Image and video inference (async, polled by task UUID)</strong><p>Server credential alias: RUNWARE_API_KEY ({{ $runwareKey ? 'configured' : 'not configured' }}) · queue ai-runware · {{ $runwareVerified }} of {{ $runwareRoutes }} catalogue route(s) verified</p></div>
            <x-admin.tag :s="$kill ? 'Stopped by administrator' : ($runwareLive ? 'Configured' : 'Not configured')" /></div>
        <div class="statline"><span>Today (UTC)</span><strong>US${{ number_format($stats['runware']['spent'], 2) }} estimated · {{ $stats['runware']['active'] }} active job(s){{ $stats['runware']['over'] ? ' · daily limit reached' : '' }}</strong></div>
        <div class="note">A Runware route runs only for models whose capability check is recorded in the Model catalogue (inputs, durations and frame mapping verified against the Runware documentation). Submissions carry their own task UUID, so an uncertain submission is reconciled before any failover — never sent twice.</div>
        <a href="https://runware.ai/docs" target="_blank" rel="noopener">Provider documentation</a>
    </x-admin.card>
    <x-admin.card title="Routing and spending limits">
        <fieldset @disabled(! $this->canWrite()) style="border:0;padding:0;margin:0;display:grid;gap:10px">
            <div class="two">
                <label>Routing mode <select wire:model.live="mode">@foreach (\App\Livewire\Admin\Providers::MODES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></label>
                <label>Provider (single mode) <select wire:model="provider" @disabled($mode !== 'single')>@foreach (\App\Models\AiCatalogueModel::PROVIDERS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></label>
            </div>
            <div><span>Preferred provider by category</span>
                <div class="two">@foreach ($categories as $k => $l)<label>{{ $l }} <select wire:model="overrides.{{ $k }}"><option value="">Follow routing mode</option>@foreach (\App\Models\AiCatalogueModel::PROVIDERS as $pk => $pl)<option value="{{ $pk }}">{{ $pl }}</option>@endforeach</select></label>@endforeach</div></div>
            <div class="two">
                @foreach (\App\Models\AiCatalogueModel::PROVIDERS as $k => $l)
                    <div><label><input type="checkbox" wire:model="enabled.{{ $k }}"> {{ $l }} enabled</label>
                        <label>Daily spending limit (USD, empty = none) <input wire:model="limits.{{ $k }}" inputmode="decimal"></label>
                        @error('limits.'.$k)<p class="adm-error">{{ $message }}</p>@enderror</div>
                @endforeach
            </div>
            <label>Reason (audit) <textarea wire:model="reason" rows="2" style="width:100%"></textarea></label>
            @error('reason')<p class="adm-error">{{ $message }}</p>@enderror
            @if ($this->canWrite())<div><button type="button" class="primary" wire:click="saveRouting">Save routing</button></div>@endif
        </fieldset>
        <div class="note">Failover moves a job to the next provider only after a definite refusal (never in single-provider mode). It never resubmits a job whose first submission may have reached a provider. To rotate a key, change FAL_KEY or RUNWARE_API_KEY in the server environment. The emergency stop is in Platform settings.</div>
    </x-admin.card>
</div>
