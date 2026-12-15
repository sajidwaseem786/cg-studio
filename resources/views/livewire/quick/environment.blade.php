{{-- Route 06 — Environment Creation (page-06). --}}
<div>
    @include('livewire.quick.partials.head', ['h' => 'Environment Creation', 'lead' => 'Build reusable locations and worlds',
        'guide' => 'Define the location, atmosphere and continuity details before creating reference images. Use the 3D World workspace to rehearse spatial relationships and camera paths.'])
    @include('livewire.quick.partials.versions', ['kindLabel' => 'location'])
    <div class="studio-screen">
        <div class="w29" style="margin:0 0 12px"><div class="bar">
            @if ($film)<a class="btn" href="{{ route('world.index', $film) }}" wire:navigate>◇ 3D World, Blocking &amp; Camera Rehearsal</a>@else<button type="button" disabled title="The 3D World belongs to a film project. Create a project first.">◇ 3D World, Blocking &amp; Camera Rehearsal</button>@endif
            <small style="color:#9bb1be">Scout camera paths and capture action references.@if ($film) Opens in {{ $film->title }}.@endif</small>
        </div></div>
        <div class="split">
            <div>
                <div class="panel">
                    <h4>Location reference board</h4>
                    <div class="tiles">
                        @foreach ($slots as $s => $label)
                            @php $a = $refs[$s] ? \App\Models\Asset::with('currentVersion')->find($refs[$s]) : null; @endphp
                            <button aria-pressed="{{ $slot === $s ? 'true' : 'false' }}" @class(['tile', 'pick', 'selected' => $slot === $s]) type="button" wire:click="$set('slot', '{{ $s }}')"><x-quick-media :asset="$a" :n="$loop->iteration" :controls="false" :art="'environment.'.$s" /><span>{{ $label }}</span><small>Visual reference · {{ $slot === $s ? 'Selected' : 'Select' }}</small></button>
                        @endforeach
                    </div>
                    @if ($refs[$slot] ?? null)<button type="button" wire:click="clearRef('{{ $slot }}')">Clear {{ strtolower($slots[$slot]) }}</button>@endif
                </div>
                @include('livewire.quick.partials.picker', ['title' => 'Image for “'.$slots[$slot].'”', 'action' => 'pickRef', 'upload' => 'uploadRef', 'selected' => array_values(array_filter($refs))])
            </div>
            <div>
                <div class="panel">
                    <h4>World settings</h4>
                    <label class="field">Location<input type="text" wire:model.blur="location" maxlength="120" placeholder="Harbour district"></label>
                    <label class="field">Atmosphere<select wire:model="atmosphere">@foreach (\App\Services\Quick\QuickStudio::ATMOSPHERES as $a)<option>{{ $a }}</option>@endforeach</select></label>
                    <label class="field">Continuity note<input type="text" wire:model.blur="note" maxlength="300" placeholder="Wet pavement"></label>
                    @if ($versions)<label class="field">Version<select wire:change="showVersion($event.target.value)">@foreach (array_reverse($versions) as $v)<option value="{{ $v['v'] }}" @selected($v['v'] === $version)>v{{ $v['v'] }} · {{ ucfirst($v['status']) }}</option>@endforeach</select></label>@endif
                    <button class="primary studio-action" type="button" wire:click="approveLocation">Approve location</button>
                    <p class="muted">Each approval saves a new version; earlier versions are kept.</p>
                </div>
            </div>
        </div>
        <div class="panel"><h4>Camera calibration</h4><p>Set camera position, lens, height and subject distance to guide your reference.</p><a class="btn" href="{{ route('camera.library') }}" wire:navigate>Open Director Vision</a></div>
    </div>
    @include('livewire.quick.partials.assign')
</div>
