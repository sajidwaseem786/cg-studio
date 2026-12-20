<div class="panel" x-data="{ wiki: false }">
    <div class="row between wrap">
        <h4>Import or paste a screenplay <small class="muted">— standard, Markdown, CSSP or plain text · free</small></h4>
        <button type="button" class="small" @click="wiki = true" aria-haspopup="dialog">ⓘ Learn · screenplay formatting guide</button>
    </div>
    @if ($notice)<p class="note" role="status">{{ $notice }}</p>@endif
    @if ($error)<p class="error" role="alert">{{ $error }}</p>@endif

    @if (! $current)
        <div class="grid2 tight">
            <label class="field">Format<select wire:model="format">@foreach (\App\Services\Screenplay\ScreenplayRecognizer::FORMATS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></label>
            <label class="field">Or upload a text file (.txt, .md, .fountain)<input type="file" wire:model="file" accept=".txt,.md,.fountain,text/plain"></label>
        </div>
        <label class="field">Screenplay text<textarea wire:model="text" rows="{{ $open || $text ? 12 : 4 }}" placeholder="Paste the screenplay here. INT./EXT. headings are not required: “## SCENE 01 — TITLE” with **Location:** lines works too." @focus="$wire.open = true"></textarea></label>
        @error('text')<p class="error">{{ $message }}</p>@enderror
        <button type="button" class="primary" wire:click="preview">Check and preview</button>
    @else
        <p class="muted small-text">Detected: <b>{{ \App\Services\Screenplay\ScreenplayRecognizer::FORMATS[$p['detected']] ?? $p['detected'] }}</b> · read as {{ \App\Services\Screenplay\ScreenplayRecognizer::FORMATS[$p['format']] ?? $p['format'] }} · version {{ $current->version }}. Nothing is created until you import. The original text is kept unchanged.</p>
        @if ($duplicate)
            <div class="cg142-conflict" role="alert">
                <b>This screenplay is already in the project.</b>
                <div class="row wrap" style="margin-top:6px">
                    @if ($current->duplicateOf?->analysis)<a class="btn small" href="{{ route('screenplay.analysis', [$project, $current->duplicateOf->analysis]) }}" wire:navigate>View existing</a>@endif
                    <button type="button" class="small" wire:click="commit(true)">Import as a new version</button>
                    <button type="button" class="small" wire:click="cancel">Cancel import</button>
                </div>
            </div>
        @endif
        <div class="stats compact-stats">
            @foreach (['scenes' => 'Scenes', 'characters' => 'Characters', 'locations' => 'Environments', 'props' => 'Props', 'dialogue_lines' => 'Dialogue lines'] as $k => $l)
                <div><small>{{ $l }}</small><b>{{ $p['stats'][$k] ?? 0 }}</b></div>
            @endforeach
        </div>
        <details open><summary>Recognized scenes</summary>
            <table class="cg142-table"><thead><tr><th>#</th><th>Scene</th><th>Location / time</th><th>Characters · dialogue</th><th>Camera · sound</th></tr></thead><tbody>
                @foreach ($p['scenes'] as $s)
                    <tr><td>{{ $s['number'] }}</td><td>{{ $s['title'] ?: $s['heading'] }}@if ($s['timestamp'])<br><small class="muted">{{ $s['timestamp'] }}</small>@endif</td>
                        <td>{{ $s['setting'] ? $s['setting'].' · ' : '' }}{{ $s['location'] ?? '—' }} · {{ $s['time_of_day'] ?? '—' }}@if ($s['environment'])<br><small class="muted">{{ $s['environment'] }}</small>@endif</td>
                        <td>{{ implode(', ', $s['characters']) ?: '—' }}
                            @foreach (array_slice($s['dialogue'], 0, 3) as $d)<br><small class="muted">{{ $d['speaker'] }}{{ $d['mode'] === 'voice_over' ? ' (V.O.)' : ($d['mode'] === 'off_screen' ? ' (O.S.)' : '') }}{{ $d['parenthetical'] ? ' ('.$d['parenthetical'].')' : '' }}: {{ \Illuminate\Support\Str::limit($d['text'], 50) }}</small>@endforeach</td>
                        <td><small>{{ implode(' · ', $s['camera']) }}{{ $s['camera'] && $s['sound'] ? ' / ' : '' }}{{ implode(' · ', $s['sound']) }}{{ $s['transitions'] ? ' / '.implode(', ', $s['transitions']) : '' }}</small></td></tr>
                @endforeach
            </tbody></table>
        </details>
        <div class="grid2 tight">
            @foreach (['characters' => 'Characters', 'locations' => 'Environments', 'props' => 'Props'] as $k => $l)
                <fieldset class="field"><legend>{{ $l }} <small class="muted">(untick to leave out)</small></legend>
                    @forelse ($p[$k] as $key => $item)
                        @php($name = $item['name'] ?? $key)
                        <label class="row"><input type="checkbox" value="{{ $name }}" @checked(! in_array($name, $exclude[$k], true)) wire:click="$set('exclude.{{ $k }}', {{ json_encode(in_array($name, $exclude[$k], true) ? array_values(array_diff($exclude[$k], [$name])) : array_merge($exclude[$k], [$name])) }})"> {{ $name }}
                            @if (! empty($item['description']))<small class="muted">— {{ \Illuminate\Support\Str::limit($item['description'], 50) }}</small>@endif</label>
                    @empty <small class="muted">None recognised.</small> @endforelse
                </fieldset>
            @endforeach
        </div>
        @if ($p['similar_characters'])<p class="cg142-warn">! Possible duplicate characters: @foreach ($p['similar_characters'] as [$a, $b]){{ $a }} / {{ $b }}@if (! $loop->last), @endif @endforeach</p>@endif
        @if ($p['warnings'])<details><summary>{{ count($p['warnings']) }} missing information / warning(s)</summary><ul>@foreach ($p['warnings'] as $w)<li>{{ $w['text'] }}</li>@endforeach</ul></details>@endif
        @if ($p['unrecognized'])<details><summary>{{ count($p['unrecognized']) }} unrecognised line(s)</summary><ul>@foreach ($p['unrecognized'] as $u)<li>Line {{ $u['line'] }}: {{ $u['text'] }}</li>@endforeach</ul></details>@endif
        <div class="row wrap">
            @unless ($duplicate)<button type="button" class="primary" wire:click="commit" @disabled(! $p['scenes'])>Import for review →</button>@endunless
            <button type="button" wire:click="cancel">Edit text</button>
        </div>
        <small class="muted">After import the breakdown opens in “Review &amp; correct”, where you approve it as usual. Missing information is reported, never invented.</small>
    @endif

    @if ($imports->isNotEmpty())
        <details style="margin-top:12px"><summary>Imported screenplays ({{ $imports->count() }})</summary>
            <table class="cg142-table"><thead><tr><th>Imported</th><th>Format</th><th>Version</th><th>Depends on it</th><th></th></tr></thead><tbody>
                @foreach ($imports as $i)
                    <tr wire:key="imp-{{ $i->id }}"><td>{{ $i->created_at->format('Y-m-d H:i') }} {{ $i->source_name }}</td><td>{{ $i->format }}</td><td>v{{ $i->version }}{{ $i->status === 'removed' ? ' · removed' : '' }}</td>
                        <td>@forelse ($deps[$i->id] as $k => $n)<small>{{ $k }}: {{ $n }}</small><br>@empty<small class="muted">Nothing</small>@endforelse</td>
                        <td>@if ($i->status === 'removed')<button type="button" class="small" wire:click="restore({{ $i->id }})">Restore</button>
                            @elseif ($confirmRemove === $i->id)<button type="button" class="small" wire:click="remove({{ $i->id }})">Confirm removal</button> <button type="button" class="small" wire:click="$set('confirmRemove', null)">Keep</button>
                            @else<button type="button" class="small" wire:click="$set('confirmRemove', {{ $i->id }})" @disabled($deps[$i->id]) title="{{ $deps[$i->id] ? 'Production work depends on it' : 'Remove this duplicate (restorable)' }}">Remove duplicate</button>@endif</td></tr>
                @endforeach
            </tbody></table>
        </details>
    @endif

    @include('livewire.screenplay.partials.wiki')
</div>
