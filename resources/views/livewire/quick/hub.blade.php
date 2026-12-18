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
        <div class="panel"><h4>My creations</h4><p>Review and reuse your saved creations.@if ($count) {{ $count }} saved.@endif</p><a class="btn" href="{{ route('quick.library') }}" wire:navigate>Open library →</a></div>
    </div>
</div>
