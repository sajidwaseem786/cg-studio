<div @if ($running) wire:poll.2s @endif>
    <div class="pagehead">
        <div>
            <div class="eyebrow">PROJECT / {{ strtoupper($project->title) }}</div>
            <h1>Script</h1>
            <p class="muted">Upload, analyse and structure the screenplay, then approve the breakdown.</p>
        </div>
        <a href="{{ route('folders.show', [$project, $scrFolder]) }}" wire:navigate class="btn">▤ 01 Screenplay folder</a>
    </div>

    <div class="steps-row" aria-label="Workflow">
        <span>1 · Upload screenplay</span><span>2 · Analyse</span><span>3 · Review &amp; correct</span><span>4 · Approve</span>
    </div>

    @if ($notice)<p class="note" role="status">{{ $notice }}</p>@endif

    @if ($approved)
        <div class="panel approved-card">
            <div class="row between wrap">
                <div>
                    <p class="eyebrow">APPROVED BREAKDOWN · USED BY LATER MODULES</p>
                    <h3 style="margin:4px 0">{{ $approved->title ?: $approved->asset->title }}</h3>
                    <p class="muted small-text">{{ $approved->asset->title }} · version {{ $approved->version->version }} · approved {{ $approved->approved_at->diffForHumans() }}</p>
                </div>
                <a href="{{ route('screenplay.analysis', [$project, $approved]) }}" wire:navigate class="btn primary">Open breakdown →</a>
            </div>
            <div class="stats compact-stats">
                @foreach (['scenes' => 'Scenes', 'characters' => 'Characters', 'locations' => 'Locations', 'props' => 'Props'] as $k => $label)
                    <div><small>{{ $label }}</small><b>{{ $approved->stats[$k] ?? 0 }}</b></div>
                @endforeach
            </div>
        </div>
    @endif

    @if ($scrFolder)
        <livewire:assets.uploader :project="$project" :folder="$scrFolder" key="scr-uploader" />
    @endif
    <p class="muted small-text">Analysis reads {{ strtoupper(implode(', ', $supported)) }}. Word .doc and RTF can be stored but must be converted before analysis. Scanned (image-only) PDFs need OCR, which is not connected yet.</p>

    @can('update', $project)<livewire:screenplay.import :project="$project" key="sp-import" />@endcan

    <h3>Screenplays in this project</h3>
    @forelse ($screenplays as $sp)
        @php($v = $sp->currentVersion)
        @php($list = $analyses->get($sp->id, collect()))
        @php($canAnalyse = $v && in_array(strtolower($v->extension), $supported, true))
        <div class="panel screenplay-row" wire:key="sp-{{ $sp->id }}">
            <div class="row between wrap">
                <div class="sp-title">
                    <span class="sp-icon" aria-hidden="true">≡</span>
                    <div>
                        <a href="{{ route('assets.show', [$project, $sp]) }}" wire:navigate><b>{{ $sp->title }}</b></a>
                        <small class="muted mono">{{ $v?->generatedFilename() }}</small>
                        <small class="muted">v{{ $v?->version }} · {{ $sp->folder->name }} · @include('partials.status-chip', ['status' => $sp->status])</small>
                    </div>
                </div>
                @if ($canAnalyse)
                    <button type="button" class="{{ $list->isEmpty() ? 'primary' : '' }}" wire:click="configure({{ $sp->id }})" aria-expanded="{{ $configuring === $sp->id ? 'true' : 'false' }}">
                        ✦ Analyse v{{ $v->version }}
                    </button>
                @else
                    <span class="limited small-text">⚠ .{{ $v?->extension }} cannot be analysed</span>
                @endif
            </div>

            @if ($configuring === $sp->id)
                <form wire:submit="startAnalysis" class="analysis-settings">
                    <h4>Analysis settings</h4>
                    <div class="method-cards">
                        <label class="method on">
                            <input type="radio" checked disabled> <b>Rule-based parser</b>
                            <small>Free · instant · reads standard screenplay format (scene headings, character cues, dialogue).</small>
                        </label>
                        <label class="method off" title="Requires AI integration (decision pending)">
                            <input type="radio" disabled> <b>AI-assisted analysis</b> <span class="limited">Coming soon</span>
                            <small>Richer summaries, props and continuity via an AI language model. Needs your approval and an API key.</small>
                        </label>
                    </div>
                    <div class="grid2">
                        <label class="field">Scene numbering
                            <select wire:model="numbering">
                                <option value="script">Use numbers in the script (fallback: sequential)</option>
                                <option value="sequential">Number scenes 1, 2, 3… in order</option>
                            </select>
                        </label>
                        <div>
                            <label class="check"><input type="checkbox" wire:model="caps_props"> Detect props written in CAPITALS (screenplay convention)</label>
                            <label class="check"><input type="checkbox" wire:model="keyword_props"> Detect common props by keyword (letter, phone, car…)</label>
                            <label class="check"><input type="checkbox" wire:model="continuity"> Generate continuity notes</label>
                        </div>
                    </div>
                    @error('analysis')<p class="error">{{ $message }}</p>@enderror
                    <div class="row">
                        <button type="submit" class="primary" wire:loading.attr="disabled">▶ Run analysis</button>
                        <button type="button" wire:click="configure({{ $sp->id }})">Cancel</button>
                    </div>
                </form>
            @endif

            @if ($list->isNotEmpty())
                <div class="analysis-list">
                    @foreach ($list as $an)
                        <div class="analysis-item" wire:key="an-{{ $an->id }}">
                            <div class="row between wrap">
                                <span>
                                    <b>Analysis #{{ $an->id }}</b> · v{{ $an->version->version }}
                                    <span class="status an-{{ $an->status }}">{{ $an->statusLabel() }}</span>
                                    <small class="muted">{{ $an->created_at->diffForHumans() }} · {{ $an->user?->name }}</small>
                                </span>
                                <span class="row">
                                    @if (in_array($an->status, ['ready', 'approved', 'superseded'], true))
                                        <a href="{{ route('screenplay.analysis', [$project, $an]) }}" wire:navigate class="btn small">{{ $an->status === 'ready' ? 'Review & correct →' : 'Open →' }}</a>
                                    @endif
                                    @if ($an->status === 'queued' && $an->created_at->lt(now()->subSeconds(15)))
                                        <button type="button" class="small" wire:click="runNow({{ $an->id }})">▶ Run now</button>
                                    @elseif ($an->status === 'failed')
                                        <button type="button" class="small" wire:click="runNow({{ $an->id }})">↻ Retry</button>
                                    @endif
                                </span>
                            </div>
                            @if ($an->isRunning())
                                <div class="meter"><i style="width: {{ max(4, $an->progress) }}%"></i></div>
                                <small class="muted">{{ $an->progress_label }}</small>
                                @if ($an->status === 'queued' && $an->created_at->lt(now()->subSeconds(15)))
                                    <small class="limited">⚠ No background worker picked this up. Start one with <code>php artisan queue:work</code>, or use “Run now”.</small>
                                @endif
                            @elseif ($an->status === 'failed')
                                <p class="error">{{ \App\Support\ProviderText::neutral($an->error) }}</p>
                            @elseif ($an->stats)
                                <small class="muted">{{ $an->stats['scenes'] ?? 0 }} scenes · {{ $an->stats['characters'] ?? 0 }} characters · {{ $an->stats['locations'] ?? 0 }} locations · {{ $an->stats['props'] ?? 0 }} props · ≈ {{ $an->stats['est_pages'] ?? 0 }} pages</small>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    @empty
        <div class="empty-state panel"><h2>No screenplay yet</h2><p class="muted">Drop your screenplay (PDF, DOCX, FDX, Fountain or TXT) into the uploader above.</p></div>
    @endforelse
</div>
