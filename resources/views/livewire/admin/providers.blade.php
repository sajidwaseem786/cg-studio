<div>
    <x-admin.heading title="Provider connections" desc="Credentials remain in the server secret store (.env). The key is never displayed, stored or sent from this panel." />
    <x-admin.card title="fal.ai">
        <div class="row spread"><div><strong>Model catalogue · Queue · Realtime gateway</strong><p>Server credential alias: FAL_KEY ({{ $falKey ? 'configured' : 'not configured' }}) · AI generation {{ $enabled ? 'switched on' : 'switched off' }}</p></div>
            <x-admin.tag :s="$kill ? 'Stopped by administrator' : ($live ? 'Configured' : 'Not configured')" /></div>
        <div class="two"><div class="tile"><h3>Catalogue endpoint</h3><p>Discover and validate exact endpoint schemas, prices, licenses and regions.</p></div><div><h3>Realtime worlds</h3><p>Authenticated proxy, ephemeral credentials, heartbeat and provider minimums (not connected in this build).</p></div></div>
        <button type="button" disabled title="A live connection test is to confirm (decision 34)"><x-admin.icon n="refresh" />Connection test (to confirm)</button> <a href="https://docs.fal.ai/" target="_blank" rel="noopener">Provider documentation</a>
        <div class="note">No network call or secret storage occurs from this panel. To rotate the key, change FAL_KEY in the server environment. The emergency stop is in Platform settings.</div>
    </x-admin.card>
</div>
