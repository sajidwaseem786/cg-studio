{{-- V1.43 owner decision 1: production cue records (sound / music / blocking) saved by Quick Fill, shown in their module. Read-only here. --}}
@if ($cues->isNotEmpty())
    <div class="panel cg143-cuelist" data-cg143-cues="{{ $kind }}">
        <h4 style="margin:0 0 6px">{{ $title }} ({{ $cues->count() }})</h4>
        <ul class="cg143-list">
            @foreach ($cues as $c)
                <li>
                    <span class="cg143-dept">{{ \App\Models\ProductionCue::DEPARTMENTS[$c->department] }}{{ $c->kind ? ' · '.(\App\Models\ProductionCue::KINDS[$c->kind] ?? $c->kind) : '' }}</span>
                    <span>{{ $c->text }}</span>
                    @if ($c->character)<span class="cg142-tag">{{ $c->character->name }}</span>@endif
                    @if ($c->rehearsal)<small class="muted">3D rehearsal: {{ $c->rehearsal }}</small>@endif
                    <span class="cg142-tag">Scene {{ $c->scene_number ?? '—' }}</span>
                    <span @class(['cg142-tag', 'on' => $c->status === 'approved'])>{{ $c->status === 'approved' ? 'Approved' : 'Draft' }}</span>
                    @if ($c->prepared_import_id)
                        <a class="small" href="{{ route('preparation.show', [$c->project_id, $c->prepared_import_id]) }}" wire:navigate>From Preparation · record #{{ $c->id }}</a>
                    @endif
                </li>
            @endforeach
        </ul>
    </div>
@endif
