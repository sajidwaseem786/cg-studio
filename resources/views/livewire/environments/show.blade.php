<div>
    <div class="pagehead">
        <div>
            <div class="eyebrow">PROJECT / {{ strtoupper($project->title) }} / <a href="{{ route('environments.index', $project) }}" wire:navigate>ENVIRONMENTS</a></div>
            <h1>{{ $environment->label() }}</h1>
            <p class="muted">Approve the master reference first. Every other view is made from it and must keep the same geometry, doors, windows, landmarks and object positions.</p>
        </div>
        <span class="pagebadge">{{ $environment->masterApproved() ? 'Master approved' : 'Master not approved' }}</span>
    </div>
    @if ($notice)<p class="note" role="status">{{ $notice }}</p>@endif
    @if ($error)<p class="error" role="alert">{{ $error }}</p>@endif

    <form class="panel" wire:submit="saveSettings">
        <h4>Environment settings</h4>
        <label class="field">Description<textarea wire:model="description" rows="2" maxlength="3000"></textarea></label>
        <div class="grid2 tight">
            @foreach (config('v1412.environment_settings') as $k)
                <label class="field">{{ ucfirst(str_replace('_', ' ', $k)) }}
                    @if (($environment->origin['settings.'.$k] ?? null) === 'screenplay')<small class="muted">from the screenplay</small>@endif
                    <input type="text" wire:model="settings.{{ $k }}" maxlength="300"></label>
            @endforeach
        </div>
        <button type="submit">Save settings</button>
        <button type="button" wire:click="saveAsPreset" @disabled(! $environment->masterApproved()) title="Needs an approved master reference">☆ Save as location preset</button>
    </form>

    <div class="panel">
        <div class="row between">
            <h4>Views to generate <small class="muted">({{ count($environment->selected_views ?? []) }} of 28 selected)</small></h4>
            <div class="row" role="group" aria-label="View selection">
                @foreach (['all' => 'ALL', 'none' => 'NONE', 'custom' => 'CUSTOM'] as $m => $l)
                    <button type="button" wire:click="select('{{ $m }}')" aria-pressed="{{ $environment->view_selection === $m ? 'true' : 'false' }}" @class(['filter-button', 'active' => $environment->view_selection === $m])>{{ $l }}</button>
                @endforeach
            </div>
        </div>
        <p class="muted small-text">This selection only decides which views are generated. Continuity rules are set in the settings above.
            @unless (config('v1412.environment_views_active'))<b>The 28-view catalogue is a proposal pending the owner's approval: upload and Quick Load work now; AI generation opens after approval.</b>@endunless</p>
        <div class="cg142-views">
            @foreach ($catalogue as $key => $v)
                @php($row = $views->get($key)) @php($asset = $row?->asset) @php($sel = in_array($key, $environment->selected_views ?? [], true))
                <div @class(['cg142-view', 'sel' => $sel]) wire:key="v-{{ $key }}">
                    @if ($asset?->currentVersion)<img src="{{ route('assets.file', $asset->currentVersion) }}" alt="{{ $v['name'] }}" loading="lazy">@else{!! \App\Services\Environments\EnvironmentService::svg($v) !!}@endif
                    <label class="row"><input type="checkbox" @checked($sel) wire:click="toggle('{{ $key }}')"> <b>{{ str_pad($v['n'], 2, '0', STR_PAD_LEFT) }}. {{ $v['name'] }}</b></label>
                    <small title="{{ $v['instruction'] }}">{{ $v['camera'] }}</small>
                    <small>
                        @if (! $asset) Not added
                        @elseif ($asset->approved_version_id) Approved v{{ $asset->approvedVersion?->version }}{{ $asset->current_version_id !== $asset->approved_version_id ? ' · new v'.$asset->currentVersion?->version.' pending' : '' }}
                        @else {{ $asset->statusLabel() }} · v{{ $asset->currentVersion?->version }} @endif
                    </small>
                    <div class="row">
                        @php($locked = $key !== 'master' && ! $environment->masterApproved())
                        <label class="cg142-icon" tabindex="0" title="{{ $locked ? 'Approve the master reference first' : 'Upload an image (max '.config('cgstudio.max_upload_mb').' MB)' }}" aria-disabled="{{ $locked ? 'true' : 'false' }}" @keydown.enter.prevent="$el.querySelector('input').click()"><svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="M12 16V4m-5 5 5-5 5 5M4 20h16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg><span class="sr-only">Upload {{ $v['name'] }}</span>
                            <input type="file" accept="image/*" wire:model="uploads.{{ $key }}" hidden @disabled($locked)></label>
                        <x-icon-btn icon="quickload" label="Quick Load {{ $v['name'] }}" :disabled="$locked"
                            @click="$dispatch('open-quick-load', {target: 'envview:{{ $key }}', type: 'image', multiple: false, tab: 'load'})" />
                        @if ($asset && $asset->status === 'under_review')
                            <button type="button" class="small primary" wire:click="review('{{ $key }}', 'approved')" aria-label="Approve {{ $v['name'] }}">✓ Approve</button>
                            <x-icon-btn icon="remove" label="Reject {{ $v['name'] }}" wire:click="review('{{ $key }}', 'rejected')" />
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    <div class="panel">
        <h4>Generate selected views</h4>
        <p class="muted small-text">{{ count(array_diff($pending, ['master'])) }} selected view(s) still need an image. Approved views are skipped unless you tick Regenerate. One quotation covers the whole batch; nothing is charged before you confirm.</p>
        <label class="row"><input type="checkbox" wire:model.live="regenerate"> Regenerate approved views too</label>
        <button type="button" wire:click="requestQuote">Get quotation</button>
        @if ($quote)
            <p class="quoteamount">{{ $quote['coins'] }}</p>
            <button type="button" class="primary" wire:click="generate" wire:confirm="Generate the selected views for {{ $quote['coins'] }}?">Confirm and generate</button>
        @endif
    </div>
    <livewire:media.quick-load :project-id="$project->id" wire:key="ql-env-{{ $environment->id }}" />
</div>
