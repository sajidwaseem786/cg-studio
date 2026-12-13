<div>
    <x-pagehead title="Storage Overview" lead="Space used by every file version across your projects." eyebrow="ACCOUNT / STORAGE" />

    <div class="panel">
        <div class="row between">
            <h4 style="margin:0">{{ \App\Support\Format::bytes($used) }} of {{ \App\Support\Format::bytes($limit) }} used</h4>
            @if ($percent >= $warning)
                <span class="limited">⚠ Limited · {{ $percent }}%</span>
            @else
                <span class="chip">{{ $percent }}%</span>
            @endif
        </div>
        <div class="meter big {{ $percent >= $warning ? 'warn' : '' }}"><i style="width: {{ $percent }}%"></i></div>
        <p class="muted small-text">{{ \App\Support\Format::bytes(max(0, $limit - $used)) }} available · max {{ config('cgstudio.max_upload_mb') }} MB per file.
            Older versions use {{ \App\Support\Format::bytes($versionBytes) }}; approved assets use {{ \App\Support\Format::bytes($approvedBytes) }}.</p>
        <button type="button" disabled title="Arrives with Billing, Storage & Admin (Module 8)">＋ Add storage · Coming soon</button>
    </div>

    <div class="grid2">
        <div class="panel">
            <h4>By project</h4>
            <table class="table">
                <thead><tr><th>Project</th><th>Assets</th><th>Storage</th></tr></thead>
                <tbody>
                    @forelse ($byProject as $row)
                        <tr><td>@if ($row->project->kind === 'quick')<a href="{{ route('quick.library') }}" wire:navigate>Quick Creation · My creations</a>@else<a href="{{ route('projects.show', $row->project) }}" wire:navigate>{{ $row->project->title }}</a> <small class="muted">{{ $row->project->status }}</small>@endif</td><td>{{ $row->assets }}</td><td>{{ \App\Support\Format::bytes($row->bytes) }}</td></tr>
                    @empty
                        <tr><td colspan="3" class="muted">No projects.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="panel">
            <h4>By file type</h4>
            <table class="table">
                <thead><tr><th>Type</th><th>Assets</th><th>Storage</th></tr></thead>
                <tbody>
                    @forelse ($byType as $row)
                        <tr><td>{{ config("cgstudio.asset_types.{$row->type}.icon") }} {{ config("cgstudio.asset_types.{$row->type}.label") }}</td><td>{{ $row->n }}</td><td>{{ \App\Support\Format::bytes($row->b) }}</td></tr>
                    @empty
                        <tr><td colspan="3" class="muted">No files yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="panel">
        <h4>Retention policy (draft — to be confirmed)</h4>
        <ul class="muted small-text">
            <li>Master product files: kept for no more than one month.</li>
            <li>Approved files: kept for five years.</li>
            <li>Nothing is deleted automatically yet. Deletion warnings, exact definitions and paid storage arrive with Module 8 (Billing, Storage &amp; Admin).</li>
        </ul>
    </div>
</div>
