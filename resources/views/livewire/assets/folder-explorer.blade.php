<div>
    <div class="pagehead">
        <div>
            <div class="eyebrow">PROJECT / {{ strtoupper($project->title) }}</div>
            <h1>{{ $folder?->name ?? 'Project folders' }}</h1>
            <p class="muted">{{ $folder ? ($trail[0]->purpose ?? 'Subfolder') : 'Six default production folders. Add subfolders inside them as needed.' }}</p>
        </div>
        <a href="{{ route('assets.index', ['project' => $project, 'folder' => $folder?->id]) }}" wire:navigate class="btn">▧ Library view</a>
    </div>

    <nav class="crumbs" aria-label="Folder path">
        <a href="{{ route('folders.show', $project) }}" wire:navigate>{{ $project->title }}</a>
        @foreach ($trail as $t)
            <span aria-hidden="true">/</span>
            <a href="{{ route('folders.show', [$project, $t]) }}" wire:navigate @if ($loop->last) aria-current="page" @endif>{{ $t->name }}</a>
        @endforeach
    </nav>

    @error('folders') <p class="error panel">{{ $message }}</p> @enderror

    @if ($children->isNotEmpty() || $folder)
        <div class="folder-grid">
            @foreach ($children as $c)
                <div class="folder-card panel" wire:key="folder-{{ $c->id }}">
                    @if ($renamingId === $c->id)
                        <form wire:submit="renameFolder" class="row">
                            <input type="text" wire:model="renameTo" maxlength="100" aria-label="New folder name" autofocus>
                            <button type="submit" class="primary small">Save</button>
                            <button type="button" class="small" wire:click="$set('renamingId', null)">Cancel</button>
                        </form>
                        @error('renameTo') <span class="error">{{ $message }}</span> @enderror
                    @else
                        <a href="{{ route('folders.show', [$project, $c]) }}" wire:navigate class="folder-link">
                            <span class="folder-icon" aria-hidden="true">▣</span>
                            <b>{{ $c->name }}</b>
                            <small class="muted">{{ $c->asset_count }} {{ \Illuminate\Support\Str::plural('asset', $c->asset_count) }}@if ($c->subfolder_count) · {{ $c->subfolder_count }} {{ \Illuminate\Support\Str::plural('subfolder', $c->subfolder_count) }}@endif</small>
                            @if ($c->purpose)<small class="muted">{{ $c->purpose }}</small>@endif
                        </a>
                        @unless ($c->is_default)
                            <div class="row">
                                <button type="button" class="small" wire:click="startRename({{ $c->id }})">✎ Rename</button>
                                <button type="button" class="small danger" wire:click="deleteFolder({{ $c->id }})" wire:confirm="Delete the empty folder “{{ $c->name }}”?">Delete</button>
                            </div>
                        @endunless
                    @endif
                </div>
            @endforeach

            @if ($folder)
                <form wire:submit="createFolder" class="folder-card panel new-folder">
                    <label class="field">New subfolder in {{ $folder->name }}
                        <input type="text" wire:model="newFolder" maxlength="100" placeholder="e.g. Scene 01 · Harbour">
                    </label>
                    @error('newFolder') <span class="error">{{ $message }}</span> @enderror
                    <button type="submit" class="small">＋ Add subfolder</button>
                </form>
            @endif
        </div>
    @endif

    @if (! $folder)
        <p class="note">ⓘ Scene and character subfolders will be created automatically from the screenplay once Screenplay &amp; Script Analysis (Module 2) is available. Until then, add subfolders manually inside a default folder.</p>
    @else
        <livewire:assets.uploader :project="$project" :folder="$folder" :key="'uploader-'.$folder->id" />

        <h3>Files in this folder</h3>
        @if ($assets->isEmpty())
            <div class="empty-state panel"><p class="muted">No files here yet. Drop files into the uploader above.</p></div>
        @else
            <div class="asset-grid">
                @foreach ($assets as $a)
                    @include('partials.asset-card', ['asset' => $a])
                @endforeach
            </div>
        @endif
    @endif
</div>
