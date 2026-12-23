{{-- Route 02 — Quick Creation (Studio Master V1.40 page-02). --}}
<div>
    @include('livewire.quick.partials.head', ['h' => 'Quick Creation', 'lead' => 'Create without opening a film project',
        'guide' => 'Create an image, video, character, environment or sound without opening a production. Review saved standalone creations in My creations; project assignment options depend on the tool.'])
    <div class="studio-screen">
        {{-- V1.40 UX amendment: Universal Preset Manager entry on the hub (prepended, as in the prototype). --}}
        <div class="panel"><div class="v32-row"><div class="v32-grow"><h3>Universal Preset Manager</h3><p>Use the same approved presets as Project production. Select a Quick Creation tool to apply a compatible preset independently.</p></div><a class="btn" href="{{ route('presets.index') }}" wire:navigate data-qc-settings>Open Preset Settings</a></div></div>
        <div class="tiles">
            @foreach ([['quick.image', 1, 'Image'], ['quick.video', 2, 'Video'], ['quick.character', 3, 'Character'], ['quick.environment', 4, 'Environment'], ['quick.performance', 5, 'Voice / Performance'], ['quick.sound', 6, 'Sound / Music']] as [$route, $n, $label])
                <a class="btn tile launch-card" href="{{ route($route) }}" wire:navigate><x-quick-art :n="$n" :art="'hub.'.substr($route, 6)" /><span>{{ $label }}</span><small>Open workspace →</small></a>
            @endforeach
        </div>
        <div class="note">Standalone creations · saved to your library · copy or import into a project from My creations</div>
        {{-- V1.43 AM-047: the same writing preparation, optional and standalone (never a full screenplay requirement). --}}
        <div class="panel cg143-entry-panel"><h4>✦ Prepare from writing <small class="muted">optional</small></h4>
            <p>Develop an idea, or pull characters, environments and props out of a short text. Prepared drafts stay in your Quick Creation space until you transfer them to a project.</p>
            <div class="row" style="gap:8px;flex-wrap:wrap">
                <button type="button" x-on:click="Livewire.dispatch('open-writing-composer', {tab: 'write', insert: 'create'})">Create Writing</button>
                <button type="button" x-on:click="Livewire.dispatch('open-writing-composer', {tab: 'write', insert: 'analyse'})">Analyse Writing</button>
            </div>
        </div>
        <div class="panel"><h4>My creations</h4><p>Review and reuse your saved creations.@if ($count) {{ $count }} saved.@endif</p><a class="btn" href="{{ route('quick.library') }}" wire:navigate>Open library →</a></div>
    </div>
    <livewire:writing.composer :project="$quickProject" wire:key="w143-quick" />
    <livewire:media.quick-load wire:key="ql-quick-hub" />
</div>
