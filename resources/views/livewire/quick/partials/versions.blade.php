{{-- Saved creations of this kind + version selector (versions are never overwritten). --}}
<div class="toolbar" style="margin-bottom:12px">
    <label class="field" style="margin:0">Open<select wire:change="open($event.target.value)"><option value="">New {{ $kindLabel }}</option>@foreach ($mine as $m)<option value="{{ $m->id }}" @selected($qc?->id === $m->id)>{{ $m->title }} · {{ \App\Models\QuickCreation::STATUSES[$m->status] ?? $m->status }}</option>@endforeach</select></label>
</div>
