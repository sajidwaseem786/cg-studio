<div>
    <div class="pagehead">
        <div>
            <div class="eyebrow">PROJECT / {{ strtoupper($project->title) }}</div>
            <h1>Environments</h1>
            <p class="muted">Locations and props of the film. Start with the settings, approve one master reference, then add the views you need.</p>
        </div>
        <span class="pagebadge">Stage 02 · Prepare Production</span>
    </div>
    @if ($notice)<p class="note" role="status">{{ $notice }}</p>@endif

    <div class="grid2">
        <form class="panel" wire:submit="create">
            <h4>New environment — settings first</h4>
            <label class="field">Environment name<input type="text" wire:model="name" maxlength="150" placeholder="e.g. Downtown">@error('name')<span class="error">{{ $message }}</span>@enderror</label>
            <label class="field">Description<textarea wire:model="description" rows="2" maxlength="3000"></textarea></label>
            <details><summary>More settings (country, era, terrain, weather, continuity rules …)</summary>
                <div class="grid2 tight">
                    @foreach (config('v1412.environment_settings') as $k)
                        <label class="field">{{ ucfirst(str_replace('_', ' ', $k)) }}
                            @if ($k === 'setting')<select wire:model="settings.setting"><option value="">—</option><option>Interior</option><option>Exterior</option><option>Interior and exterior</option></select>
                            @else<input type="text" wire:model="settings.{{ $k }}" maxlength="300">@endif
                        </label>
                    @endforeach
                </div>
            </details>
            <button type="submit" class="primary">＋ Create environment</button>
        </form>
        <div class="panel">
            <h4>From the approved screenplay</h4>
            <p class="muted small-text">Loads locations, props and character descriptions from the approved breakdown. You review every change first; manual and approved values are never replaced. Free.</p>
            <button type="button" wire:click="reviewScreenplay">⇩ Review screenplay information</button>
            @if ($review)
                <div class="v35-scroll" style="max-height:260px;margin-top:10px">
                    <table class="cg142-table"><thead><tr><th>Item</th><th>Field</th><th>From screenplay</th><th>Action</th></tr></thead><tbody>
                        @foreach ($review as $c)
                            <tr><td>{{ $c['code'] ? $c['code'].' — ' : '' }}{{ $c['name'] }} <small class="muted">{{ $c['entity'] }}</small></td><td>{{ $c['field'] }}</td>
                                <td>{{ \Illuminate\Support\Str::limit($c['incoming'], 60) }}</td>
                                <td>{{ ['create' => 'Create', 'fill' => 'Fill empty field', 'update' => 'Update (screenplay value)', 'kept_manual' => 'Keep — edited by hand', 'kept_approved' => 'Keep — approved'][$c['action']] }}</td></tr>
                        @endforeach
                    </tbody></table>
                </div>
                <button type="button" class="primary" wire:click="applyScreenplay">Apply reviewed changes</button>
                <button type="button" wire:click="$set('review', null)">Cancel</button>
            @endif
        </div>
    </div>

    <div class="panel">
        <div class="row between"><h4>Locations</h4><input type="search" wire:model.live.debounce.300ms="search" placeholder="Search by name or ENV-…" aria-label="Search environments"></div>
        @if ($envs->isEmpty())
            <p class="muted">No environments yet.</p>
        @else
            <div class="character-grid">
                @foreach ($envs as $e)
                    <a href="{{ route('environments.show', [$project, $e]) }}" wire:navigate class="character-card" wire:key="env-{{ $e->id }}">
                        <div class="character-portrait">
                            @if ($e->master?->currentVersion)<img src="{{ route('assets.file', $e->master->currentVersion) }}" alt="{{ $e->name }} master reference" loading="lazy">
                            @else<span aria-hidden="true">◇</span><small>No master reference</small>@endif
                        </div>
                        <div class="character-card-body">
                            <b>{{ $e->label() }}</b>
                            <small class="muted">{{ $e->masterApproved() ? 'Master approved' : 'Master not approved' }} · {{ $e->views_count }} view(s){{ $e->is_location_preset ? ' · location preset' : '' }}</small>
                        </div>
                    </a>
                @endforeach
            </div>
        @endif
    </div>

    <div class="panel">
        <h4>Props</h4>
        @if ($props->isEmpty())<p class="muted small-text">No props yet. They are loaded from the approved screenplay.</p>
        @else
            <table class="cg142-table"><thead><tr><th>ID</th><th>Name</th><th>Scenes</th><th>Source</th></tr></thead><tbody>
                @foreach ($props as $p)<tr><td>{{ $p->display_code }}</td><td>{{ $p->name }}</td><td>{{ implode(', ', $p->scenes ?? []) }}</td><td>{{ ($p->origin['name'] ?? '') === 'screenplay' ? 'Screenplay' : 'Manual' }}</td></tr>@endforeach
            </tbody></table>
        @endif
    </div>
</div>
