{{-- My creations (page-library) · V1.41 AM-006/007/009/010/012/014/017. --}}
<div>
    @include('livewire.quick.partials.head', ['h' => 'My creations', 'lead' => 'Browse your generation results and saved assets.',
        'action' => '<a class="btn" href="'.route('quick.index').'" wire:navigate>New creation</a>',
        'guide' => 'Personal Quick Creation media and each project are separate environments with their own history, approvals and versions. Search, compare, copy or move media between them explicitly; approving or rejecting is always your decision.'])

    {{-- AM-007 environment views (separate storage, not merged) --}}
    <nav class="v141-env" aria-label="Environment">
        <a @class(['btn', 'primary' => $env === 'quick']) aria-current="{{ $env === 'quick' ? 'page' : 'false' }}" href="{{ route('quick.library', ['env' => 'quick', 'tab' => $tab]) }}" wire:navigate>Quick Creation ({{ $counts['quick'] }})</a>
        @foreach ($projects as $p)
            <a @class(['btn', 'primary' => $env === (string) $p->id]) aria-current="{{ $env === (string) $p->id ? 'page' : 'false' }}" href="{{ route('quick.library', ['env' => $p->id, 'tab' => $tab]) }}" wire:navigate>Project · {{ $p->title }} ({{ $counts[$p->id] ?? 0 }})</a>
        @endforeach
    </nav>
    <div class="toolbar" role="tablist">
        @foreach (['media' => 'Media', 'history' => 'Job history', 'settings' => 'Naming'] as $t => $l)
            <button type="button" role="tab" @class(['primary' => $tab === $t]) aria-selected="{{ $tab === $t ? 'true' : 'false' }}" wire:click="$set('tab', '{{ $t }}')">{{ $l }}</button>
        @endforeach
    </div>

    @if ($tab === 'settings')
        <div class="panel">
            <h4>Personal pre-name (Quick Creation)</h4>
            <p class="v141-muted">New Quick Creation media are named <span class="v141-mono">PRE-NAME_0001_V01</span>. Project media are named from the production hierarchy (e.g. <span class="v141-mono">{{ $projects->first()?->productionCode() ?? 'TLH' }}_SC03_SH005_V01</span>). Original file names and IDs are always kept; approved media are never renamed.</p>
            <div class="row" style="gap:8px;flex-wrap:wrap"><label class="field" style="margin:0">Pre-name<input type="text" maxlength="24" wire:model="prefix" placeholder="HARBOUR"></label><button type="button" class="primary" wire:click="savePrefix">Save pre-name</button></div>
        </div>
    @elseif ($tab === 'history')
        {{-- AM-017 job history: year/month groups, search and filters, retention --}}
        <div class="panel">
            <h4>Job history · {{ \App\Services\Media\TransferService::label($envP) }}</h4>
            <div class="v141-filters">
                <label>Job ID<input type="search" wire:model.live.debounce.300ms="hId" placeholder="JOB-202612-…"></label>
                <label>Month<input type="month" wire:model.live="hMonth"></label>
                <label>Status<select wire:model.live="hStatus"><option value="">All</option>@foreach (\App\Models\AiGeneration::STATUSES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></label>
                <label>Media<select wire:model.live="hType"><option value="">All</option>@foreach (\App\Services\History\HistoryService::MEDIA as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></label>
                <label>Model<select wire:model.live="hModel"><option value="">All</option>@foreach ($models as $m)<option value="{{ $m }}">{{ \App\Support\ProviderText::model($m) }}</option>@endforeach</select></label>
            </div>
            <div class="row" style="gap:12px;flex-wrap:wrap;align-items:center">
                <label class="v141-toggle"><input type="checkbox" @checked($auto) wire:click="setAuto({{ $auto ? 'false' : 'true' }})"> Automatic deletion after 5 years (rolling, from creation)</label>
                <button type="button" wire:click="previewDeleteAll">Delete all history…</button>
            </div>
            @if ($deletePreview)
                <div class="resultcard" role="alertdialog" aria-label="Confirm delete all">
                    <b>Delete {{ $deletePreview['eligible'] }} history record(s) in {{ \App\Services\Media\TransferService::label($envP) }}?</b>
                    <p class="muted">{{ $deletePreview['protected'] }} active or pending job(s) are protected and will be kept. Generated media, coin transactions and audit records are never deleted. Job IDs are not reused.</p>
                    <div class="toolbar"><button type="button" wire:click="$set('deletePreview', null)">Cancel</button><button type="button" class="primary" wire:click="deleteAll" @disabled(! $deletePreview['eligible'])>Delete {{ $deletePreview['eligible'] }} record(s)</button></div>
                </div>
            @endif
            <p class="v141-muted">Months are grouped in UTC.</p>
            @forelse ($groups as $month => $jobs)
                <details class="v141-month" @if ($loop->first) open @endif>
                    <summary>{{ \Illuminate\Support\Carbon::createFromFormat('Y-m', $month)->format('F Y') }} · {{ $jobs->count() }} job(s)</summary>
                    <table>
                        <thead><tr><th>Job ID</th><th>Created</th><th>What</th><th>Model</th><th>Status</th><th>Coins</th></tr></thead>
                        <tbody>
                            @foreach ($jobs as $j)
                                <tr wire:key="job-{{ $j->id }}"><td class="v141-mono">{{ $j->display_id ?? '#'.$j->id }}</td><td>{{ $j->created_at->format('Y-m-d H:i') }}</td>
                                    <td>{{ $j->purposeLabel() }}</td><td>{{ \App\Support\ProviderText::model($j->model) }}</td><td>{{ $j->statusLabel() }}</td><td>{{ $j->coins !== null ? number_format($j->coins) : '—' }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </details>
            @empty
                <p class="v141-muted">No jobs match.</p>
            @endforelse
        </div>
    @else
        @foreach ($running as $g)<x-gen-progress :gen="$g" />@endforeach
        <div class="panel">
            <div class="v141-filters">
                <label>Search<input type="search" wire:model.live.debounce.300ms="search" placeholder="Name, pre-name, file or description"></label>
                <label class="v141-toggle" style="align-self:center"><input type="checkbox" wire:model.live="everywhere"> All my environments</label>
                <label>Type<select wire:model.live="kind"><option value="">All</option>@foreach (\App\Models\QuickCreation::KINDS as $k => [$icon, $l])<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></label>
                <label>Pre-name<select wire:model.live="prefixFilter"><option value="">All</option>@foreach ($prefixes as $px)<option value="{{ $px }}">{{ $px }}</option>@endforeach</select></label>
                <label>View<select wire:model.live="mode"><option value="compact">Compact</option><option value="detailed">Detailed</option><option value="list">List</option></select></label>
                <label>Per page<select wire:model.live="perPage">@foreach (config('cgstudio.media.page_sizes', [8, 12, 24, 48]) as $n)<option value="{{ $n }}">{{ $n }}</option>@endforeach</select></label>
                <details class="v141-gear" wire:ignore.self><summary title="Card details" aria-label="Card details">☰</summary>
                    <div class="v141-menu"><b>Show on cards</b>
                        @foreach (['name' => 'Name', 'hierarchy' => 'Production hierarchy', 'version' => 'Version', 'model' => 'Model & job', 'dimensions' => 'Dimensions', 'duration' => 'Duration / FPS / audio', 'format' => 'Format', 'size' => 'File size', 'date' => 'Date', 'creator' => 'Creator', 'status' => 'Status', 'rating' => 'Rating', 'coins' => 'Coins'] as $f => $l)
                            <label class="v141-toggle" style="display:flex"><input type="checkbox" value="{{ $f }}" wire:model.live="fields"> {{ $l }}</label>
                        @endforeach
                    </div>
                </details>
            </div>
            @if ($everywhere && trim($search) !== '')<p class="v141-muted">Search across your environments. To use a result here, copy it to this environment first.</p>@endif

            @if ($item)
                <div class="resultcard" @if ($item->status === 'generating') wire:poll.5s @endif>
                    <h4>{{ $item->code() }} · {{ $item->title }}</h4>
                    <div class="v141-frame" x-data x-bind:class="$store.cgGuides.classes()"><x-quick-media :asset="in_array($item->status, ['generating', 'failed', 'cancelled'], true) ? null : $item->asset" :n="1" /><span class="v141-guides"><i></i></span></div>
                    <x-guides-toggle />
                    <p><span class="tag">{{ \App\Models\QuickCreation::STATUSES[$item->status] ?? $item->status }}</span>
                        @if ($item->data['model'] ?? null)<span class="tag">{{ \App\Support\ProviderText::model($item->data['model']) }}</span>@endif
                        @if ($item->generation?->display_id)<span class="tag v141-mono">{{ $item->generation->display_id }}</span>@endif
                        @if (isset($item->data['coins']) || isset($item->data['estimate']))<span class="tag">{{ number_format((int) ($item->data['coins'] ?? \App\Support\Coins::of((float) $item->data['estimate']))) }} coins</span>@endif
                        @if ($item->asset)<span class="tag">{{ $item->asset->versions->count() }} {{ \Illuminate\Support\Str::plural('version', $item->asset->versions->count()) }}</span>@endif</p>
                    @if ($item->generation)<x-gen-progress :gen="$item->generation" />@endif
                    @if ($item->status === 'failed')<p class="note">{{ \App\Support\ProviderText::neutral($item->generation?->error) ?: 'The AI request failed. Nothing was saved.' }}</p>@endif
                    @if ($item->data['prompt'] ?? null)<p class="muted">{{ \Illuminate\Support\Str::limit($item->data['prompt'], 400) }}</p>@endif
                    @if (in_array($item->kind, ['character', 'environment'], true))
                        <p class="muted">{{ count($item->versions()) }} saved {{ \Illuminate\Support\Str::plural('version', count($item->versions())) }}.</p>
                    @endif
                    <div class="toolbar">
                        @if (in_array($item->status, ['pending', 'uploaded', 'rejected', 'approved'], true) && $item->asset && ! in_array($item->kind, ['character', 'environment'], true))
                            @if ($item->status !== 'approved')<button type="button" class="primary" wire:click="review({{ $item->id }}, 'approved')">Approve</button>@endif
                            @if ($item->status !== 'rejected')<button type="button" wire:click="review({{ $item->id }}, 'rejected')">Reject</button>@endif
                        @endif
                        @if ($item->asset?->type === 'image' && ! in_array($item->status, ['failed'], true))
                            <a class="btn" href="{{ route('quick.video', ['start' => $item->asset_id]) }}" wire:navigate>Use as start frame</a>
                            <a class="btn" href="{{ route('quick.image', ['ref' => [$item->asset_id]]) }}" wire:navigate>Use as image reference</a>
                            <a class="btn" href="{{ route('quick.performance', ['target' => $item->asset_id]) }}" wire:navigate>Use as performance target</a>
                            <button type="button" x-on:click="$dispatch('open-quick-load', { target: 'compare', type: 'image', after: {{ $item->asset_id }}, tab: 'compare' })">⇆ Compare</button>
                        @endif
                        @if ($item->kind === 'character')<a class="btn" href="{{ route('quick.character', ['id' => $item->id]) }}" wire:navigate>Open character</a>@endif
                        @if ($item->kind === 'environment')<a class="btn" href="{{ route('quick.environment', ['id' => $item->id]) }}" wire:navigate>Open location</a>@endif
                        @if ($item->asset?->currentVersion)<a class="btn" href="{{ route('assets.file', $item->asset->currentVersion) }}" download>Download</a>@endif
                        @if ($item->asset_id)<button type="button" wire:click="$set('selected', [{{ $item->asset_id }}])">Copy / move…</button>@endif
                        <button type="button" wire:click="show(null)">Close</button>
                    </div>
                </div>
            @endif

            <div @class(['v141-grid', $mode]) id="creationlist" @if ($running->isNotEmpty()) wire:poll.5s @endif>
                @foreach ($assets as $a)
                    @php $qc = $qcs[$a->id] ?? null; $foreign = $a->project_id !== $envP->id; @endphp
                    <x-media-card :asset="$a" :qc="$qc" :mode="$mode" :fields="$fields" :pick="$foreign ? null : 'selected'" :selected="in_array($a->id, $selected)"
                        :crumbs="$foreign || $everywhere ? \App\Services\Media\TransferService::label($a->project).($a->folder ? ' › '.$a->folder->name : '') : null" wire:key="card-{{ $a->id }}">
                        @if ($qc && ! $foreign)<button type="button" wire:click="show({{ $qc->id }})">Open</button>@endif
                        @if (! $qc && ! $foreign && ! $envP->isQuick())<a class="btn" href="{{ route('assets.show', [$envP, $a]) }}" wire:navigate>Open</a>@endif
                        @if ($a->currentVersion)<a class="btn" href="{{ route('assets.file', $a->currentVersion) }}" download title="Download">⬇</a>@endif
                        @if ($foreign)<button type="button" wire:click="$set('dest', '{{ $envP->id }}'); $set('selected', [{{ $a->id }}])" title="Copy to this environment">Copy here…</button>@endif
                    </x-media-card>
                @endforeach
            </div>
            @if ($assets->isEmpty())<div class="panel" id="emptylibrary">No creations {{ $search !== '' ? 'match this search' : 'yet' }}. Try Image Creation or Video Creation.</div>@endif
            @if ($pages > 1)
                <div class="v141-pager" style="margin-top:10px">
                    <button type="button" wire:click="go(1)" @disabled($page <= 1)>«</button><button type="button" wire:click="go({{ $page - 1 }})" @disabled($page <= 1)>‹</button>
                    <span>Page {{ $page }} of {{ $pages }} · {{ $total }} item(s)</span>
                    <button type="button" wire:click="go({{ $page + 1 }})" @disabled($page >= $pages)>›</button><button type="button" wire:click="go({{ $pages }})" @disabled($page >= $pages)>»</button>
                </div>
            @endif
        </div>

        {{-- AM-007 explicit transfer (copy default; move only after validation) --}}
        <div class="panel">
            <h4>Copy or move · {{ count($selected) }} selected</h4>
            <p class="v141-muted">Copy is the default. A move happens only after the copy succeeded and the source has no approved version, delivery or links. Free — nothing is generated; nothing syncs automatically; the copy needs its own approval.</p>
            <div class="v141-filters">
                <label>Destination<select wire:model.live="dest"><option value="">Choose…</option>@foreach ($destinations as $d)<option value="{{ $d->id }}">{{ \App\Services\Media\TransferService::label($d) }}</option>@endforeach</select></label>
                <label>Mode<select wire:model.live="transferMode"><option value="copy">Copy (keep source)</option><option value="move">Move (validated)</option></select></label>
                @if ($shots->isNotEmpty())<label>Assign to shot<select wire:model="transferShot"><option value="">None</option>@foreach ($shots as $sh)<option value="{{ $sh->id }}">{{ $sh->code() }}</option>@endforeach</select></label>@endif
                <button type="button" class="primary" wire:click="transfer" wire:confirm="{{ $transferMode === 'move' ? 'Move' : 'Copy' }} {{ count($selected) }} item(s)?" @disabled(! $selected || ! $dest)>{{ $transferMode === 'move' ? 'Move' : 'Copy' }}</button>
                @if ($selected)<button type="button" wire:click="$set('selected', [])">Clear selection</button>@endif
            </div>
        </div>

        {{-- AM-014 Universal Import (local files into the current environment) --}}
        <div class="panel">
            <h4>Import to {{ \App\Services\Media\TransferService::label($envP) }}</h4>
            <p class="v141-muted">Up to {{ config('cgstudio.max_upload_mb') }} MB per file. Free. Type, storage and duplicate checks run on the server. Media from your other environments: use Copy above.</p>
            <div class="v141-filters">
                <label>File<input type="file" wire:model="importFile" accept="image/*,video/*,audio/*"></label>
                @if ($envShots->isNotEmpty())<label>Assign to shot<select wire:model="transferShot"><option value="">None</option>@foreach ($envShots as $sh)<option value="{{ $sh->id }}">{{ $sh->code() }}</option>@endforeach</select></label>@endif
                <button type="button" class="primary" wire:click="import" wire:loading.attr="disabled" wire:target="importFile,import">Import</button>
                <span wire:loading wire:target="importFile" class="v141-muted">Uploading…</span>
            </div>
            @error('importFile')<p class="error">{{ $message }}</p>@enderror
        </div>
        <livewire:media.quick-load :project-id="$envP->isQuick() ? null : $envP->id" wire:key="ql-{{ $envP->id }}" />
    @endif
</div>
