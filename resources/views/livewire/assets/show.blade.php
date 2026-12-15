@php($v = $asset->currentVersion)
<div>
    <div class="pagehead">
        <div>
            <div class="eyebrow"><a href="{{ route('assets.index', $project) }}" wire:navigate>← ASSET LIBRARY</a> / {{ strtoupper($asset->folder->name) }}</div>
            <h1 class="ellipsis">{{ $asset->title }}</h1>
            <p class="muted mono">{{ $v?->generatedFilename() }}</p>
        </div>
        <div class="row head-actions">
            @include('partials.status-chip', ['status' => $asset->status])
            @if ($v)<a class="btn" href="{{ route('assets.file', ['version' => $v, 'download' => 1]) }}">↓ Download</a>@endif
        </div>
    </div>
    <x-cgux-bar />

    @if ($notice)<p class="note" role="status">{{ $notice }}</p>@endif

    <div class="detail-grid">
        <div>
            <div class="panel preview">
                @if (! $v)
                    <p class="muted">No file.</p>
                @elseif ($asset->type === 'image')
                    <img src="{{ route('assets.file', $v) }}" alt="{{ $asset->title }}">
                @elseif ($asset->type === 'video')
                    <video controls preload="metadata" src="{{ route('assets.file', $v) }}"></video>
                @elseif ($asset->type === 'audio')
                    <div class="audio-preview"><span aria-hidden="true">♫</span><audio controls preload="metadata" src="{{ route('assets.file', $v) }}"></audio></div>
                @elseif ($v->extension === 'pdf')
                    <iframe class="pdf-frame" src="{{ route('assets.file', $v) }}" title="PDF preview of {{ $asset->title }}"></iframe>
                    <div class="doc-preview pdf-fallback"><span aria-hidden="true">≡</span><p>PDF document</p><a class="btn primary" href="{{ route('assets.file', $v) }}" target="_blank" rel="noopener">Open PDF ↗</a></div>
                @else
                    <div class="doc-preview"><span aria-hidden="true">≡</span><p>.{{ $v->extension }} document · preview not available</p><a class="btn" href="{{ route('assets.file', ['version' => $v, 'download' => 1]) }}">Download to open</a></div>
                @endif
            </div>

            <div class="panel">
                <h4>Review status</h4>
                <p class="muted small-text">Draft → Under Review → Approved / Rejected. Processing is set automatically by background jobs (generation, upscaling).</p>
                <div class="row wrap">
                    @foreach (\App\Models\Asset::STATUSES as $key => $label)
                        @if ($asset->canTransitionTo($key))
                            <button type="button" wire:click="setStatus('{{ $key }}')" @class(['primary' => $key === 'approved', 'danger' => $key === 'rejected'])>
                                {{ match ($key) { 'under_review' => 'Send for review', 'approved' => '✓ Approve', 'rejected' => '✕ Reject', 'draft' => 'Back to draft', default => $label } }}
                            </button>
                        @endif
                    @endforeach
                </div>
                @if ($asset->approvedVersion)
                    <p class="muted small-text" style="margin-top:8px">Approved version pinned: v{{ $asset->approvedVersion->version }}{{ $asset->approved_version_id !== $asset->current_version_id ? ' (not the current version)' : '' }}.</p>
                @endif
            </div>

            <div class="panel">
                <h4>Versions</h4>
                <form wire:submit="uploadVersion" class="version-upload"
                    x-data="{ p: 0, up: false }" x-on:livewire-upload-start="up = true" x-on:livewire-upload-finish="up = false"
                    x-on:livewire-upload-error="up = false" x-on:livewire-upload-progress="p = $event.detail.progress">
                    <label class="field">Replace with a new version ({{ config("cgstudio.asset_types.{$asset->type}.label") }}, max {{ $maxMb }} MB)
                        <input type="file" wire:model="newVersion">
                    </label>
                    <div class="meter" x-show="up"><i :style="`width:${p}%`"></i></div>
                    <label class="field">Version note (optional)<input type="text" wire:model="versionNote" maxlength="255" placeholder="What changed?"></label>
                    @error('newVersion') <span class="error">{{ $message }}</span> @enderror
                    <button type="submit" class="small" wire:loading.attr="disabled" wire:target="newVersion,uploadVersion">⇧ Upload new version</button>
                </form>
                <div class="table-scroll">
                <table class="table">
                    <thead><tr><th>Version</th><th>Original filename</th><th>Size</th><th>Uploaded</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($asset->versions as $ver)
                            <tr wire:key="ver-{{ $ver->id }}" @class(['current-row' => $ver->id === $asset->current_version_id])>
                                <td><b>v{{ $ver->version }}</b>
                                    @if ($ver->id === $asset->current_version_id)<span class="chip">Current</span>@endif
                                    @if ($ver->id === $asset->approved_version_id)<span class="status status-approved">Approved</span>@endif
                                    @if ($ver->note)<br><small class="muted">{{ $ver->note }}</small>@endif
                                </td>
                                <td class="muted">{{ $ver->original_filename }}</td>
                                <td>{{ \App\Support\Format::bytes($ver->size_bytes) }}</td>
                                <td class="muted">{{ $ver->created_at->format('Y-m-d H:i') }}<br><small>{{ $ver->user?->name }}</small></td>
                                <td class="row">
                                    <a class="small-link" href="{{ route('assets.file', ['version' => $ver, 'download' => 1]) }}">↓</a>
                                    @if ($ver->id !== $asset->current_version_id)
                                        <button type="button" class="small" wire:click="makeCurrent({{ $ver->id }})" wire:confirm="Make version {{ $ver->version }} current? Later versions stay in history.">Revert to this</button>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                </div>
            </div>
        </div>

        <div>
            <form class="panel" wire:submit="saveMetadata">
                <h4>Details &amp; filmmaking context</h4>
                <label class="field">Title<input type="text" wire:model="title" maxlength="150">@error('title')<span class="error">{{ $message }}</span>@enderror</label>
                <label class="field">Folder
                    <select wire:model="folder_id">@foreach ($folderOptions as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select>
                </label>
                <label class="field">Context
                    <select wire:model="context">@foreach (\App\Models\Asset::CONTEXTS as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select>
                </label>
                <x-cgux-assign hint="Optional links" help="Optional links to the current project. Image and video links are reference associations, not automatic replacements. Saved with “Save details”.">
                    <div class="grid2 tight">
                        <label class="field">Script / draft<input type="text" wire:model="script_ref" maxlength="60" placeholder="e.g. Draft v3"></label>
                        <label class="field">Character<input type="text" wire:model="character_ref" maxlength="100" placeholder="e.g. Maya"></label>
                        <label class="field">Scene<input type="text" wire:model="scene_ref" maxlength="30" placeholder="e.g. SC01"></label>
                        <label class="field">Shot<input type="text" wire:model="shot_ref" maxlength="30" placeholder="e.g. SH03"></label>
                    </div>
                    <p class="muted small-text">ⓘ These become direct links to script, character, scene and shot records when Modules 2–5 are built.</p>
                </x-cgux-assign>
                <label class="field">Tags (comma separated)<input type="text" wire:model="tagsInput" maxlength="500" placeholder="dusk, harbour, wardrobe"></label>
                <label class="field">Notes<textarea wire:model="description" rows="3" maxlength="5000"></textarea></label>
                @error('folder_id')<span class="error">{{ $message }}</span>@enderror
                <div class="row wrap">
                    <button type="submit" class="primary">Save details</button>
                    <button type="button" wire:click="regenerateName" title="Rebuild the automatic name from scene/shot (save details first)">↻ Rename from scene/shot</button>
                </div>
            </form>

            <div class="panel">
                <h4>File information</h4>
                <dl class="meta">
                    <dt>Generated name</dt><dd class="mono">{{ $v?->generatedFilename() }}</dd>
                    <dt>Original filename</dt><dd>{{ $asset->original_filename }}</dd>
                    <dt>Type</dt><dd>{{ $asset->typeMeta('label') }} · {{ $v?->mime_type }}</dd>
                    <dt>Size</dt><dd>{{ \App\Support\Format::bytes($v?->size_bytes ?? 0) }}</dd>
                    <dt>Owner</dt><dd>{{ $asset->user?->name }}</dd>
                    <dt>Created</dt><dd>{{ $asset->created_at->format('Y-m-d H:i') }}</dd>
                    <dt>Status changed</dt><dd>{{ $asset->status_changed_at?->diffForHumans() }}</dd>
                    <dt>Checksum</dt><dd class="mono ellipsis" title="{{ $v?->checksum_sha256 }}">{{ \Illuminate\Support\Str::limit($v?->checksum_sha256, 16) }}</dd>
                </dl>
            </div>

            <div class="panel">
                <h4>Linked assets</h4>
                <p class="muted small-text">Connect storyboard panels, reference images, start/end frames, generated video and audio.</p>
                @forelse ($asset->outgoingLinks as $l)
                    <div class="link-row" wire:key="out-{{ $l->id }}">
                        <span>{{ \App\Models\Asset::RELATIONS[$l->relation] ?? $l->relation }} → <a href="{{ route('assets.show', [$project, $l->linked_asset_id]) }}" wire:navigate>{{ $l->linkedAsset->title }}</a></span>
                        <button type="button" class="small" wire:click="removeLink({{ $l->id }})" aria-label="Remove link">×</button>
                    </div>
                @empty
                @endforelse
                @foreach ($asset->incomingLinks as $l)
                    <div class="link-row" wire:key="in-{{ $l->id }}">
                        <span><a href="{{ route('assets.show', [$project, $l->asset_id]) }}" wire:navigate>{{ $l->asset->title }}</a> {{ strtolower(\App\Models\Asset::RELATIONS[$l->relation] ?? $l->relation) }} this</span>
                        <button type="button" class="small" wire:click="removeLink({{ $l->id }})" aria-label="Remove link">×</button>
                    </div>
                @endforeach
                @if ($asset->outgoingLinks->isEmpty() && $asset->incomingLinks->isEmpty())<p class="muted small-text">No links yet.</p>@endif

                <form wire:submit="addLink" class="link-form">
                    <select wire:model="linkRelation" aria-label="Relationship">@foreach (\App\Models\Asset::RELATIONS as $key => $label)<option value="{{ $key }}">This asset {{ strtolower($label) }}…</option>@endforeach</select>
                    <select wire:model="linkAssetId" aria-label="Asset to link">
                        <option value="">Choose asset…</option>
                        @foreach ($linkable as $la)<option value="{{ $la->id }}">{{ $la->title }} ({{ config("cgstudio.asset_types.{$la->type}.label") }})</option>@endforeach
                    </select>
                    @error('linkAssetId')<span class="error">{{ $message }}</span>@enderror
                    <button type="submit" class="small">＋ Link</button>
                </form>
            </div>

            <div class="panel">
                <h4>History</h4>
                @forelse ($activity as $act)
                    <p class="activity"><small class="muted">{{ $act->created_at->diffForHumans() }} · {{ $act->user?->name }}</small><br>{{ $act->description }}</p>
                @empty
                    <p class="muted small-text">No activity.</p>
                @endforelse
            </div>

            <div class="panel danger-zone">
                <h4>Delete asset</h4>
                @if ($asset->status === 'approved')
                    <p class="muted small-text"><span class="limited">⚠</span> Approved assets are protected and cannot be deleted.</p>
                @else
                    <p class="muted small-text">Permanently deletes the asset and all {{ $asset->versions->count() }} versions.</p>
                    <button type="button" class="danger" wire:click="deleteAsset" wire:confirm="Permanently delete “{{ $asset->title }}” and all its versions? This cannot be undone.">Delete asset</button>
                @endif
            </div>
        </div>
    </div>
</div>
