{{-- Route 05 — Character Creation (page-05). --}}
<div>
    @include('livewire.quick.partials.head', ['h' => 'Character Creation', 'lead' => 'Reusable cast identity and appearance',
        'guide' => 'Build a reusable character identity with consistent appearance, views and wardrobe. Save variations separately so that a previously approved look remains available.'])
    @include('livewire.quick.partials.versions', ['kindLabel' => 'character'])
    @php $cur = collect($versions)->firstWhere('v', $version); @endphp
    <div class="studio-screen">
        <div class="split">
            <div>
                <div class="panel">
                    <h4>Identity board</h4>
                    <div class="tiles">
                        @foreach ($slots as $s => $label)
                            @php $a = $refs[$s] ? \App\Models\Asset::with('currentVersion')->find($refs[$s]) : null; @endphp
                            <button aria-pressed="{{ $slot === $s ? 'true' : 'false' }}" @class(['tile', 'pick', 'selected' => $slot === $s]) type="button" wire:click="$set('slot', '{{ $s }}')"><x-quick-media :asset="$a" :n="$loop->iteration" :controls="false" :art="'character.'.$s" /><span>{{ $label }}</span><small>Visual reference · {{ $slot === $s ? 'Selected' : 'Select' }}</small></button>
                        @endforeach
                    </div>
                    @if ($refs[$slot] ?? null)<button type="button" wire:click="clearRef('{{ $slot }}')">Clear {{ strtolower($slots[$slot]) }}</button>@endif
                </div>
                @include('livewire.quick.partials.picker', ['title' => 'Image for “'.$slots[$slot].'”', 'action' => 'pickRef', 'upload' => 'uploadRef', 'selected' => array_values(array_filter($refs))])
            </div>
            <div>
                <div class="panel">
                    <h4>Character profile</h4>
                    <label class="field">Name<input type="text" wire:model.blur="name" maxlength="120" placeholder="Maya"></label>
                    <label class="field">Wardrobe<input type="text" wire:model.blur="wardrobe" maxlength="300" placeholder="Blue coat"></label>
                    <label class="field">Identity version<select wire:change="showVersion($event.target.value)" @disabled(! $versions)>
                        @forelse (array_reverse($versions) as $v)<option value="{{ $v['v'] }}" @selected($v['v'] === $version)>v{{ $v['v'] }} · {{ ucfirst($v['status'] === 'pending' ? 'pending' : $v['status']) }}</option>@empty<option>Not saved yet</option>@endforelse
                    </select></label>
                    @if (($cur['status'] ?? '') === 'approved')<span class="tag">Identity locked</span>@elseif ($cur)<span class="tag">Pending approval</span>@endif
                    <button class="primary studio-action" type="button" wire:click="save">Save new version</button>
                    @if ($cur && $cur['status'] !== 'approved')<button type="button" wire:click="approve">Approve v{{ $version }}</button>@endif
                    <p class="muted">Saving never overwrites a version. Approving a version archives the previous approved look; it stays available here.</p>
                </div>
            </div>
        </div>
    </div>
    @include('livewire.quick.partials.assign')
</div>
